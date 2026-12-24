<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * WebSearchService — Optional web-search grounding via Tavily or Brave Search APIs
 * (in addition to native Gemini Google Search grounding in ProviderRequestBuilder).
 */
class WebSearchService
{
    /**
     * Run a web search using Tavily or Brave and return formatted markdown context.
     *
     * @return array{ok: bool, context: string, results: list<array{title: string, url: string, snippet: string}>, error?: string}
     */
    public static function search(string $provider, string $apiKey, string $query, int $maxResults = 5): array
    {
        $query = trim($query);
        if ($query === '' || $apiKey === '') {
            return ['ok' => false, 'context' => '', 'results' => [], 'error' => 'Search query or API key missing.'];
        }

        return match (strtolower($provider)) {
            'tavily' => self::searchTavily($apiKey, $query, $maxResults),
            'brave'  => self::searchBrave($apiKey, $query, $maxResults),
            default  => ['ok' => false, 'context' => '', 'results' => [], 'error' => 'Unsupported search provider.'],
        };
    }

    private static function searchTavily(string $apiKey, string $query, int $maxResults): array
    {
        $ch = curl_init('https://api.tavily.com/search');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode([
                'api_key'     => $apiKey,
                'query'       => $query,
                'max_results' => $maxResults,
                'search_depth'=> 'basic',
            ]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 12,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($raw ?: '', true);
        if ($code >= 400 || !is_array($data) || empty($data['results'])) {
            return ['ok' => false, 'context' => '', 'results' => [], 'error' => "Tavily search failed (HTTP {$code})."];
        }

        $results = [];
        foreach ($data['results'] as $item) {
            $results[] = [
                'title'   => (string) ($item['title'] ?? ''),
                'url'     => (string) ($item['url'] ?? ''),
                'snippet' => (string) ($item['content'] ?? ''),
            ];
        }

        return ['ok' => true, 'context' => self::formatContext($query, $results), 'results' => $results];
    }

    private static function searchBrave(string $apiKey, string $query, int $maxResults): array
    {
        $url = 'https://api.search.brave.com/res/v1/web/search?q=' . rawurlencode($query) . '&count=' . $maxResults;
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'X-Subscription-Token: ' . $apiKey,
            ],
            CURLOPT_TIMEOUT        => 12,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($raw ?: '', true);
        $items = $data['web']['results'] ?? [];
        if ($code >= 400 || empty($items)) {
            return ['ok' => false, 'context' => '', 'results' => [], 'error' => "Brave search failed (HTTP {$code})."];
        }

        $results = [];
        foreach ($items as $item) {
            $results[] = [
                'title'   => (string) ($item['title'] ?? ''),
                'url'     => (string) ($item['url'] ?? ''),
                'snippet' => (string) ($item['description'] ?? ''),
            ];
        }

        return ['ok' => true, 'context' => self::formatContext($query, $results), 'results' => $results];
    }

    /**
     * @param list<array{title: string, url: string, snippet: string}> $results
     */
    private static function formatContext(string $query, array $results): string
    {
        $lines = ["Web Search Results for \"{$query}\":"];
        foreach ($results as $idx => $r) {
            $n = $idx + 1;
            $lines[] = "[{$n}] {$r['title']} ({$r['url']})\n{$r['snippet']}";
        }
        return implode("\n\n", $lines);
    }
}
