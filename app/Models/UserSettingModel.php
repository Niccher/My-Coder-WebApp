<?php

namespace App\Models;

use CodeIgniter\Model;

class UserSettingModel extends Model
{
    protected $table      = 'user_settings';
    protected $primaryKey = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'model_slot',
        'model_name',
        'api_key',
        'provider',
        'base_url',
        'history_limit',
        'temperature',
        'max_tokens',
        'reasoning_effort',
        'is_enabled',
        'input_cost_per_1m',
        'output_cost_per_1m',
    ];

    /**
     * Get all model slots for a user (slots 1–6 = regular worker models, slot 7 = master)
     */
    public function getForUser(int $userId): array
    {
        $rows = $this->where('user_id', $userId)->orderBy('model_slot', 'ASC')->findAll();
        $settings = [];
        $encrypter = clone \Config\Services::encrypter(); // safe copy

        foreach ($rows as $row) {
            // Attempt to decrypt the API key
            if (!empty($row['api_key'])) {
                try {
                    // We base64 encode/decode ciphertext to store safely in varchar/text
                    $ciphertext = base64_decode($row['api_key']);
                    if ($ciphertext !== false) {
                        $decrypted = $encrypter->decrypt($ciphertext);
                        $row['api_key'] = $decrypted;
                    }
                } catch (\Exception $e) {
                    // Fallback: This key might be from before encryption was enabled
                    // so we leave it as plain text.
                }
            }
            // Expose typed nullable fields cleanly
            $row['history_limit']    = isset($row['history_limit']) && $row['history_limit'] !== '' ? (int) $row['history_limit'] : null;
            $row['temperature']      = isset($row['temperature']) && $row['temperature'] !== '' ? (float) $row['temperature'] : null;
            $row['max_tokens']       = isset($row['max_tokens']) && $row['max_tokens'] !== '' ? (int) $row['max_tokens'] : null;
            $row['reasoning_effort'] = !empty($row['reasoning_effort']) ? (string) $row['reasoning_effort'] : null;
            $row['base_url']         = !empty($row['base_url']) ? (string) $row['base_url'] : null;
            $row['is_enabled']       = array_key_exists('is_enabled', $row) ? ((int) $row['is_enabled'] === 1) : true;
            $row['input_cost_per_1m']  = isset($row['input_cost_per_1m']) && $row['input_cost_per_1m'] !== '' ? (float) $row['input_cost_per_1m'] : null;
            $row['output_cost_per_1m'] = isset($row['output_cost_per_1m']) && $row['output_cost_per_1m'] !== '' ? (float) $row['output_cost_per_1m'] : null;
            $settings[$row['model_slot']] = $row;
        }
        return $settings;
    }

    /**
     * Upsert a model slot for a user
     */
    public function saveSlot(int $userId, int $slot, array $data): void
    {
        if (isset($data['api_key']) && $data['api_key'] !== '') {
            $encrypter = \Config\Services::encrypter();
            // Store as base64 to avoid binary truncation issues in DB
            $data['api_key'] = base64_encode($encrypter->encrypt($data['api_key']));
        }

        // Sanitize history_limit: must be a positive int or null (unlimited)
        if (array_key_exists('history_limit', $data)) {
            $limit = (int) ($data['history_limit'] ?? 0);
            $data['history_limit'] = $limit > 0 ? $limit : null;
        }

        // Sanitize temperature: clamp to [0.0, 2.0] or null
        if (array_key_exists('temperature', $data)) {
            if ($data['temperature'] === null || $data['temperature'] === '') {
                $data['temperature'] = null;
            } else {
                $temp = (float) $data['temperature'];
                $data['temperature'] = round(max(0.0, min(2.0, $temp)), 2);
            }
        }

        // Sanitize max_tokens: positive int or null
        if (array_key_exists('max_tokens', $data)) {
            $maxTok = (int) ($data['max_tokens'] ?? 0);
            $data['max_tokens'] = $maxTok > 0 ? min($maxTok, 1000000) : null;
        }

        // Sanitize reasoning_effort: low | medium | high | null
        if (array_key_exists('reasoning_effort', $data)) {
            $effort = strtolower(trim((string) ($data['reasoning_effort'] ?? '')));
            $data['reasoning_effort'] = in_array($effort, ['low', 'medium', 'high'], true) ? $effort : null;
        }

        // Sanitize base_url
        if (array_key_exists('base_url', $data)) {
            $url = trim((string) ($data['base_url'] ?? ''));
            $data['base_url'] = $url !== '' ? rtrim($url, '/') : null;
        }

        // Sanitize is_enabled
        if (array_key_exists('is_enabled', $data)) {
            $data['is_enabled'] = $data['is_enabled'] ? 1 : 0;
        }

        // Sanitize optional custom pricing overrides (USD per 1M tokens)
        foreach (['input_cost_per_1m', 'output_cost_per_1m'] as $rateField) {
            if (array_key_exists($rateField, $data)) {
                if ($data[$rateField] === null || $data[$rateField] === '') {
                    $data[$rateField] = null;
                } else {
                    $data[$rateField] = round(max(0.0, min(10000.0, (float) $data[$rateField])), 4);
                }
            }
        }

        $existing = $this->where('user_id', $userId)->where('model_slot', $slot)->first();
        $data['user_id']    = $userId;
        $data['model_slot'] = $slot;

        if ($existing) {
            $this->update($existing['id'], $data);
        } else {
            $this->insert($data);
        }
    }
}
