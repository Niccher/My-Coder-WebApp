<?php

declare(strict_types=1);

namespace App\Libraries\AI;

use App\Libraries\ProviderRegistry;

/**
 * ProviderRequestBuilder — Builds normalized HTTP request specs (url, headers, payload)
 * for all 10 supported AI providers, supporting streaming, per-slot tuning, multimodal
 * attachments, and native Gemini Google Search grounding.
 */
class ProviderRequestBuilder
{
    /**
     * @param array<string, mixed> $model
     * @param list<array<string, mixed>> $history
     * @param list<array{name: string, mime_type: string, data_base64: string}> $attachments
     * @return ?array{url: string, headers: list<string>, payload: string, model_id: string}
     */
    public static function build(
        array $model,
        array $history,
        string $systemInstructions = '',
        bool $stream = false,
        array $attachments = [],
        bool $webSearch = false
    ): ?array {
        $provider        = (string) ($model['provider'] ?? '');
        $apiKey          = (string) ($model['api_key'] ?? '');
        $name            = (string) ($model['model_name'] ?? '');
        $modelId         = ProviderRegistry::resolveModelId($provider, $name);
        $temperature     = isset($model['temperature']) && $model['temperature'] !== '' ? (float) $model['temperature'] : null;
        $maxTokens       = isset($model['max_tokens']) && $model['max_tokens'] !== '' ? (int) $model['max_tokens'] : null;
        $reasoningEffort = !empty($model['reasoning_effort']) ? strtolower((string) $model['reasoning_effort']) : null;

        switch ($provider) {
            case 'gemini':
                $action = $stream ? 'streamGenerateContent?alt=sse&key=' : 'generateContent?key=';
                $url    = 'https://generativelanguage.googleapis.com/v1beta/models/'
                    . rawurlencode($modelId) . ':' . $action . rawurlencode($apiKey);

                $body = [
                    'contents' => HistoryBuilder::buildGeminiContents($history, $name, $attachments),
                ];
                if ($systemInstructions !== '') {
                    $body['system_instruction'] = ['parts' => [['text' => $systemInstructions]]];
                }
                if ($webSearch) {
                    $body['tools'] = [['google_search' => new \stdClass()]];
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

                return [
                    'url'      => $url,
                    'headers'  => ['Content-Type: application/json'],
                    'payload'  => (string) json_encode($body),
                    'model_id' => $modelId,
                ];

            case 'anthropic':
                $url  = 'https://api.anthropic.com/v1/messages';
                $body = [
                    'model'      => $modelId,
                    'max_tokens' => $maxTokens ?? 4096,
                    'messages'   => HistoryBuilder::buildAnthropicMessages($history, $name, $attachments),
                ];
                if ($stream) {
                    $body['stream'] = true;
                }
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
                } elseif ($temperature !== null) {
                    $body['temperature'] = min(1.0, max(0.0, $temperature));
                }

                return [
                    'url'      => $url,
                    'headers'  => [
                        'Content-Type: application/json',
                        "x-api-key: {$apiKey}",
                        'anthropic-version: 2023-06-01',
                    ],
                    'payload'  => (string) json_encode($body),
                    'model_id' => $modelId,
                ];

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
                    'messages' => HistoryBuilder::buildOpenAiMessages($history, $name, $systemInstructions, $attachments),
                ];

                if ($stream) {
                    $body['stream'] = true;
                    if (in_array($provider, ['openai', 'deepseek', 'grok', 'groq', 'openrouter'], true)) {
                        $body['stream_options'] = ['include_usage' => true];
                    }
                }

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
                    $referer = function_exists('base_url') ? base_url() : 'http://localhost';
                    $headers[] = 'HTTP-Referer: ' . $referer;
                    $headers[] = 'X-Title: My Coder Chat';
                }

                return [
                    'url'      => $url,
                    'headers'  => $headers,
                    'payload'  => (string) json_encode($body),
                    'model_id' => $modelId,
                ];

            default:
                return null;
        }
    }
}
