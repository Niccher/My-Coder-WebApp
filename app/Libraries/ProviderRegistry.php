<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * ProviderRegistry — Canonical catalog of AI providers, curated up-to-date model lists,
 * legacy display-name aliases, endpoint metadata, and live `/models` discovery.
 */
class ProviderRegistry
{
    /**
     * All supported provider keys with UI metadata and API defaults.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function providers(): array
    {
        return [
            'openai' => [
                'label'            => 'OpenAI',
                'initials'         => 'AI',
                'bg'               => '#10a37f',
                'icon'             => 'fa-robot',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.openai.com/v1',
                'default_model'    => 'gpt-4.1',
                'models'           => [
                    'gpt-5',
                    'gpt-4.1',
                    'gpt-4.1-mini',
                    'gpt-4o',
                    'gpt-4o-mini',
                    'o3',
                    'o4-mini',
                    'o3-mini',
                ],
            ],
            'anthropic' => [
                'label'            => 'Anthropic (Claude)',
                'initials'         => 'CL',
                'bg'               => '#d97757',
                'icon'             => 'fa-sparkles',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.anthropic.com/v1',
                'default_model'    => 'claude-sonnet-4-5',
                'models'           => [
                    'claude-sonnet-4-5',
                    'claude-opus-4-1',
                    'claude-3-7-sonnet-latest',
                    'claude-3-5-sonnet-latest',
                    'claude-3-5-haiku-latest',
                ],
            ],
            'gemini' => [
                'label'            => 'Google Gemini',
                'initials'         => 'G',
                'bg'               => '#4285f4',
                'icon'             => 'fa-microchip',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
                'default_model'    => 'gemini-2.5-flash',
                'models'           => [
                    'gemini-2.5-pro',
                    'gemini-2.5-flash',
                    'gemini-2.5-flash-lite',
                    'gemini-2.0-flash',
                ],
            ],
            'deepseek' => [
                'label'            => 'DeepSeek',
                'initials'         => 'DS',
                'bg'               => '#1a73e8',
                'icon'             => 'fa-brain',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.deepseek.com/v1',
                'default_model'    => 'deepseek-chat',
                'models'           => [
                    'deepseek-chat',
                    'deepseek-reasoner',
                ],
            ],
            'grok' => [
                'label'            => 'Grok (xAI)',
                'initials'         => 'X',
                'bg'               => '#111827',
                'icon'             => 'fa-bolt',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.x.ai/v1',
                'default_model'    => 'grok-3',
                'models'           => [
                    'grok-4',
                    'grok-3',
                    'grok-3-mini',
                ],
            ],
            'kimi' => [
                'label'            => 'Kimi (Moonshot)',
                'initials'         => 'K',
                'bg'               => '#7b2ff7',
                'icon'             => 'fa-moon',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.moonshot.cn/v1',
                'default_model'    => 'kimi-k2-0711-preview',
                'models'           => [
                    'kimi-k2-0711-preview',
                    'kimi-thinking-preview',
                    'moonshot-v1-32k',
                    'moonshot-v1-128k',
                ],
            ],
            'minimax' => [
                'label'            => 'MiniMax',
                'initials'         => 'MM',
                'bg'               => '#ff6b35',
                'icon'             => 'fa-comments',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.minimax.io/v1',
                'default_model'    => 'MiniMax-M1',
                'models'           => [
                    'MiniMax-M1',
                    'MiniMax-Text-01',
                    'abab6.5s-chat',
                ],
            ],
            'groq' => [
                'label'            => 'Groq (Fast Open-Source)',
                'initials'         => 'GQ',
                'bg'               => '#f55036',
                'icon'             => 'fa-gauge-high',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://api.groq.com/openai/v1',
                'default_model'    => 'llama-3.3-70b-versatile',
                'models'           => [
                    'llama-3.3-70b-versatile',
                    'llama-3.1-8b-instant',
                    'deepseek-r1-distill-llama-70b',
                    'qwen/qwen3-32b',
                    'groq/compound',
                ],
            ],
            'openrouter' => [
                'label'            => 'OpenRouter',
                'initials'         => 'OR',
                'bg'               => '#2563eb',
                'icon'             => 'fa-network-wired',
                'requires_key'     => true,
                'supports_base_url'=> false,
                'default_base_url' => 'https://openrouter.ai/api/v1',
                'default_model'    => 'meta-llama/llama-3.3-70b-instruct:free',
                'models'           => [
                    'anthropic/claude-sonnet-4',
                    'openai/gpt-4.1',
                    'google/gemini-2.5-flash',
                    'deepseek/deepseek-r1:free',
                    'meta-llama/llama-3.3-70b-instruct:free',
                    'google/gemma-3-27b-it:free',
                ],
            ],
            'custom' => [
                'label'            => 'Custom / Local (Ollama, LM Studio, vLLM)',
                'initials'         => 'LC',
                'bg'               => '#0d9488',
                'icon'             => 'fa-server',
                'requires_key'     => false,
                'supports_base_url'=> true,
                'default_base_url' => 'http://localhost:11434/v1',
                'default_model'    => 'llama3.2',
                'models'           => [
                    'llama3.2',
                    'qwen2.5-coder:7b',
                    'deepseek-r1:8b',
                    'mistral',
                    'codellama',
                ],
            ],
        ];
    }

    /**
     * Provider options map [key => label] for dropdowns.
     *
     * @return array<string, string>
     */
    public static function providerOptions(): array
    {
        $out = [];
        foreach (self::providers() as $key => $meta) {
            $out[$key] = $meta['label'];
        }
        return $out;
    }

