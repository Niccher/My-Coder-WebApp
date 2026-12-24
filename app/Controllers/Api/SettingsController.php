<?php

/**
 * SettingsController — Save and retrieve per-user model configurations (slots 1–7),
 * encrypted Web Search settings (slot 8), toggle slot enabled states, and discover
 * & cache live models from provider endpoints.
 */

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\ProviderRegistry;
use App\Models\UserSettingModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class SettingsController extends BaseController
{
    use ResponseTrait;

    private const DISCOVERY_CACHE_TTL = 21600; // 6 hours
    private const SEARCH_SLOT = 8;

    /**
     * GET /api/v1/settings
     * Returns slots 1–7 (API keys masked) plus any 6h-cached discovered model lists.
     */
    public function index(): ResponseInterface
    {
        $userId = auth()->id();
        $model  = new UserSettingModel();
        $raw    = $model->getForUser($userId);

        $result = [];
        foreach ([1, 2, 3, 4, 5, 6, 7] as $slot) {
            $row      = $raw[$slot] ?? [];
            $provider = $row['provider'] ?? '';
            $hasKey   = !empty($row['api_key']);
            $cached   = $provider !== '' ? $this->getCachedModels($userId, $provider) : [];

            $result[$slot] = [
                'model_slot'        => $slot,
                'model_name'        => $row['model_name'] ?? '',
                'provider'          => $provider,
                'base_url'          => $row['base_url'] ?? '',
                'api_key'           => $hasKey ? $this->maskKey($row['api_key']) : '',
                'has_key'           => $hasKey,
                'is_configured'     => ProviderRegistry::isSlotConfigured($row),
                'history_limit'     => $row['history_limit'] ?? null,
                'temperature'       => $row['temperature'] ?? null,
                'max_tokens'        => $row['max_tokens'] ?? null,
                'reasoning_effort'  => $row['reasoning_effort'] ?? null,
                'is_enabled'        => $row['is_enabled'] ?? true,
                'input_cost_per_1m' => $row['input_cost_per_1m'] ?? null,
                'output_cost_per_1m'=> $row['output_cost_per_1m'] ?? null,
                'cached_models'     => $cached,
            ];
        }

        return $this->respond($result);
    }

    /**
     * POST/PUT/PATCH /api/v1/settings
     */
    public function save(): ResponseInterface
    {
        $userId = auth()->id();
        $body   = $this->request->getJSON(true);
        $slots  = $body['slots'] ?? [];

        if (empty($slots) || !is_array($slots)) {
            return $this->fail('No slots provided.', 422);
        }

        $model   = new UserSettingModel();
        $current = $model->getForUser($userId);

        foreach ($slots as $slot) {
            $slotNum   = (int) ($slot['slot'] ?? 0);
            $modelName = trim((string) ($slot['model_name'] ?? ''));
            $provider  = trim((string) ($slot['provider'] ?? ''));
            $apiKey    = trim((string) ($slot['api_key'] ?? ''));
            $baseUrl   = trim((string) ($slot['base_url'] ?? ''));

            if ($slotNum < 1 || $slotNum > 7) {
                continue;
            }

            $data = [
                'model_name'        => $modelName,
                'provider'          => $provider,
                'base_url'          => $baseUrl !== '' ? ProviderRegistry::sanitizeBaseUrl($baseUrl, $provider ?: 'custom') : null,
                'history_limit'     => isset($slot['history_limit']) && $slot['history_limit'] !== '' ? (int) $slot['history_limit'] : null,
                'temperature'       => isset($slot['temperature']) && $slot['temperature'] !== '' ? (float) $slot['temperature'] : null,
                'max_tokens'        => isset($slot['max_tokens']) && $slot['max_tokens'] !== '' ? (int) $slot['max_tokens'] : null,
                'reasoning_effort'  => isset($slot['reasoning_effort']) && $slot['reasoning_effort'] !== '' ? (string) $slot['reasoning_effort'] : null,
                'input_cost_per_1m' => isset($slot['input_cost_per_1m']) && $slot['input_cost_per_1m'] !== '' ? (float) $slot['input_cost_per_1m'] : null,
                'output_cost_per_1m'=> isset($slot['output_cost_per_1m']) && $slot['output_cost_per_1m'] !== '' ? (float) $slot['output_cost_per_1m'] : null,
                'is_enabled'        => array_key_exists('is_enabled', $slot)
                    ? (bool) $slot['is_enabled']
                    : ($current[$slotNum]['is_enabled'] ?? true),
            ];

            if (!empty($slot['clear_key']) || $provider === '') {
                $data['api_key'] = null;
            } elseif ($apiKey !== '' && !str_starts_with($apiKey, '****')) {
                $data['api_key'] = $apiKey;
            } elseif (isset($current[$slotNum]['api_key'])) {
                $data['api_key'] = $current[$slotNum]['api_key'];
            }

            $model->saveSlot($userId, $slotNum, $data);
        }

        return $this->respond(['message' => 'Settings saved successfully.']);
    }

    /**
     * PATCH /api/v1/settings/slot/{slot}/toggle
     */
    public function toggleSlot(int $slot): ResponseInterface
    {
        if ($slot < 1 || $slot > 7) {
            return $this->fail('Invalid slot number.', 422);
        }

        $userId  = auth()->id();
        $body    = $this->request->getJSON(true) ?? [];
        $model   = new UserSettingModel();
        $current = $model->getForUser($userId);

        if (!isset($current[$slot])) {
            return $this->failNotFound('Slot is not configured.');
        }

        $newState = array_key_exists('is_enabled', $body)
            ? (bool) $body['is_enabled']
            : !($current[$slot]['is_enabled'] ?? true);

        $model->saveSlot($userId, $slot, ['is_enabled' => $newState]);

        return $this->respond(['slot' => $slot, 'is_enabled' => $newState]);
    }

    /**
     * GET /api/v1/settings/search — Returns masked encrypted Web Search config (slot 8).
     */
    public function getSearchSettings(): ResponseInterface
    {
        $userId = auth()->id();
        $raw    = (new UserSettingModel())->getForUser($userId);
        $row    = $raw[self::SEARCH_SLOT] ?? [];
        $hasKey = !empty($row['api_key']);

        return $this->respond([
            'provider' => (string) ($row['provider'] ?? ''),
            'has_key'  => $hasKey,
            'api_key'  => $hasKey ? $this->maskKey((string) $row['api_key']) : '',
        ]);
    }

    /**
     * POST /api/v1/settings/search — Saves Tavily/Brave search provider & encrypted key in slot 8.
     */
    public function saveSearchSettings(): ResponseInterface
    {
        $userId   = auth()->id();
        $body     = $this->request->getJSON(true) ?? [];
        $provider = strtolower(trim((string) ($body['provider'] ?? '')));
        $apiKey   = trim((string) ($body['api_key'] ?? ''));

        if (!in_array($provider, ['', 'tavily', 'brave'], true)) {
            return $this->fail('Unsupported web search provider.', 422);
        }

        $model   = new UserSettingModel();
        $current = $model->getForUser($userId);

        $data = [
            'provider'   => $provider,
            'model_name' => 'web_search',
            'is_enabled' => true,
        ];

        if (!empty($body['clear_key']) || $provider === '') {
            $data['api_key'] = null;
        } elseif ($apiKey !== '' && !str_starts_with($apiKey, '****')) {
            $data['api_key'] = $apiKey;
        } elseif (!empty($current[self::SEARCH_SLOT]['api_key'])) {
            $data['api_key'] = $current[self::SEARCH_SLOT]['api_key'];
        }

        $model->saveSlot($userId, self::SEARCH_SLOT, $data);

        return $this->respond(['message' => 'Web Search configuration saved (encrypted).']);
    }

    /**
     * POST /api/v1/models/discover — Queries live `/models` endpoint and caches results for 6 hours.
     */
    public function discoverModels(): ResponseInterface
    {
        $userId   = auth()->id();
        $body     = $this->request->getJSON(true) ?? [];
        $provider = trim((string) ($body['provider'] ?? ''));
        $apiKey   = trim((string) ($body['api_key'] ?? ''));
        $baseUrl  = trim((string) ($body['base_url'] ?? ''));
        $slot     = (int) ($body['slot'] ?? 0);

        if ($provider === '') {
            return $this->fail('Provider is required.', 422);
        }

        if (($apiKey === '' || str_starts_with($apiKey, '****')) && $slot >= 1 && $slot <= 7) {
            $current = (new UserSettingModel())->getForUser($userId);
            if (!empty($current[$slot]['api_key'])) {
                $apiKey = (string) $current[$slot]['api_key'];
            }
            if ($baseUrl === '' && !empty($current[$slot]['base_url'])) {
                $baseUrl = (string) $current[$slot]['base_url'];
            }
        }

        $result = ProviderRegistry::discoverModels($provider, $apiKey, $baseUrl !== '' ? $baseUrl : null);

        if ($result['source'] === 'live' && !empty($result['models'])) {
            $this->saveCachedModels($userId, $provider, $result['models']);
        }

        return $this->respond($result);
    }

    /**
     * @return list<string>
     */
    private function getCachedModels(int $userId, string $provider): array
    {
        if (!function_exists('cache')) {
            return [];
        }
        try {
            $val = cache("discovered_models_{$userId}_{$provider}");
            return is_array($val) ? $val : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param list<string> $models
     */
    private function saveCachedModels(int $userId, string $provider, array $models): void
    {
        if (!function_exists('cache')) {
            return;
        }
        try {
            cache()->save("discovered_models_{$userId}_{$provider}", $models, self::DISCOVERY_CACHE_TTL);
        } catch (\Throwable) {
            // Ignore cache write errors
        }
    }

    private function maskKey(string $key): string
    {
        $len = strlen($key);
        if ($len <= 8) {
            return '****';
        }
        return substr($key, 0, 4) . str_repeat('*', min($len - 8, 20)) . substr($key, -4);
    }
}
