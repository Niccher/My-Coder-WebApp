<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AI\UrlContextFetcher;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ContextController extends BaseController
{
    use ResponseTrait;

    /**
     * POST /api/v1/context/fetch
     * SSRF-safe fetcher for public web pages, GitHub files, and GitHub PR diffs.
     */
    public function fetchUrl(): ResponseInterface
    {
        $body = $this->request->getJSON(true) ?? [];
        $url  = trim((string) ($body['url'] ?? ''));

        if ($url === '') {
            return $this->fail('URL is required.', 422);
        }

        $result = UrlContextFetcher::fetch($url);
        if (!$result['ok']) {
            return $this->fail($result['error'] ?? 'Could not fetch URL.', 422);
        }

        return $this->respond($result);
    }
}