    /**
     * Curated model options map [provider => list<string>].
     *
     * @return array<string, list<string>>
     */
    public static function curatedModels(): array
    {
        $out = [];
        foreach (self::providers() as $key => $meta) {
            $out[$key] = $meta['models'];
        }
        return $out;
    }

    /**
     * Legacy display-name aliases so existing user_settings rows continue working seamlessly.
     */
    public static function resolveModelId(string $provider, string $name): string
    {
        $trimmed = trim($name);
        $providers = self::providers();
        $default = $providers[$provider]['default_model'] ?? $trimmed;

        if ($trimmed === '') {
            return $default;
        }

        $legacyAliases = [
            'gemini' => [
                'Gemini 2.0 Flash' => 'gemini-2.0-flash',
                'Gemini 2.0 Pro'   => 'gemini-2.5-pro',
                'Gemini 1.5 Flash' => 'gemini-2.5-flash',
                'Gemini 1.5 Pro'   => 'gemini-2.5-pro',
            ],
            'deepseek' => [
                'DeepSeek R1' => 'deepseek-reasoner',
                'DeepSeek V3' => 'deepseek-chat',
            ],
            'grok' => [
                'Grok-2'      => 'grok-3',
                'Grok-2 Mini' => 'grok-3-mini',
                'Grok-3'      => 'grok-3',
            ],
            'openai' => [
                'GPT-4o'      => 'gpt-4o',
                'GPT-4o Mini' => 'gpt-4o-mini',
                'GPT-4 Turbo' => 'gpt-4.1',
                'o1'          => 'o3',
                'o3 Mini'     => 'o3-mini',
            ],
            'kimi' => [
                'Kimi k1.5' => 'kimi-thinking-preview',
            ],
            'minimax' => [
                'MiniMax-Text-01' => 'MiniMax-Text-01',
                'abab5.5-chat'    => 'abab6.5s-chat',
            ],
            'groq' => [
                'Llama 3.3 70B Versatile' => 'llama-3.3-70b-versatile',
                'Llama 3.1 8B Instant'    => 'llama-3.1-8b-instant',
                'Qwen3 32B'               => 'qwen/qwen3-32b',
                'Grok Compound'           => 'groq/compound',
            ],
            'openrouter' => [
                'Llama 3.3 70B (Free)' => 'meta-llama/llama-3.3-70b-instruct:free',
                'Llama 3.2 3B (Free)'  => 'meta-llama/llama-3.2-3b-instruct:free',
                'Gemma 3 27B (Free)'   => 'google/gemma-3-27b-it:free',
                'Gemma 3 12B (Free)'   => 'google/gemma-3-12b-it:free',
            ],
        ];

        if (isset($legacyAliases[$provider][$trimmed])) {
            return $legacyAliases[$provider][$trimmed];
        }

        // Pass raw model IDs straight through (supports live-discovered and custom model IDs)
        return $trimmed;
    }

