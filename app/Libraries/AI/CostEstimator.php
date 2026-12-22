<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * CostEstimator — 3-tier USD spend estimator:
 *   1. Per-slot user rate override (input_cost_per_1m / output_cost_per_1m)
 *   2. $0.00 for custom local servers or `:free` OpenRouter models
 *   3. Live 24h-cached PricingCatalogService lookup (with minimal offline fallback)
 */
class CostEstimator
{
    /**
     * Minimal offline safety fallback (USD per 1M tokens) used only when live catalog is uncached/unreachable.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const OFFLINE_FALLBACK = [
        'gpt-4o-mini'      => [0.15, 0.60],
        'gpt-4o'           => [2.50, 10.00],
        'claude-sonnet-4'  => [3.00, 15.00],
        'gemini-2.5-flash' => [0.15, 0.60],
        'gemini-2.5-pro'   => [1.25, 10.00],
        'deepseek-chat'    => [0.27, 1.10],
    ];

    /**
     * Estimate cost in USD for a single completion.
     *
     * @param ?array<string, array{0: float, 1: float}> $liveCatalogOverride Optional map for unit testing
     */
    public static function estimate(
        string $provider,
        string $modelId,
        ?int $promptTokens,
        ?int $completionTokens,
        ?float $customInputPer1M = null,
        ?float $customOutputPer1M = null,
        ?array $liveCatalogOverride = null
    ): ?float {
        if ($promptTokens === null && $completionTokens === null) {
            return null;
        }

        // Tier 1: Explicit per-slot custom rate override
        if ($customInputPer1M !== null || $customOutputPer1M !== null) {
            $inRate  = max(0.0, $customInputPer1M ?? 0.0);
            $outRate = max(0.0, $customOutputPer1M ?? 0.0);
            return round(
                (($promptTokens ?? 0) / 1_000_000.0) * $inRate +
                (($completionTokens ?? 0) / 1_000_000.0) * $outRate,
                6
            );
        }

        $p = strtolower(trim($provider));
        $m = strtolower(trim($modelId));

        // Tier 2: Local models or explicitly free tiers cost $0
        if ($p === 'custom' || str_ends_with($m, ':free')) {
            return 0.0;
        }

        // Tier 3: Live 24h-cached pricing catalog
        $rates = PricingCatalogService::lookup($m, $liveCatalogOverride);

        // Offline fallback if live catalog has not been synced yet
        if ($rates === null) {
            $normalized = str_contains($m, '/') ? substr($m, strrpos($m, '/') + 1) : $m;
            foreach (self::OFFLINE_FALLBACK as $prefix => $pair) {
                if (str_starts_with($normalized, $prefix)) {
                    $rates = $pair;
                    break;
                }
            }
        }

        if ($rates === null) {
            return null; // Unknown model without live catalog -> don't fabricate fake spend
        }

        $inCost  = (($promptTokens ?? 0) / 1_000_000.0) * $rates[0];
        $outCost = (($completionTokens ?? 0) / 1_000_000.0) * $rates[1];

        return round($inCost + $outCost, 6);
    }
}
