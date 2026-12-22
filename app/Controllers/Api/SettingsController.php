<?php

/**
 * SettingsController — Save and retrieve per-user model configurations,
 * toggle slot enabled states, and discover live models from provider endpoints.
 *
 * Slots 1–6 are standard AI worker models. Slot 7 is the Master Model (evaluator).
 *
 * Supported providers:
 *   openai | anthropic | gemini | deepseek | grok | kimi | minimax | groq | openrouter | custom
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

    /**
     * GET /api/v1/settings
     * Returns the current user's model config for all 7 slots.
     * API keys are masked (only first/last 4 chars visible).
     */
    public function index(): ResponseInterface
    {
        $userId = auth()->id();
        $model  = new UserSettingModel();
        $raw    = $model->getForUser($userId);

        $result = [];
        foreach ([1, 2, 3, 4, 5, 6, 7] as $slot) {
            $row = $raw[$slot] ?? [];
            $provider = $row['provider'] ?? '';
            $hasKey   = !empty($row['api_key']);
            $result[$slot] = [
                'model_slot'       => $slot,
                'model_name'       => $row['model_name'] ?? '',
                'provider'         => $provider,
                'base_url'         => $row['base_url'] ?? '',
                'api_key'          => $hasKey ? $this->maskKey($row['api_key']) : '',
                'has_key'          => $hasKey,
                'is_configured'    => ProviderRegistry::isSlotConfigured($row),
                'history_limit'    => $row['history_limit'] ?? null,
                'temperature'      => $row['temperature'] ?? null,
                'max_tokens'       => $row['max_tokens'] ?? null,
                'reasoning_effort' => $row['reasoning_effort'] ?? null,
                'is_enabled'       => $row['is_enabled'] ?? true,
            ];
        }

        return $this->respond($result);
    }

    /**
     * POST/PUT/PATCH /api/v1/settings
     *
     * Body (JSON):
     *   slots: [
     *     {
     *       slot: 1, model_name: "gemini-2.5-flash", provider: "gemini", api_key: "AIza...",
     *       base_url: null, history_limit: 20, temperature: 0.7, max_tokens: 4096,
     *       reasoning_effort: "medium", is_enabled: true
     *     },
     *     ...
     *   ]
     *
     * If api_key is empty or starts with "****", the existing key is preserved.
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

            $historyLimit    = isset($slot['history_limit']) && $slot['history_limit'] !== '' ? (int) $slot['history_limit'] : null;
            $temperature     = isset($slot['temperature']) && $slot['temperature'] !== '' ? (float) $slot['temperature'] : null;
            $maxTokens       = isset($slot['max_tokens']) && $slot['max_tokens'] !== '' ? (int) $slot['max_tokens'] : null;
            $reasoningEffort = isset($slot['reasoning_effort']) && $slot['reasoning_effort'] !== '' ? (string) $slot['reasoning_effort'] : null;
            $isEnabled       = array_key_exists('is_enabled', $slot)
                ? (bool) $slot['is_enabled']
                : ($current[$slotNum]['is_enabled'] ?? true);

            $data = [
                'model_name'       => $modelName,
                'provider'         => $provider,
                'base_url'         => $baseUrl !== '' ? ProviderRegistry::sanitizeBaseUrl($baseUrl, $provider ?: 'custom') : null,
                'history_limit'    => $historyLimit,
                'temperature'      => $temperature,
                'max_tokens'       => $maxTokens,
                'reasoning_effort' => $reasoningEffort,
                'is_enabled'       => $isEnabled,
            ];

            // Only update key if a new one was provided (not masked placeholder)
            if ($apiKey !== '' && !str_starts_with($apiKey, '****')) {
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
     * Persists quick mute/unmute toggle for a slot (1–7) directly from the composer.
     */
    public function toggleSlot(int $slot): ResponseInterface
    {
        if ($slot < 1 || $slot > 7) {
            return $this->fail('Invalid slot number.', 422);
        }

        $userId = auth()->id();
        $body   = $this->request->getJSON(true) ?? [];
        $model  = new UserSettingModel();
        $current = $model->getForUser($userId);

        if (!isset($current[$slot])) {
            return $this->failNotFound('Slot is not configured.');
        }

        $newState = array_key_exists('is_enabled', $body)
            ? (bool) $body['is_enabled']
            : !($current[$slot]['is_enabled'] ?? true);

        $model->saveSlot($userId, $slot, ['is_enabled' => $newState]);

        return $this->respond([
            'slot'       => $slot,
            'is_enabled' => $newState,
        ]);
    }

    /**
     * POST /api/v1/models/discover
     * Queries a provider's live `/models` endpoint (with fallback to curated catalog).
     *
     * Body (JSON):
     *   provider string  — Provider key
     *   api_key  string? — Optional unsaved API key from the form
     *   base_url string? — Optional custom/local base URL
     *   slot     int?    — Optional slot number to reuse saved encrypted key
     */
    public function discoverModels(): ResponseInterface
    {
        $body     = $this->request->getJSON(true) ?? [];
        $provider = trim((string) ($body['provider'] ?? ''));
        $apiKey   = trim((string) ($body['api_key'] ?? ''));
        $baseUrl  = trim((string) ($body['base_url'] ?? ''));
        $slot     = (int) ($body['slot'] ?? 0);

        if ($provider === '') {
            return $this->fail('Provider is required.', 422);
        }

        // Reuse saved decrypted key for this slot if the form input is blank or masked
        if (($apiKey === '' || str_starts_with($apiKey, '****')) && $slot >= 1 && $slot <= 7) {
            $userId  = auth()->id();
            $model   = new UserSettingModel();
            $current = $model->getForUser($userId);
            if (!empty($current[$slot]['api_key'])) {
                $apiKey = (string) $current[$slot]['api_key'];
            }
            if ($baseUrl === '' && !empty($current[$slot]['base_url'])) {
                $baseUrl = (string) $current[$slot]['base_url'];
            }
        }

        $result = ProviderRegistry::discoverModels($provider, $apiKey, $baseUrl !== '' ? $baseUrl : null);

        return $this->respond($result);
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