    /**
     * Validate a custom base URL (must be http:// or https://) and block cloud metadata
     * endpoints and internal Docker infrastructure hostnames (SSRF guard).
     */
    public static function sanitizeBaseUrl(?string $url, string $provider = 'custom'): string
    {
        $providers = self::providers();
        $default = $providers[$provider]['default_base_url'] ?? 'http://localhost:11434/v1';

        $clean = trim((string) $url);
        if ($clean === '') {
            return $default;
        }

        $parsed = parse_url($clean);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host   = strtolower(trim((string) ($parsed['host'] ?? ''), '[]'));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return $default;
        }

        // Always block cloud metadata endpoints and internal container services
        $blockedHosts = [
            '169.254.169.254',
            '169.254.170.2',
            'fd00:ec2::254',
            'metadata.google.internal',
            'metadata.goog',
            'mysql',
            'coder-mysql',
            'dozzle',
            'coder-dozzle',
            'coder-webapp',
        ];
        if (in_array($host, $blockedHosts, true) || str_starts_with($host, '169.254.')) {
            return $default;
        }

        return rtrim($clean, '/');
    }

    /**
     * Determine whether a saved slot is ready to be queried.
     */
    public static function isSlotConfigured(array $slot): bool
    {
        $provider = trim((string) ($slot['provider'] ?? ''));
        $modelName = trim((string) ($slot['model_name'] ?? ''));
        if ($provider === '' || $modelName === '') {
            return false;
        }

        if ($provider === 'custom') {
            return true; // API key is optional for local servers; base_url defaults to localhost:11434/v1
        }

        return !empty($slot['api_key']);
    }

    /**
     * Query a provider's live `/models` endpoint with graceful fallback to curated models.
     *
     * @return array{provider: string, source: string, models: list<string>, warning?: string}
     */
    public static function discoverModels(string $provider, string $apiKey = '', ?string $baseUrl = null): array
    {
        $providers = self::providers();
        if (!isset($providers[$provider])) {
            return [
                'provider' => $provider,
                'source'   => 'fallback',
                'models'   => [],
                'warning'  => 'Unsupported provider.',
            ];
        }

        $fallback = $providers[$provider]['models'];
        if ($providers[$provider]['requires_key'] && $apiKey === '') {
            return [
                'provider' => $provider,
                'source'   => 'fallback',
                'models'   => $fallback,
                'warning'  => 'Enter or save an API key to fetch live models from this provider.',
            ];
        }

        $endpoint = self::buildModelsEndpoint($provider, $apiKey, $baseUrl);
        $headers  = self::buildDiscoveryHeaders($provider, $apiKey);

        $response = self::httpGetJson($endpoint, $headers);

        // Ollama fallback: if /v1/models fails on custom endpoint, try Ollama's /api/tags
        if ($provider === 'custom' && !$response['ok']) {
            $rootUrl = preg_replace('#/v1/?$#', '', self::sanitizeBaseUrl($baseUrl, 'custom'));
            $ollamaResp = self::httpGetJson($rootUrl . '/api/tags', $headers);
            if ($ollamaResp['ok'] && !empty($ollamaResp['data']['models']) && is_array($ollamaResp['data']['models'])) {
                $ids = [];
                foreach ($ollamaResp['data']['models'] as $item) {
                    if (!empty($item['name'])) {
                        $ids[] = (string) $item['name'];
                    }
                }
                if (!empty($ids)) {
                    sort($ids, SORT_NATURAL | SORT_FLAG_CASE);
                    return [
                        'provider' => $provider,
                        'source'   => 'live',
                        'models'   => array_values(array_unique($ids)),
                    ];
                }
            }
        }

        if (!$response['ok']) {
            return [
                'provider' => $provider,
                'source'   => 'fallback',
                'models'   => $fallback,
                'warning'  => $response['error'] ?? 'Could not fetch live models; showing curated list.',
            ];
        }

        $models = self::extractModelIds($provider, $response['data']);
        if (empty($models)) {
            return [
                'provider' => $provider,
                'source'   => 'fallback',
                'models'   => $fallback,
                'warning'  => 'Provider returned an empty model list; showing curated list.',
            ];
        }

        return [
            'provider' => $provider,
            'source'   => 'live',
            'models'   => $models,
        ];
    }

    /**
     * Extract normalized model IDs from a provider's `/models` JSON payload.
     *
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function extractModelIds(string $provider, array $data): array
    {
        $ids = [];

        if ($provider === 'gemini') {
            foreach (($data['models'] ?? []) as $item) {
                if (!is_array($item) || empty($item['name'])) {
                    continue;
                }
                $methods = $item['supportedGenerationMethods'] ?? [];
                if (!empty($methods) && !in_array('generateContent', $methods, true)) {
                    continue;
                }
                $id = preg_replace('#^models/#', '', (string) $item['name']);
                if ($id !== '') {
                    $ids[] = $id;
                }
            }
        } elseif (!empty($data['data']) && is_array($data['data'])) {
            foreach ($data['data'] as $item) {
                if (is_array($item) && !empty($item['id'])) {
                    $ids[] = (string) $item['id'];
                }
            }
        } elseif (!empty($data['models']) && is_array($data['models'])) {
            foreach ($data['models'] as $item) {
                if (is_array($item) && !empty($item['id'])) {
                    $ids[] = (string) $item['id'];
                } elseif (is_array($item) && !empty($item['name'])) {
                    $ids[] = (string) $item['name'];
                }
            }
        }

        // Filter out obvious non-chat models (embeddings, whisper, tts, dall-e, moderation) for OpenAI
        if ($provider === 'openai') {
            $ids = array_values(array_filter($ids, static function (string $id): bool {
                return !preg_match('/^(text-embedding|whisper|tts-|dall-e|omni-moderation|text-moderation|babbage|davinci)/i', $id);
            }));
        }

        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);

        // Generous ceiling so full OpenRouter catalogs (including qwen/*, x-ai/*) are never clipped
        if (count($ids) > 800) {
            $ids = array_slice($ids, 0, 800);
        }

        return $ids;
    }

    private static function buildModelsEndpoint(string $provider, string $apiKey, ?string $baseUrl): string
    {
        return match ($provider) {
            'gemini'     => 'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode($apiKey),
            'anthropic'  => 'https://api.anthropic.com/v1/models',
            'openai'     => 'https://api.openai.com/v1/models',
            'deepseek'   => 'https://api.deepseek.com/v1/models',
            'grok'       => 'https://api.x.ai/v1/models',
            'kimi'       => 'https://api.moonshot.cn/v1/models',
            'minimax'    => 'https://api.minimax.io/v1/models',
            'groq'       => 'https://api.groq.com/openai/v1/models',
            'openrouter' => 'https://openrouter.ai/api/v1/models',
            'custom'     => self::sanitizeBaseUrl($baseUrl, 'custom') . '/models',
            default      => '',
        };
    }

    /**
     * @return list<string>
     */
    private static function buildDiscoveryHeaders(string $provider, string $apiKey): array
    {
        $headers = ['Accept: application/json'];

        if ($provider === 'anthropic') {
            $headers[] = 'x-api-key: ' . $apiKey;
            $headers[] = 'anthropic-version: 2023-06-01';
        } elseif ($provider !== 'gemini' && $apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }

        return $headers;
    }

    /**
     * @param list<string> $headers
     * @return array{ok: bool, data: array<string, mixed>, error?: string}
     */
    private static function httpGetJson(string $url, array $headers): array
    {
        if ($url === '' || !function_exists('curl_init')) {
            return ['ok' => false, 'data' => [], 'error' => 'HTTP client unavailable.'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET        => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $raw === '') {
            return ['ok' => false, 'data' => [], 'error' => $curlErr ?: 'Empty response from provider.'];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'data' => [], 'error' => "Invalid JSON response (HTTP {$httpCode})."];
        }

        if ($httpCode >= 400) {
            $msg = $decoded['error']['message'] ?? $decoded['message'] ?? "HTTP {$httpCode} error.";
            return ['ok' => false, 'data' => $decoded, 'error' => (string) $msg];
        }

        return ['ok' => true, 'data' => $decoded];
    }
}
