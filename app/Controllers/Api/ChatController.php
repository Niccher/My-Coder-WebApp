<?php

/**
 * ChatController — Thin HTTP & SSE controller delegating multi-model AI execution
 * to App\Libraries\AI\MultiModelOrchestrator and companion AI services.
 */

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AI\MultiModelOrchestrator;
use App\Libraries\AI\ResponseParser;
use App\Libraries\AI\WebSearchService;
use App\Libraries\ProviderRegistry;
use App\Models\ConversationModel;
use App\Models\MessageModel;
use App\Models\PersonaModel;
use App\Models\UserSettingModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ChatController extends BaseController
{
    use ResponseTrait;

    /**
     * POST /api/v1/chat — Blocking JSON multi-model chat endpoint (backward-compatible).
     */
    public function send(): ResponseInterface
    {
        $prep = $this->prepareChatContext();
        if (isset($prep['error'])) {
            return $this->fail($prep['error'], $prep['status']);
        }

        $responses = MultiModelOrchestrator::runParallel(
            $prep['active_models'],
            $prep['history'],
            $prep['system_instructions'],
            $prep['attachments'],
            $prep['web_search']
        );

        $msgModel     = new MessageModel();
        $modelResults = [];

        foreach ($responses as $slot => $resp) {
            $modelName = $prep['settings'][$slot]['model_name'] ?? "Model {$slot}";
            $msgId     = null;
            if (empty($resp['error'])) {
                $msgId = $msgModel->saveAiMessage(
                    $prep['conversation_id'],
                    $modelName,
                    $resp['content'],
                    $resp['reasoning'],
                    $resp['reasoning_ms'],
                    [
                        'slot'              => $slot,
                        'provider'          => $prep['settings'][$slot]['provider'],
                        'prompt_tokens'     => $resp['prompt_tokens'],
                        'completion_tokens' => $resp['completion_tokens'],
                        'latency_ms'        => $resp['latency_ms'],
                        'cost_usd'          => $resp['cost_usd'],
                    ]
                );
            }

            $modelResults[] = [
                'id'                => $msgId,
                'slot'              => $slot,
                'model_name'        => $modelName,
                'provider'          => $prep['settings'][$slot]['provider'],
                'content'           => $resp['content'],
                'reasoning'         => $resp['reasoning'],
                'reasoning_ms'      => $resp['reasoning_ms'],
                'prompt_tokens'     => $resp['prompt_tokens'],
                'completion_tokens' => $resp['completion_tokens'],
                'latency_ms'        => $resp['latency_ms'],
                'cost_usd'          => $resp['cost_usd'],
                'error'             => $resp['error'],
            ];
        }

        $masterEval        = null;
        $masterReasoning   = null;
        $masterReasoningMs = null;
        $masterMsgId       = null;
        $masterSlot        = $prep['settings'][7] ?? null;

        if ($masterSlot && $prep['master_enabled'] && ProviderRegistry::isSlotConfigured($masterSlot) && count($modelResults) > 1) {
            $evalPrompt = MultiModelOrchestrator::buildMasterPrompt($prep['prompt'], $modelResults);
            $masterRes  = MultiModelOrchestrator::runParallel([7 => $masterSlot], [['role' => 'user', 'model_name' => null, 'content' => $evalPrompt]], '');
            $mResp      = $masterRes[7] ?? null;
            if ($mResp && empty($mResp['error'])) {
                $masterEval        = $mResp['content'];
                $masterReasoning   = $mResp['reasoning'];
                $masterReasoningMs = $mResp['reasoning_ms'];
                $masterName        = $masterSlot['model_name'] ?? 'Master';
                $masterMsgId       = $msgModel->saveAiMessage(
                    $prep['conversation_id'],
                    $masterName . ' [Master]',
                    $masterEval,
                    $masterReasoning,
                    $masterReasoningMs,
                    [
                        'slot'              => 7,
                        'provider'          => $masterSlot['provider'],
                        'prompt_tokens'     => $mResp['prompt_tokens'],
                        'completion_tokens' => $mResp['completion_tokens'],
                        'latency_ms'        => $mResp['latency_ms'],
                        'cost_usd'          => $mResp['cost_usd'],
                    ]
                );
            }
        }

        (new ConversationModel())->builder()
            ->set('updated_at', date('Y-m-d H:i:s'))
            ->where('id', $prep['conversation_id'])
            ->update();

        return $this->respond([
            'conversation_id'     => $prep['conversation_id'],
            'uuid'                => $prep['uuid'],
            'persona_id'          => $prep['persona_id'],
            'user_message_id'     => $prep['user_message_id'],
            'models'              => $modelResults,
            'master_message_id'   => $masterMsgId,
            'master_eval'         => $masterEval,
            'master_reasoning'    => $masterReasoning,
            'master_reasoning_ms' => $masterReasoningMs,
            'master_model_name'   => $prep['settings'][7]['model_name'] ?? 'Master Evaluation',
        ]);
    }

    /**
     * POST /api/v1/chat/stream — Real-Time Server-Sent Events (SSE) streaming endpoint.
     */
    public function stream(): void
    {
        $prep = $this->prepareChatContext();
        if (isset($prep['error'])) {
            http_response_code($prep['status']);
            header('Content-Type: application/json');
            echo json_encode(['messages' => ['error' => $prep['error']]]);
            exit;
        }

        // Release PHP session lock immediately so parallel requests aren't blocked during streaming
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @set_time_limit(0);
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        $emit = static function (string $event, array $payload): void {
            echo "event: {$event}\n";
            echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
            @flush();
        };

        $slotDescriptors = [];
        foreach ($prep['active_models'] as $slot => $m) {
            $slotDescriptors[] = [
                'slot'       => $slot,
                'model_name' => $m['model_name'] ?? "Model {$slot}",
                'provider'   => $m['provider'],
            ];
        }

        $emit('meta', [
            'conversation_id'   => $prep['conversation_id'],
            'uuid'              => $prep['uuid'],
            'persona_id'        => $prep['persona_id'],
            'user_message_id'   => $prep['user_message_id'],
            'slots'             => $slotDescriptors,
            'master_model_name' => $prep['settings'][7]['model_name'] ?? 'Master Evaluation',
            'web_search_used'   => $prep['web_search'],
        ]);

        // Stream all worker slots concurrently
        $responses = MultiModelOrchestrator::streamParallel(
            $prep['active_models'],
            $prep['history'],
            $prep['system_instructions'],
            $emit,
            $prep['attachments'],
            $prep['web_search']
        );

        // Persist worker responses and emit saved message IDs
        $msgModel     = new MessageModel();
        $modelResults = [];

        foreach ($responses as $slot => $resp) {
            $modelName = $prep['settings'][$slot]['model_name'] ?? "Model {$slot}";
            $msgId     = null;
            if (empty($resp['error'])) {
                $msgId = $msgModel->saveAiMessage(
                    $prep['conversation_id'],
                    $modelName,
                    $resp['content'],
                    $resp['reasoning'],
                    $resp['reasoning_ms'],
                    [
                        'slot'              => $slot,
                        'provider'          => $prep['settings'][$slot]['provider'],
                        'prompt_tokens'     => $resp['prompt_tokens'],
                        'completion_tokens' => $resp['completion_tokens'],
                        'latency_ms'        => $resp['latency_ms'],
                        'cost_usd'          => $resp['cost_usd'],
                    ]
                );
                $emit('slot_saved', ['slot' => $slot, 'message_id' => $msgId]);
            }

            $modelResults[] = [
                'id'         => $msgId,
                'slot'       => $slot,
                'model_name' => $modelName,
                'provider'   => $prep['settings'][$slot]['provider'],
                'content'    => $resp['content'],
                'error'      => $resp['error'],
            ];
        }

        // Stream Master synthesis automatically once workers complete
        $masterSlot = $prep['settings'][7] ?? null;
        $validCount = count(array_filter($modelResults, static fn($r) => empty($r['error']) && !empty($r['content'])));

        if (!connection_aborted() && $masterSlot && $prep['master_enabled'] && ProviderRegistry::isSlotConfigured($masterSlot) && $validCount >= 2) {
            $masterName = $masterSlot['model_name'] ?? 'Master';
            $emit('master_start', ['model_name' => $masterName, 'provider' => $masterSlot['provider']]);

            $evalPrompt = MultiModelOrchestrator::buildMasterPrompt($prep['prompt'], $modelResults);
            $mResp      = MultiModelOrchestrator::streamSingle(
                7,
                $masterSlot,
                [['role' => 'user', 'model_name' => null, 'content' => $evalPrompt]],
                '',
                $emit
            );

            if (empty($mResp['error'])) {
                $masterMsgId = $msgModel->saveAiMessage(
                    $prep['conversation_id'],
                    $masterName . ' [Master]',
                    $mResp['content'],
                    $mResp['reasoning'],
                    $mResp['reasoning_ms'],
                    [
                        'slot'              => 7,
                        'provider'          => $masterSlot['provider'],
                        'prompt_tokens'     => $mResp['prompt_tokens'],
                        'completion_tokens' => $mResp['completion_tokens'],
                        'latency_ms'        => $mResp['latency_ms'],
                        'cost_usd'          => $mResp['cost_usd'],
                    ]
                );
                $emit('master_saved', ['message_id' => $masterMsgId]);
            }
        }

        (new ConversationModel())->builder()
            ->set('updated_at', date('Y-m-d H:i:s'))
            ->where('id', $prep['conversation_id'])
            ->update();

        $emit('done', ['conversation_id' => $prep['conversation_id']]);
        exit;
    }

    /**
     * POST /api/v1/chat/regenerate-slot — Re-run a single worker slot without re-running all 6.
     */
    public function regenerateSlot(): ResponseInterface
    {
        $body             = $this->request->getJSON(true) ?? [];
        $conversationId   = (int) ($body['conversation_id'] ?? 0);
        $slot             = (int) ($body['slot'] ?? 0);
        $replaceMessageId = (int) ($body['replace_message_id'] ?? 0);
        $userId           = auth()->id();

        if ($conversationId <= 0 || $slot < 1 || $slot > 6) {
            return $this->fail('Valid conversation_id and slot (1-6) are required.', 422);
        }

        $conv = (new ConversationModel())->findForUser($conversationId, $userId);
        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $settings = (new UserSettingModel())->getForUser($userId);
        $model    = $settings[$slot] ?? null;
        if (!$model || !ProviderRegistry::isSlotConfigured($model)) {
            return $this->fail('Requested slot is not configured.', 428);
        }

        $systemInstructions = '';
        if (!empty($conv['persona_id'])) {
            $persona = (new PersonaModel())->where('id', $conv['persona_id'])->where('user_id', $userId)->first();
            if ($persona) {
                $systemInstructions = trim((string) $persona['instructions']);
            }
        }

        $msgModel = new MessageModel();
        $history  = $msgModel->getForConversation($conversationId);

        // If replacing an existing AI message, build history strictly prior to that turn's AI replies
        $existingTarget = null;
        if ($replaceMessageId > 0) {
            $candidate = $msgModel->find($replaceMessageId);
            if ($candidate && (int) $candidate['conversation_id'] === $conversationId && $candidate['role'] === 'ai') {
                $existingTarget = $candidate;
                $history = array_values(array_filter($history, static fn($m) => (int) $m['id'] < $replaceMessageId));
            }
        }

        $res       = MultiModelOrchestrator::runParallel([$slot => $model], $history, $systemInstructions);
        $resp      = $res[$slot] ?? ['content' => '', 'reasoning' => null, 'reasoning_ms' => null, 'prompt_tokens' => null, 'completion_tokens' => null, 'latency_ms' => 0, 'cost_usd' => null, 'error' => 'Failed to execute slot.'];
        $modelName = $model['model_name'] ?? "Model {$slot}";

        if ($existingTarget !== null) {
            $msgModel->update($replaceMessageId, [
                'model_name'        => $modelName,
                'slot'              => $slot,
                'provider'          => $model['provider'],
                'content'           => $resp['content'],
                'reasoning'         => $resp['reasoning'],
                'reasoning_ms'      => $resp['reasoning_ms'],
                'prompt_tokens'     => $resp['prompt_tokens'],
                'completion_tokens' => $resp['completion_tokens'],
                'latency_ms'        => $resp['latency_ms'],
                'cost_usd'          => $resp['cost_usd'],
            ]);
            $msgId = $replaceMessageId;
        } else {
            $msgId = $msgModel->saveAiMessage($conversationId, $modelName, $resp['content'], $resp['reasoning'], $resp['reasoning_ms'], [
                'slot'              => $slot,
                'provider'          => $model['provider'],
                'prompt_tokens'     => $resp['prompt_tokens'],
                'completion_tokens' => $resp['completion_tokens'],
                'latency_ms'        => $resp['latency_ms'],
                'cost_usd'          => $resp['cost_usd'],
            ]);
        }

        return $this->respond([
            'id'                => $msgId,
            'slot'              => $slot,
            'model_name'        => $modelName,
            'provider'          => $model['provider'],
            'content'           => $resp['content'],
            'reasoning'         => $resp['reasoning'],
            'reasoning_ms'      => $resp['reasoning_ms'],
            'prompt_tokens'     => $resp['prompt_tokens'],
            'completion_tokens' => $resp['completion_tokens'],
            'latency_ms'        => $resp['latency_ms'],
            'cost_usd'          => $resp['cost_usd'],
            'error'             => $resp['error'],
        ]);
    }

    /**
     * POST /api/v1/messages/{id}/winner — Promote an AI reply or Master synthesis as shared next-turn context.
     */
    public function markWinner(int $messageId): ResponseInterface
    {
        $userId   = auth()->id();
        $msgModel = new MessageModel();
        $msg      = $msgModel->find($messageId);
        if (!$msg || $msg['role'] !== 'ai') {
            return $this->failNotFound('AI message not found.');
        }

        $conv = (new ConversationModel())->findForUser((int) $msg['conversation_id'], $userId);
        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $msgModel->markWinner((int) $msg['conversation_id'], $messageId);

        return $this->respond([
            'message_id' => $messageId,
            'is_winner'  => true,
            'message'    => 'Promoted as shared context for subsequent turns.',
        ]);
    }

    /**
     * Backward-compatible static/instance wrapper for ResponseParser (used by unit tests).
     */
    public function parseApiResponse(string $provider, ?string $raw, int $httpCode, int $elapsedMs = 0, string $curlErr = ''): array
    {
        return ResponseParser::parseNonStreaming($provider, $raw, $httpCode, $elapsedMs, $curlErr);
    }

    public static function extractInlineReasoning(string $text): array
    {
        return ResponseParser::extractInlineReasoning($text);
    }

    /**
     * Shared request validation, conversation persistence, web search grounding, and slot selection.
     *
     * @return array<string, mixed>
     */
    private function prepareChatContext(): array
    {
        $body           = $this->request->getJSON(true) ?? [];
        $prompt         = trim((string) ($body['prompt'] ?? ''));
        $fileContext    = trim((string) ($body['file_context'] ?? ''));
        $conversationId = (int) ($body['conversation_id'] ?? 0);
        $personaId      = (int) ($body['persona_id'] ?? 0);
        $webSearch      = !empty($body['web_search']);
        $requestedSlots = isset($body['active_slots']) && is_array($body['active_slots'])
            ? array_map('intval', $body['active_slots'])
            : null;
        $masterOverride = array_key_exists('master_enabled', $body)
            ? (bool) $body['master_enabled']
            : null;

        // Validate multimodal attachments (images + PDFs)
        $attachments = [];
        if (!empty($body['attachments']) && is_array($body['attachments'])) {
            $allowedMimes = ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'application/pdf'];
            foreach (array_slice($body['attachments'], 0, 5) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $mime = strtolower(trim((string) ($att['mime_type'] ?? '')));
                $b64  = trim((string) ($att['data_base64'] ?? ''));
                if (in_array($mime, $allowedMimes, true) && $b64 !== '' && strlen($b64) <= 14_000_000) {
                    $attachments[] = [
                        'name'        => mb_substr(trim((string) ($att['name'] ?? 'attachment')), 0, 120),
                        'mime_type'   => $mime,
                        'data_base64' => $b64,
                    ];
                }
            }
        }

        if ($prompt === '' && empty($attachments)) {
            return ['error' => 'Prompt cannot be empty.', 'status' => 422];
        }

        $userId    = auth()->id();
        $convModel = new ConversationModel();
        $uuid      = '';

        // Validate persona ownership upfront to prevent IDOR before persisting to conversations
        $systemInstructions = '';
        if ($personaId > 0) {
            $persona = (new PersonaModel())->where('id', $personaId)->where('user_id', $userId)->first();
            if (!$persona) {
                return ['error' => 'Invalid or unauthorized persona.', 'status' => 403];
            }
            $systemInstructions = trim((string) $persona['instructions']);
        }

        if ($conversationId === 0) {
            $title          = mb_substr($prompt ?: 'Image / File Query', 0, 45) . (mb_strlen($prompt) > 45 ? '...' : '');
            $conversationId = (int) $convModel->insert([
                'user_id'    => $userId,
                'title'      => $title,
                'persona_id' => $personaId > 0 ? $personaId : null,
            ], true);
            $newConv = $convModel->find($conversationId);
            $uuid    = $newConv['uuid'] ?? '';
        } else {
            $conv = $convModel->findForUser($conversationId, $userId);
            if (!$conv) {
                return ['error' => 'Conversation not found.', 'status' => 404];
            }
            $uuid = $conv['uuid'] ?? '';
            if ($personaId <= 0 && !empty($conv['persona_id'])) {
                $personaId = (int) $conv['persona_id'];
                $persona   = (new PersonaModel())->where('id', $personaId)->where('user_id', $userId)->first();
                if ($persona) {
                    $systemInstructions = trim((string) $persona['instructions']);
                }
            } elseif ($personaId > 0 && (int) ($conv['persona_id'] ?? 0) !== $personaId) {
                $convModel->update($conversationId, ['persona_id' => $personaId]);
            }
        }

        // Load settings & active worker slots
        $settings     = (new UserSettingModel())->getForUser($userId);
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
            return ['error' => 'No active AI models selected. Enable at least one model in the composer or configure models in Settings.', 'status' => 428];
        }

        // Save user message
        $msgModel  = new MessageModel();
        $userMsgId = $msgModel->saveUserMessage($conversationId, $prompt ?: '[Attached media]');

        // Optional Tavily / Brave web search grounding (decrypted server-side from encrypted slot 8)
        $searchContext = '';
        $searchSlot    = $settings[8] ?? null;
        if ($webSearch && $searchSlot && !empty($searchSlot['provider']) && !empty($searchSlot['api_key']) && $prompt !== '') {
            $searchRes = WebSearchService::search((string) $searchSlot['provider'], (string) $searchSlot['api_key'], $prompt);
            if ($searchRes['ok'] && $searchRes['context'] !== '') {
                $searchContext = $searchRes['context'];
            }
        }

        // Assemble transient prompt context (not persisted to DB)
        $fullPrompt = $prompt;
        $contextBlocks = [];
        if ($fileContext !== '') {
            $contextBlocks[] = "Context from attached files / URLs:\n---\n{$fileContext}\n---";
        }
        if ($searchContext !== '') {
            $contextBlocks[] = "Live Web Search Context:\n---\n{$searchContext}\n---";
        }
        if (!empty($contextBlocks)) {
            $fullPrompt = implode("\n\n", $contextBlocks) . "\n\nUser question: {$prompt}";
        }

        $history = $msgModel->getForConversation($conversationId);
        if (!empty($contextBlocks) && !empty($history)) {
            $lastKey = array_key_last($history);
            $history[$lastKey]['content'] = $fullPrompt;
        }

        $masterSlot    = $settings[7] ?? null;
        $masterEnabled = $masterOverride !== null ? $masterOverride : (bool) ($masterSlot['is_enabled'] ?? true);

        return [
            'conversation_id'     => $conversationId,
            'uuid'                => $uuid,
            'persona_id'          => $personaId,
            'user_message_id'     => $userMsgId,
            'prompt'              => $prompt,
            'settings'            => $settings,
            'active_models'       => $activeModels,
            'master_enabled'      => $masterEnabled,
            'system_instructions' => $systemInstructions,
            'history'             => $history,
            'attachments'         => $attachments,
            'web_search'          => $webSearch,
        ];
    }
}
