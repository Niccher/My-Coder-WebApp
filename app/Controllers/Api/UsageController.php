<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AI\PricingCatalogService;
use App\Models\MessageModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class UsageController extends BaseController
{
    use ResponseTrait;

    /**
     * GET /api/v1/usage?days=30
     */
    public function index(): ResponseInterface
    {
        $days = max(1, min(365, (int) ($this->request->getGet('days') ?? 30)));
        $summary = (new MessageModel())->getUserUsageSummary(auth()->id(), $days);
        $catalog = PricingCatalogService::getCatalog(false);

        $summary['pricing_catalog'] = [
            'synced_at' => $catalog['synced_at'] ?? null,
            'source'    => $catalog['source'] ?? 'empty',
            'count'     => $catalog['count'] ?? 0,
        ];

        return $this->respond($summary);
    }

    /**
     * POST /api/v1/pricing/sync
     * Force-refreshes the 24h live model pricing catalog from OpenRouter's public keyless API.
     */
    public function syncPricing(): ResponseInterface
    {
        $catalog = PricingCatalogService::sync();
        if (!empty($catalog['error'])) {
            return $this->fail($catalog['error'], 502);
        }

        return $this->respond([
            'message'   => "Synced live pricing for {$catalog['count']} models.",
            'synced_at' => $catalog['synced_at'],
            'source'    => $catalog['source'],
            'count'     => $catalog['count'],
        ]);
    }
}
