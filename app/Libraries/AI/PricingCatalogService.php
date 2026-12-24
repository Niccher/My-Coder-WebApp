<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * PricingCatalogService — Fetches and caches live model pricing (USD per 1M tokens)
 * from OpenRouter's public keyless `/api/v1/models` catalog for 24 hours.
 */
class PricingCatalogService
{
    private const CACHE_KEY = 'mc_live_pricing_catalog_v1';
    private const CACHE_TTL = 86400; // 24 hours

    /** @var ?array{synced_at: ?string, source: string, count: int, rates: array<string, array{0: float, 1: float}>} */
    private static ?array $memoryCache = null;

    /**
     * Retrieve the cached live pricing catalog (fetching lazily if not yet cached).
     *
     * @return array{synced_at: ?string, source: string, count: int, rates: array<string, array{0: float, 1: float}>}
     */
    public static function getCatalog(bool $allowFetch = true): array
    {
        if (self::$memoryCache !== null) {
            return self::$memoryCache;
        }

        $cached = self::cacheGet(self::CACHE_KEY);
        if (is_array($cached) && !empty($cached['rates'])) {
            self::$memoryCache = $cached;
            return $cached;
        }

        if ($allowFetch) {
            return self::sync();
        }

        return ['synced_at' => null, 'source' => 'empty', 'count' => 0, 'rates' => []];
    }

    /**
     * Force-refresh the pricing catalog from OpenRouter's public keyless models endpoint.
     *
     * @return array{synced_at: ?string, source: string, count: int, rates: array<string, array{0: float, 1: float}>, error?: string}
     */
    public static function sync(): array
    {
        if (!function_exists('curl_init')) {
            return ['synced_at' => null, 'source' => 'fallback', 'count' => 0, 'rates' => [], 'error' => 'cURL unavailable.'];
        }

        $ch = curl_init('https://openrouter.ai/api/v1/models');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET        => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if (!$raw || $code >= 400) {
            return [
                'synced_at' => null,
                'source'    => 'fallback',
                'count'     => 0,
                'rates'     => [],
                'error'     => $err ?: "OpenRouter catalog returned HTTP {$code}.",
            ];
        }

        $decoded = json_decode($raw, true);
        $rates   = is_array($decoded) ? self::parseOpenRouterPayload($decoded) : [];

        if (empty($rates)) {
            return [
                'synced_at' => null,
                'source'    => 'fallback',
                'count'     => 0,
                'rates'     => [],
                'error'     => 'No pricing entries found in live catalog.',
            ];
        }

        $payload = [
            'synced_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'source'    => 'openrouter_live',
            'count'     => count($rates),
            'rates'     => $rates,
        ];

        self::$memoryCache = $payload;
        self::cacheSave(self::CACHE_KEY, $payload, self::CACHE_TTL);

        return $payload;
    }

    /**
     * Parse OpenRouter `/api/v1/models` JSON into `[model_key => [input_per_1m, output_per_1m]]`.
     *
     * @param array<string, mixed> $decoded
     * @return array<string, array{0: float, 1: float}>
     */
    public static function parseOpenRouterPayload(array $decoded): array
    {
        $rates = [];
        foreach (($decoded['data'] ?? []) as $item) {
            if (!is_array($item) || empty($item['id']) || !isset($item['pricing']) || !is_array($item['pricing'])) {
                continue;
            }
            $id     = strtolower(trim((string) $item['id']));
            $prompt = isset($item['pricing']['prompt']) ? (float) $item['pricing']['prompt'] : -1.0;
            $comp   = isset($item['pricing']['completion']) ? (float) $item['pricing']['completion'] : -1.0;

            if ($prompt < 0 || $comp < 0) {
                continue;
            }

            // OpenRouter returns USD per single token -> multiply by 1,000,000
            $pair = [round($prompt * 1_000_000.0, 4), round($comp * 1_000_000.0, 4)];
            $rates[$id] = $pair;

            // Also index by stripped vendor suffix (e.g., "openai/gpt-4.1" -> "gpt-4.1")
            if (str_contains($id, '/')) {
                $short = substr($id, strrpos($id, '/') + 1);
                if ($short !== '' && !isset($rates[$short])) {
                    $rates[$short] = $pair;
                }
            }
        }
        return $rates;
    }

    /**
     * Look up `[input_per_1m, output_per_1m]` for a model ID from the live catalog.
     *
     * @param ?array<string, array{0: float, 1: float}> $overrideCatalog Optional catalog for deterministic testing
     * @return ?array{0: float, 1: float}
     */
    public static function lookup(string $modelId, ?array $overrideCatalog = null): ?array
    {
        $m = strtolower(trim($modelId));
        if ($m === '') {
            return null;
        }

        $rates = $overrideCatalog ?? self::getCatalog(false)['rates'];
        if (empty($rates)) {
            return null;
        }

        if (isset($rates[$m])) {
            return $rates[$m];
        }

        $short = str_contains($m, '/') ? substr($m, strrpos($m, '/') + 1) : $m;
        if (isset($rates[$short])) {
            return $rates[$short];
        }

        // Prefix match (e.g. "claude-sonnet-4-5-20250929" -> "claude-sonnet-4-5")
        foreach ($rates as $key => $pair) {
            if (str_starts_with($short, $key) || str_starts_with($key, $short)) {
                return $pair;
            }
        }

        return null;
    }

    public static function setMemoryCatalog(?array $catalog): void
    {
        self::$memoryCache = $catalog;
    }

    private static function cacheGet(string $key): mixed
    {
        if (function_exists('cache')) {
            try {
                return cache($key);
            } catch (\Throwable) {
                return null;
            }
        }
        return null;
    }

    private static function cacheSave(string $key, mixed $value, int $ttl): void
    {
        if (function_exists('cache')) {
            try {
                cache()->save($key, $value, $ttl);
            } catch (\Throwable) {
                // Ignore if cache directory unavailable
            }
        }
    }
}
