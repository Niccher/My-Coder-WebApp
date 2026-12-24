<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * UrlContextFetcher — SSRF-safe fetcher for web pages and GitHub files/PRs
 * so users can attach external documentation or code context to a prompt.
 */
class UrlContextFetcher
{
    private const MAX_BYTES  = 1_500_000; // 1.5 MB raw fetch cap
    private const MAX_CHARS  = 32_000;    // Clean text cap for prompt context
    private const MAX_REDIRS = 3;         // Manual redirect hop limit

    /**
     * Validate URL scheme and block private/loopback/link-local IP addresses (SSRF guard).
     *
     * @return array{ok: bool, url?: string, host?: string, port?: int, ips?: list<string>, error?: string}
     */
    public static function validateUrl(string $rawUrl): array
    {
        $url = trim($rawUrl);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Invalid URL format.'];
        }

        $parsed = parse_url($url);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host   = strtolower(trim((string) ($parsed['host'] ?? ''), '[]'));
        $port   = isset($parsed['port']) ? (int) $parsed['port'] : ($scheme === 'https' ? 443 : 80);

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return ['ok' => false, 'error' => 'Only http:// and https:// URLs are allowed.'];
        }

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return ['ok' => false, 'error' => 'Private or local hostnames are blocked.'];
        }

        // Resolve IP(s) and block private/reserved ranges
        $ips = self::resolveHostIps($host);
        if (empty($ips)) {
            return ['ok' => false, 'error' => 'Unable to resolve hostname.'];
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return ['ok' => false, 'error' => 'Target IP address is in a blocked private or reserved range.'];
            }
        }

        return [
            'ok'   => true,
            'url'  => $url,
            'host' => $host,
            'port' => $port,
            'ips'  => $ips,
        ];
    }

    public static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * Rewrite GitHub blob/PR URLs into raw content or diff URLs for clean context extraction.
     */
    public static function normalizeGitHubUrl(string $url): string
    {
        // https://github.com/owner/repo/blob/branch/path -> raw.githubusercontent.com
        if (preg_match('#^https?://github\.com/([^/]+)/([^/]+)/blob/([^/]+)/(.+)$#i', $url, $m)) {
            return "https://raw.githubusercontent.com/{$m[1]}/{$m[2]}/{$m[3]}/{$m[4]}";
        }
        // https://github.com/owner/repo/pull/123 -> .diff
        if (preg_match('#^https?://github\.com/([^/]+)/([^/]+)/pull/(\d+)/?$#i', $url, $m)) {
            return "https://github.com/{$m[1]}/{$m[2]}/pull/{$m[3]}.diff";
        }
        return $url;
    }

    /**
     * Fetch and extract clean text from a public URL or GitHub link.
     *
     * @return array{ok: bool, title?: string, url?: string, content?: string, truncated?: bool, error?: string}
     */
    public static function fetch(string $rawUrl): array
    {
        $currentUrl  = self::normalizeGitHubUrl($rawUrl);
        $body        = '';
        $httpCode    = 0;
        $contentType = '';

        // Security invariant: disable cURL auto-redirects and validate every hop + pin the
        // resolved public IP via CURLOPT_RESOLVE to prevent redirect-based SSRF and DNS rebinding.
        for ($hop = 0; $hop <= self::MAX_REDIRS; $hop++) {
            $check = self::validateUrl($currentUrl);
            if (!$check['ok']) {
                return $hop === 0
                    ? $check
                    : ['ok' => false, 'error' => 'Redirect target blocked by SSRF policy.'];
            }

            $body           = '';
            $redirectTarget = null;
            $ch             = curl_init($check['url']);
            $opts           = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_USERAGENT      => 'MyCoderWebApp/1.0 (+https://github.com/Niccher/My-Coder-WebApp)',
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$redirectTarget): int {
                    if (stripos($headerLine, 'Location:') === 0) {
                        $redirectTarget = trim(substr($headerLine, 9));
                    }
                    return strlen($headerLine);
                },
                CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                        $remaining = self::MAX_BYTES - strlen($body);
                        if ($remaining > 0) {
                            $body .= substr($chunk, 0, $remaining);
                        }
                        return 0; // stop transfer
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ];

            // Pin DNS resolution to the exact public IP validated above (blocks DNS rebinding)
            if (!filter_var($check['host'], FILTER_VALIDATE_IP) && !empty($check['ips'][0])) {
                $opts[CURLOPT_RESOLVE] = ["{$check['host']}:{$check['port']}:{$check['ips'][0]}"];
            }

            curl_setopt_array($ch, $opts);
            curl_exec($ch);
            $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
            curl_close($ch);

            if (in_array($httpCode, [301, 302, 303, 307, 308], true) && $redirectTarget !== null && $redirectTarget !== '') {
                if ($hop === self::MAX_REDIRS) {
                    return ['ok' => false, 'error' => 'Too many redirects.'];
                }
                $currentUrl = self::resolveRedirectUrl($check['url'], $redirectTarget);
                continue;
            }

            break;
        }

        if ($httpCode >= 400 || $body === '') {
            return ['ok' => false, 'error' => "Failed to fetch URL (HTTP {$httpCode})."];
        }

        $title = parse_url($rawUrl, PHP_URL_HOST) . (parse_url($rawUrl, PHP_URL_PATH) ?: '');
        $text  = $body;

        if (str_contains($contentType, 'text/html') || str_contains($contentType, 'application/xhtml')) {
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $tm)) {
                $title = html_entity_decode(trim(strip_tags($tm[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $cleaned = preg_replace('/<(script|style|noscript|svg|nav|footer)[^>]*>[\s\S]*?<\/\1>/i', ' ', $body) ?? $body;
            $cleaned = strip_tags($cleaned);
            $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text    = trim((string) preg_replace('/[ \t]+/', ' ', (string) preg_replace('/\n{3,}/', "\n\n", $cleaned)));
        }

        $truncated = mb_strlen($text) > self::MAX_CHARS;
        if ($truncated) {
            $text = mb_substr($text, 0, self::MAX_CHARS) . "\n\n[Truncated at 32,000 characters]";
        }

        return [
            'ok'        => true,
            'title'     => mb_substr($title, 0, 120),
            'url'       => $rawUrl,
            'content'   => $text,
            'truncated' => $truncated,
        ];
    }

    /**
     * Resolve a relative or scheme-relative redirect Location header against the current URL.
     */
    public static function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        $location = trim($location);
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $base   = parse_url($baseUrl);
        $scheme = $base['scheme'] ?? 'https';
        $host   = $base['host'] ?? '';
        $port   = isset($base['port']) ? ':' . $base['port'] : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }
        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }
        $basePath = (string) ($base['path'] ?? '/');
        $dir      = rtrim(substr($basePath, 0, (int) strrpos($basePath, '/') + 1), '/');
        return "{$scheme}://{$host}{$port}{$dir}/{$location}";
    }

    /**
     * @return list<string>
     */
    private static function resolveHostIps(string $host): array
    {
        $cleanHost = trim($host, '[]');
        if (filter_var($cleanHost, FILTER_VALIDATE_IP)) {
            return [$cleanHost];
        }
        $ips = [];
        $v4  = @gethostbynamel($cleanHost);
        if (is_array($v4)) {
            $ips = array_merge($ips, $v4);
        }
        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($cleanHost, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $rec) {
                    if (!empty($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }
        return array_values(array_unique($ips));
    }
}
