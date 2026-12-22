<?php

/**
 * ChatController — Handles real multi-model AI requests and master model evaluation.
 *
 * Slot assignments:
 *   Slots 1–6: Regular AI worker models
 *   Slot 7:    Master Model — evaluates the active model responses and synthesizes ranking
 *
 * Supported providers:
 *   openai | anthropic | gemini | deepseek | grok | kimi | minimax | groq | openrouter | custom
 */

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\ProviderRegistry;
use App\Models\ConversationModel;
use App\Models\MessageModel;
use App\Models\UserSettingModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ChatController extends BaseController
{
    use ResponseTrait;

    /**
     * POST /api/v1/chat
     *
     * Body (JSON):
     *   prompt          string   — The user's message
     *   conversation_id int?     — If null, creates a new conversation
     *   file_context    string?  — Text extracted from uploaded files
     *   persona_id      int?     — Optional persona ID
     *   active_slots    int[]?   — Optional explicit subset of worker slots (1–6) from composer toggles
     *   master_enabled  bool?    — Optional toggle for Master evaluator (slot 7)
     */
    public function send(): ResponseInterface
    {
        $body           = $this->request->getJSON(true);
        $prompt         = trim((string) ($body['prompt'] ?? ''));
        $fileContext    = trim((string) ($body['file_context'] ?? ''));
        $conversationId = (int) ($body['conversation_id'] ?? 0);
        $personaId      = (int) ($body['persona_id'] ?? 0);
        $requestedSlots = isset($body['active_slots']) && is_array($body['active_slots'])
            ? array_map('intval', $body['active_slots'])
            : null;
        $masterOverride = array_key_exists('master_enabled', $body)
            ? (bool) $body['master_enabled']
            : null;

        if ($prompt === '') {
            return $this->fail('Prompt cannot be empty.', 422);
        }

        $userId = auth()->id();

        // ── Conversation management ───────────────────────────────────────────
        $convModel = new ConversationModel();
        $uuid = '';
        if ($conversationId === 0) {
            $title = substr($prompt, 0, 40) . (strlen($prompt) > 40 ? '...' : '');
            $conversationId = $convModel->insert([
                'user_id'    => $userId,
                'title'      => $title,
                'persona_id' => $personaId > 0 ? $personaId : null,
            ], true);
            $newConv = $convModel->find($conversationId);
            if ($newConv) {
                $uuid = $newConv['uuid'] ?? '';
            }
        } else {
            // Validate ownership
            $conv = $convModel->findForUser($conversationId, $userId);
            if (!$conv) {
                return $this->failNotFound('Conversation not found.');
            }
            $uuid = $conv['uuid'] ?? '';
            // If personaId was NOT provided in request, use the one from DB
            if ($personaId <= 0 && !empty($conv['persona_id'])) {
                $personaId = (int) $conv['persona_id'];
            }

            // If personaId was provided and differs from DB, update it
            if ($personaId > 0 && (int) ($conv['persona_id'] ?? 0) !== $personaId) {
                $convModel->update($conversationId, ['persona_id' => $personaId]);
            }
        }

        // ── Save the user message ─────────────────────────────────────────────
        $msgModel  = new MessageModel();
        $userMsgId = $msgModel->saveUserMessage($conversationId, $prompt);

        // ── Load model settings ───────────────────────────────────────────────
        $settingModel = new UserSettingModel();
        $settings     = $settingModel->getForUser($userId); // keyed by slot 1–7

        // Collect active worker models (slots 1–6), respecting mute toggles
        $activeModels = [];
        foreach ($settings as $slot => $model) {
            $slotInt = (int) $slot;
            if ($slotInt >= 7 || !ProviderRegistry::isSlotConfigured($model)) {
                continue;
            }
            if ($requestedSlots !== null) {
                if (!in_array($slotInt, $requestedSlots, true)) {
                    continue;
                }
            } elseif (!($model['is_enabled'] ?? true)) {
                continue;
            }
            $activeModels[$slotInt] = $model;
        }

        if (empty($activeModels)) {
            return $this->fail('No active AI models selected. Enable at least one model in the composer or configure models in Settings.', 428);
        }

        // ── Persona / System Instructions ────────────────────────────────────
        $systemInstructions = '';
        if ($personaId > 0) {
            $personaModel = new \App\Models\PersonaModel();
            $persona = $personaModel->where('id', $personaId)->where('user_id', $userId)->first();
            if ($persona) {
                $systemInstructions = trim((string) $persona['instructions']);
            }
        }

        // ── Build full prompt (with file context if any) ──────────────────────
        $fullPrompt = $prompt;
        if ($fileContext !== '') {
            $fullPrompt = "Context from attached files:\n---\n{$fileContext}\n---\n\nUser question: {$prompt}";
        }

        // ── Load conversation history (includes the just-saved user message) ──
        $history = $msgModel->getForConversation($conversationId);

        // Inject file context into the last message for this API call only.
        // File context is intentionally NOT persisted to the DB.
        if ($fileContext !== '' && !empty($history)) {
            $lastKey = array_key_last($history);
            $history[$lastKey]['content'] = $fullPrompt;
        }

        // ── Call active models in parallel (curl_multi) ───────────────────────
        $responses    = $this->queryModelsParallel($activeModels, $history, $systemInstructions);
        $modelResults = [];

        foreach ($responses as $slot => $response) {
            $modelName   = $settings[$slot]['model_name'] ?? "Model {$slot}";
            $reasoning   = $response['reasoning'] ?? null;
            $reasoningMs = $response['reasoning_ms'] ?? null;

            $msgModel->saveAiMessage($conversationId, $modelName, $response['content'], $reasoning, $reasoningMs);
            $modelResults[] = [
                'slot'         => $slot,
                'model_name'   => $modelName,
                'provider'     => $settings[$slot]['provider'],
                'content'      => $response['content'],
                'reasoning'    => $reasoning,
                'reasoning_ms' => $reasoningMs,
                'error'        => $response['error'] ?? null,
            ];
        }

        // ── Master Model Evaluation (slot 7) ──────────────────────────────────
        $masterEval        = null;
        $masterReasoning   = null;
        $masterReasoningMs = null;

        $masterSlot    = $settings[7] ?? null;
        $masterEnabled = $masterOverride !== null
            ? $masterOverride
            : (bool) ($masterSlot['is_enabled'] ?? true);

        if ($masterSlot && $masterEnabled && ProviderRegistry::isSlotConfigured($masterSlot) && count($modelResults) > 1) {
            $masterResp = $this->queryMasterModel($masterSlot, $prompt, $modelResults);
            if ($masterResp !== null) {
                $masterEval        = $masterResp['content'];
                $masterReasoning   = $masterResp['reasoning'] ?? null;
                $masterReasoningMs = $masterResp['reasoning_ms'] ?? null;
                $masterName        = $masterSlot['model_name'] ?? 'Master';
                $msgModel->saveAiMessage(
                    $conversationId,
                    $masterName . ' [Master]',
                    $masterEval,
                    $masterReasoning,
                    $masterReasoningMs
                );
            }
        }

        // ── Update conversation timestamp ─────────────────────────────────────
        $convModel->builder()->set('updated_at', date('Y-m-d H:i:s'))->where('id', $conversationId)->update();

        return $this->respond([
            'conversation_id'     => $conversationId,
            'uuid'                => $uuid,
            'persona_id'          => $personaId,
            'user_message_id'     => $userMsgId,
            'models'              => $modelResults,
            'master_eval'         => $masterEval,
            'master_reasoning'    => $masterReasoning,
            'master_reasoning_ms' => $masterReasoningMs,
            'master_model_name'   => $settings[7]['model_name'] ?? 'Master Evaluation',
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // PARALLEL MULTI-MODEL QUERYING
    // ──────────────────────────────────────────────────────────────────────────

    private function queryModelsParallel(array $models, array $history, string $systemInstructions): array
    {
        $curlHandles = [];
        $multiCurl   = curl_multi_init();
        $results     = [];

        foreach ($models as $slot => $model) {
            // Apply this slot's history limit (null = unlimited)
            $limit       = (int) ($model['history_limit'] ?? 0);
            $slotHistory = ($limit > 0 && count($history) > $limit)
                ? array_slice($history, -$limit)
                : $history;

            $ch = $this->buildCurlHandle($model, $slotHistory, $systemInstructions);
            if ($ch) {
                $curlHandles[$slot] = $ch;
                curl_multi_add_handle($multiCurl, $ch);
            }
        }

        // Execute all in parallel
        $running = null;
        do {
            curl_multi_exec($multiCurl, $running);
            curl_multi_select($multiCurl);
        } while ($running > 0);

        // Collect results with timing
        foreach ($curlHandles as $slot => $ch) {
            $rawResponse = curl_multi_getcontent($ch);
            $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $elapsedMs   = (int) round(((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)) * 1000);
            $curlErr     = curl_error($ch);
            curl_multi_remove_handle($multiCurl, $ch);
            curl_close($ch);

            $results[$slot] = $this->parseApiResponse(
                (string) $models[$slot]['provider'],
                $rawResponse ?: null,
                $httpCode,
                $elapsedMs,
                $curlErr
            );
        }

        curl_multi_close($multiCurl);

        return $results;
    }

    private function buildCurlHandle(array $model, array $history, string $systemInstructions = ''): ?\CurlHandle
    {
        $provider        = (string) ($model['provider'] ?? '');
        $apiKey          = (string) ($model['api_key'] ?? '');
        $name            = (string) ($model['model_name'] ?? '');
        $modelId         = ProviderRegistry::resolveModelId($provider, $name);
        $temperature     = isset($model['temperature']) && $model['temperature'] !== '' ? (float) $model['temperature'] : null;
        $maxTokens       = isset($model['max_tokens']) && $model['max_tokens'] !== '' ? (int) $model['max_tokens'] : null;
        $reasoningEffort = !empty($model['reasoning_effort']) ? strtolower((string) $model['reasoning_effort']) : null;

        switch ($provider) {
            case 'gemini':
                $url  = "https://generativelanguage.googleapis.com/v1beta/models/" . rawurlencode($modelId) . ":generateContent?key=" . rawurlencode($apiKey);
                $body = ['contents' => $this->buildGeminiContents($history, $name)];
                if ($systemInstructions !== '') {
                    $body['system_instruction'] = ['parts' => [['text' => $systemInstructions]]];
                }
                $genConfig = [];
                if ($temperature !== null) {
                    $genConfig['temperature'] = $temperature;
                }
                if ($maxTokens !== null) {
                    $genConfig['maxOutputTokens'] = $maxTokens;
                }
                if ($reasoningEffort !== null && str_contains($modelId, '2.5')) {
                    $budgetMap = ['low' => 1024, 'medium' => 4096, 'high' => 12288];
                    $genConfig['thinkingConfig'] = [
                        'includeThoughts' => true,
                        'thinkingBudget'  => $budgetMap[$reasoningEffort] ?? 4096,
                    ];
                }
                if (!empty($genConfig)) {
                    $body['generationConfig'] = $genConfig;
                }
                return $this->createCurlPost($url, json_encode($body), ['Content-Type: application/json']);

            case 'anthropic':
                $url  = 'https://api.anthropic.com/v1/messages';
                $body = [
                    'model'      => $modelId,
                    'max_tokens' => $maxTokens ?? 4096,
                    'messages'   => $this->buildAnthropicMessages($history, $name),
                ];
                if ($systemInstructions !== '') {
                    $body['system'] = $systemInstructions;
                }
                if ($reasoningEffort !== null) {
                    $budgetMap = ['low' => 1024, 'medium' => 4096, 'high' => 10240];
                    $budget = $budgetMap[$reasoningEffort] ?? 4096;
                    if ($body['max_tokens'] <= $budget) {
                        $body['max_tokens'] = $budget + 2048;
                    }
                    $body['thinking'] = [
                        'type'          => 'enabled',
                        'budget_tokens' => $budget,
                    ];
                    // Anthropic requires temperature unset (or 1) when extended thinking is enabled
                } elseif ($temperature !== null) {
                    // Anthropic temperature range is [0.0, 1.0]
                    $body['temperature'] = min(1.0, max(0.0, $temperature));
                }
                return $this->createCurlPost($url, json_encode($body), [
                    'Content-Type: application/json',
                    "x-api-key: {$apiKey}",
                    'anthropic-version: 2023-06-01',
                ]);

            case 'openai':
            case 'deepseek':
            case 'grok':
            case 'kimi':
            case 'minimax':
            case 'groq':
            case 'openrouter':
            case 'custom':
                $baseUrl = match ($provider) {
                    'openai'     => 'https://api.openai.com/v1',
                    'deepseek'   => 'https://api.deepseek.com/v1',
                    'grok'       => 'https://api.x.ai/v1',
                    'kimi'       => 'https://api.moonshot.cn/v1',
                    'minimax'    => 'https://api.minimax.io/v1',
                    'groq'       => 'https://api.groq.com/openai/v1',
                    'openrouter' => 'https://openrouter.ai/api/v1',
                    'custom'     => ProviderRegistry::sanitizeBaseUrl($model['base_url'] ?? null, 'custom'),
                };
                $url = $baseUrl . '/chat/completions';

                $body = [
                    'model'    => $modelId,
                    'messages' => $this->buildOpenAiMessages($history, $name, $systemInstructions),
                ];

                $isOpenAiReasoning = $provider === 'openai' && preg_match('/^(o1|o3|o4|gpt-5)/i', $modelId);

                if ($temperature !== null && !$isOpenAiReasoning) {
                    $body['temperature'] = $temperature;
                }
                if ($maxTokens !== null) {
                    if ($isOpenAiReasoning) {
                        $body['max_completion_tokens'] = $maxTokens;
                    } else {
                        $body['max_tokens'] = $maxTokens;
                    }
                }
                if ($reasoningEffort !== null) {
                    if ($isOpenAiReasoning || in_array($provider, ['grok', 'openrouter', 'custom'], true)) {
                        $body['reasoning_effort'] = $reasoningEffort;
                    }
                }

                $headers = ['Content-Type: application/json'];
                if ($apiKey !== '') {
                    $headers[] = "Authorization: Bearer {$apiKey}";
                }
                if ($provider === 'openrouter') {
                    $headers[] = 'HTTP-Referer: ' . base_url();
                    $headers[] = 'X-Title: My Coder Chat';
                }

                return $this->createCurlPost($url, json_encode($body), $headers);

            default:
                return null;
        }
    }

    private function createCurlPost(string $url, string $payload, array $headers): \CurlHandle
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 300,
        ]);
        return $ch;
    }

    /**
     * Parse provider response, capturing both final answer content and native/inline reasoning traces.
     *
     * @return array{content: string, reasoning: ?string, reasoning_ms: ?int, error: ?string}
     */
    public function parseApiResponse(
        string $provider,
        ?string $raw,
        int $httpCode,
        int $elapsedMs = 0,
        string $curlErr = ''
    ): array {
        if (!$raw || $httpCode >= 400) {
            $decoded = json_decode($raw ?? '', true);
            $errMsg  = $decoded['error']['message']
                ?? ($decoded['error'] && is_string($decoded['error']) ? $decoded['error'] : null)
                ?? $decoded['message']
                ?? ($curlErr !== '' ? $curlErr : "HTTP {$httpCode} error.");
            return ['content' => '', 'reasoning' => null, 'reasoning_ms' => null, 'error' => (string) $errMsg];
        }

        $data      = json_decode($raw, true);
        $content   = '';
        $reasoning = '';

        try {
            if ($provider === 'gemini') {
                $parts = $data['candidates'][0]['content']['parts'] ?? [];
                foreach ($parts as $part) {
                    if (!is_array($part) || !isset($part['text'])) {
                        continue;
                    }
                    if (!empty($part['thought'])) {
                        $reasoning .= ($reasoning !== '' ? "\n" : '') . $part['text'];
                    } else {
                        $content .= $part['text'];
                    }
                }
            } elseif ($provider === 'anthropic') {
                $blocks = $data['content'] ?? [];
                foreach ($blocks as $block) {
                    if (!is_array($block)) {
                        continue;
                    }
                    if (($block['type'] ?? '') === 'thinking' && !empty($block['thinking'])) {
                        $reasoning .= ($reasoning !== '' ? "\n" : '') . $block['thinking'];
                    } elseif (($block['type'] ?? '') === 'text' && isset($block['text'])) {
                        $content .= $block['text'];
                    }
                }
            } else {
                // OpenAI-compatible (OpenAI, DeepSeek, Grok, Kimi, MiniMax, Groq, OpenRouter, Custom/Local)
                $msg = $data['choices'][0]['message'] ?? [];
                if (is_array($msg)) {
                    $content = (string) ($msg['content'] ?? '');
                    if (!empty($msg['reasoning_content']) && is_string($msg['reasoning_content'])) {
                        $reasoning = $msg['reasoning_content'];
                    } elseif (!empty($msg['reasoning']) && is_string($msg['reasoning'])) {
                        $reasoning = $msg['reasoning'];
                    }
                }
            }
        } catch (\Throwable) {
            $content = '';
        }

        // Also extract inline <think> / <thought> / [THOUGHT] blocks into reasoning instead of discarding them
        [$cleanContent, $inlineReasoning] = self::extractInlineReasoning($content);
        if ($inlineReasoning !== '') {
            $reasoning = trim($reasoning . ($reasoning !== '' ? "\n\n" : '') . $inlineReasoning);
            $content   = $cleanContent;
        }

        $reasoning = trim($reasoning);

        return [
            'content'      => trim($content) !== '' ? $content : '(No response)',
            'reasoning'    => $reasoning !== '' ? $reasoning : null,
            'reasoning_ms' => ($reasoning !== '' && $elapsedMs > 0) ? $elapsedMs : null,
            'error'        => null,
        ];
    }

    /**
     * Extract inline `<think>...</think>`, `<thought>...</thought>`, or `[THOUGHT]...[/THOUGHT]` blocks.
     *
     * @return array{0: string, 1: string} [cleanedContent, extractedReasoning]
     */
    public static function extractInlineReasoning(string $text): array
    {
        if ($text === '') {
            return ['', ''];
        }

        $captured = [];
        $patterns = [
            '/<think>([\s\S]*?)<\/think>/i',
            '/<thought>([\s\S]*?)<\/thought>/i',
            '/\[THOUGHT\]([\s\S]*?)\[\/THOUGHT\]/i',
        ];

        $cleaned = $text;
        foreach ($patterns as $pattern) {
            $cleaned = preg_replace_callback($pattern, static function (array $m) use (&$captured): string {
                $inner = trim($m[1] ?? '');
                if ($inner !== '') {
                    $captured[] = $inner;
                }
                return '';
            }, $cleaned) ?? $cleaned;
        }

        return [trim($cleaned), trim(implode("\n\n", $captured))];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // MASTER MODEL EVALUATION
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * @return ?array{content: string, reasoning: ?string, reasoning_ms: ?int, error: ?string}
     */
    private function queryMasterModel(array $masterConfig, string $userPrompt, array $modelResults): ?array
    {
        $evaluationPrompt = "You are an expert AI evaluator. A user asked the following question:\n\n";
        $evaluationPrompt .= "\"{$userPrompt}\"\n\n";
        $evaluationPrompt .= "The following AI models provided answers:\n\n";

        foreach ($modelResults as $result) {
            if (!empty($result['content']) && !$result['error']) {
                $evaluationPrompt .= "--- {$result['model_name']} ---\n{$result['content']}\n\n";
            }
        }

        $evaluationPrompt .= "Evaluate these responses and:\n";
        $evaluationPrompt .= "1. Identify which response is the **best** and explain why briefly.\n";
        $evaluationPrompt .= "2. Point out any incorrect or misleading information in any response.\n";
        $evaluationPrompt .= "3. If appropriate, provide a synthesized final answer combining the best parts.\n";
        $evaluationPrompt .= "Keep your evaluation concise and focused (2-4 paragraphs).";

        $result = $this->querySingleModel($masterConfig, $evaluationPrompt);
        return $result['error'] ? null : $result;
    }

    private function querySingleModel(array $model, string $prompt): array
    {
        $singleHistory = [['role' => 'user', 'model_name' => null, 'content' => $prompt]];
        $ch = $this->buildCurlHandle($model, $singleHistory, '');
        if (!$ch) {
            return ['content' => '', 'reasoning' => null, 'reasoning_ms' => null, 'error' => 'Unknown provider.'];
        }
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        $raw       = curl_exec($ch);
        $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $elapsedMs = (int) round(((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)) * 1000);
        $curlErr   = curl_error($ch);
        curl_close($ch);
        return $this->parseApiResponse((string) $model['provider'], $raw ?: null, $httpCode, $elapsedMs, $curlErr);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // MESSAGE HISTORY BUILDERS
    // ──────────────────────────────────────────────────────────────────────────

    private function buildOpenAiMessages(array $history, string $modelName, string $systemInstructions): array
    {
        $messages = [];

        if ($systemInstructions !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemInstructions];
        }

        foreach ($history as $msg) {
            if ($msg['role'] === 'user') {
                $messages[] = ['role' => 'user', 'content' => $msg['content']];
            } elseif ($msg['role'] === 'ai' && ($msg['model_name'] ?? '') === $modelName) {
                $messages[] = ['role' => 'assistant', 'content' => $msg['content']];
            }
        }

        return $messages;
    }

    private function buildAnthropicMessages(array $history, string $modelName): array
    {
        $messages = [];
        $lastRole = null;

        foreach ($history as $msg) {
            if ($msg['role'] === 'user') {
                if ($lastRole === 'user' && !empty($messages)) {
                    $last = count($messages) - 1;
                    $messages[$last]['content'] .= "\n\n" . $msg['content'];
                } else {
                    $messages[] = ['role' => 'user', 'content' => $msg['content']];
                    $lastRole   = 'user';
                }
            } elseif ($msg['role'] === 'ai' && ($msg['model_name'] ?? '') === $modelName) {
                if ($lastRole === 'assistant' && !empty($messages)) {
                    $last = count($messages) - 1;
                    $messages[$last]['content'] .= "\n\n" . $msg['content'];
                } else {
                    $messages[] = ['role' => 'assistant', 'content' => $msg['content']];
                    $lastRole   = 'assistant';
                }
            }
        }

        // Anthropic requires the conversation to start with a user message
        while (!empty($messages) && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        return $messages;
    }

    private function buildGeminiContents(array $history, string $modelName): array
    {
        $contents = [];
        $lastRole = null;

        foreach ($history as $msg) {
            if ($msg['role'] === 'user') {
                if ($lastRole === 'user' && !empty($contents)) {
                    $last = count($contents) - 1;
                    $contents[$last]['parts'][0]['text'] .= "\n\n" . $msg['content'];
                } else {
                    $contents[] = ['role' => 'user', 'parts' => [['text' => $msg['content']]]];
                    $lastRole   = 'user';
                }
            } elseif ($msg['role'] === 'ai' && ($msg['model_name'] ?? '') === $modelName) {
                $contents[] = ['role' => 'model', 'parts' => [['text' => $msg['content']]]];
                $lastRole   = 'model';
            }
        }

        return $contents;
    }
}
