<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * MultiModelOrchestrator — Runs up to 6 worker models in parallel via curl_multi
 * (both blocking JSON mode and real-time SSE streaming mode) and runs Master synthesis.
 */
class MultiModelOrchestrator
{
    /**
     * Execute multiple models concurrently (non-streaming).
     *
     * @param array<int, array<string, mixed>> $models
     * @param list<array<string, mixed>> $history
     * @param list<array{name: string, mime_type: string, data_base64: string}> $attachments
     * @return array<int, array<string, mixed>>
     */
    public static function runParallel(
        array $models,
        array $history,
        string $systemInstructions = '',
        array $attachments = [],
        bool $webSearch = false
    ): array {
        $curlHandles = [];
        $modelIds    = [];
        $multiCurl   = curl_multi_init();
        $results     = [];

        foreach ($models as $slot => $model) {
            $limit       = (int) ($model['history_limit'] ?? 0);
            $slotHistory = ($limit > 0 && count($history) > $limit)
                ? array_slice($history, -$limit)
                : $history;

            $spec = ProviderRequestBuilder::build($model, $slotHistory, $systemInstructions, false, $attachments, $webSearch);
            if ($spec === null) {
                continue;
            }
            $ch = self::createHandle($spec['url'], $spec['payload'], $spec['headers']);
            $curlHandles[$slot] = $ch;
            $modelIds[$slot]    = $spec['model_id'];
            curl_multi_add_handle($multiCurl, $ch);
        }

        $running = null;
        do {
            $status = curl_multi_exec($multiCurl, $running);
            if ($running > 0) {
                // Guard against -1 return from curl_multi_select (prevents 100% CPU busy-spin)
                if (curl_multi_select($multiCurl, 0.05) === -1) {
                    usleep(10_000);
                }
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($curlHandles as $slot => $ch) {
            $raw       = curl_multi_getcontent($ch);
            $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $elapsedMs = (int) round(((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)) * 1000);
            $curlErr   = curl_error($ch);
            curl_multi_remove_handle($multiCurl, $ch);
            curl_close($ch);

            $parsed = ResponseParser::parseNonStreaming(
                (string) $models[$slot]['provider'],
                $raw ?: null,
                $httpCode,
                $elapsedMs,
                $curlErr
            );
            $parsed['latency_ms'] = $elapsedMs;
            $parsed['cost_usd']   = CostEstimator::estimate(
                (string) $models[$slot]['provider'],
                $modelIds[$slot],
                $parsed['prompt_tokens'],
                $parsed['completion_tokens'],
                isset($models[$slot]['input_cost_per_1m']) ? (float) $models[$slot]['input_cost_per_1m'] : null,
                isset($models[$slot]['output_cost_per_1m']) ? (float) $models[$slot]['output_cost_per_1m'] : null
            );
            $results[$slot] = $parsed;
        }

        curl_multi_close($multiCurl);
        return $results;
    }

    /**
     * Stream multiple models concurrently via curl_multi + CURLOPT_WRITEFUNCTION,
     * invoking `$emit($event, $data)` as tokens arrive in real time.
     *
     * @param array<int, array<string, mixed>> $models
     * @param list<array<string, mixed>> $history
     * @param callable(string, array<string, mixed>): void $emit
     * @param list<array{name: string, mime_type: string, data_base64: string}> $attachments
     * @return array<int, array<string, mixed>> Final aggregated results per slot
     */
    public static function streamParallel(
        array $models,
        array $history,
        string $systemInstructions,
        callable $emit,
        array $attachments = [],
        bool $webSearch = false
    ): array {
        $multiCurl = curl_multi_init();
        $handles   = [];
        $states    = [];

        foreach ($models as $slot => $model) {
            $limit       = (int) ($model['history_limit'] ?? 0);
            $slotHistory = ($limit > 0 && count($history) > $limit)
                ? array_slice($history, -$limit)
                : $history;

            $spec = ProviderRequestBuilder::build($model, $slotHistory, $systemInstructions, true, $attachments, $webSearch);
            if ($spec === null) {
                continue;
            }

            $provider = (string) $model['provider'];
            $states[$slot] = [
                'provider'          => $provider,
                'model_id'          => $spec['model_id'],
                'model_name'        => (string) ($model['model_name'] ?? "Model {$slot}"),
                'input_cost_per_1m' => isset($model['input_cost_per_1m']) ? (float) $model['input_cost_per_1m'] : null,
                'output_cost_per_1m'=> isset($model['output_cost_per_1m']) ? (float) $model['output_cost_per_1m'] : null,
                'splitter'          => new StreamTagSplitter(),
                'started_at'        => microtime(true),
                'first_token_at'    => null,
                'buffer'            => '',
                'raw_error_body'    => '',
                'content'           => '',
                'reasoning'         => '',
                'prompt_tokens'     => null,
                'completion_tokens' => null,
                'error'             => null,
                'emitted_done'      => false,
            ];

            $ch = self::createHandle($spec['url'], $spec['payload'], $spec['headers']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use ($slot, &$states, $emit): int {
                $len = strlen($chunk);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($httpCode >= 400) {
                    $states[$slot]['raw_error_body'] .= $chunk;
                    return $len;
                }

                $states[$slot]['buffer'] .= $chunk;
                while (($pos = strpos($states[$slot]['buffer'], "\n")) !== false) {
                    $line = substr($states[$slot]['buffer'], 0, $pos);
                    $states[$slot]['buffer'] = substr($states[$slot]['buffer'], $pos + 1);
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, ':')) {
                        continue;
                    }
                    if (!str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $payload = trim(substr($line, 5));
                    $parsed  = ResponseParser::parseSseData($states[$slot]['provider'], $payload);

                    if ($parsed['error'] !== null) {
                        $states[$slot]['error'] = $parsed['error'];
                    }
                    if ($parsed['prompt_tokens'] !== null) {
                        $states[$slot]['prompt_tokens'] = $parsed['prompt_tokens'];
                    }
                    if ($parsed['completion_tokens'] !== null) {
                        $states[$slot]['completion_tokens'] = $parsed['completion_tokens'];
                    }
                    if ($parsed['reasoning'] !== '') {
                        if ($states[$slot]['first_token_at'] === null) {
                            $states[$slot]['first_token_at'] = microtime(true);
                        }
                        $states[$slot]['reasoning'] .= $parsed['reasoning'];
                        $emit('reasoning_delta', ['slot' => $slot, 'text' => $parsed['reasoning']]);
                    }
                    if ($parsed['text'] !== '') {
                        if ($states[$slot]['first_token_at'] === null) {
                            $states[$slot]['first_token_at'] = microtime(true);
                        }
                        [$textDelta, $tagReasonDelta] = $states[$slot]['splitter']->push($parsed['text']);
                        if ($tagReasonDelta !== '') {
                            $states[$slot]['reasoning'] .= $tagReasonDelta;
                            $emit('reasoning_delta', ['slot' => $slot, 'text' => $tagReasonDelta]);
                        }
                        if ($textDelta !== '') {
                            $states[$slot]['content'] .= $textDelta;
                            $emit('delta', ['slot' => $slot, 'text' => $textDelta]);
                        }
                    }
                }
                return $len;
            });

            $handles[$slot] = $ch;
            curl_multi_add_handle($multiCurl, $ch);
        }

        $running = null;
        do {
            $status = curl_multi_exec($multiCurl, $running);
            // Emit slot_done immediately as each individual worker finishes!
            while ($info = curl_multi_info_read($multiCurl)) {
                $doneCh = $info['handle'];
                foreach ($handles as $slot => $ch) {
                    if ($ch === $doneCh && !$states[$slot]['emitted_done']) {
                        self::finalizeStreamSlot($slot, $ch, $states[$slot], $emit, 'slot_done');
                    }
                }
            }
            if ($running > 0) {
                curl_multi_select($multiCurl, 0.05);
            }
            if (connection_aborted()) {
                break;
            }
        } while ($running > 0 && $status === CURLM_OK);

        $results = [];
        foreach ($handles as $slot => $ch) {
            if (!$states[$slot]['emitted_done']) {
                self::finalizeStreamSlot($slot, $ch, $states[$slot], $emit, 'slot_done');
            }
            curl_multi_remove_handle($multiCurl, $ch);
            curl_close($ch);
            $results[$slot] = $states[$slot]['final'];
        }

        curl_multi_close($multiCurl);
        return $results;
    }

    /**
     * Stream a single model (used for Master evaluation and single-slot regeneration).
     *
     * @param array<string, mixed> $model
     * @param list<array<string, mixed>> $history
     * @param callable(string, array<string, mixed>): void $emit
     * @return array<string, mixed>
     */
    public static function streamSingle(
        int $slot,
        array $model,
        array $history,
        string $systemInstructions,
        callable $emit,
        string $deltaEvent = 'master_delta',
        string $reasoningEvent = 'master_reasoning_delta',
        string $doneEvent = 'master_done'
    ): array {
        $spec = ProviderRequestBuilder::build($model, $history, $systemInstructions, true);
        if ($spec === null) {
            return [
                'content' => '', 'reasoning' => null, 'reasoning_ms' => null,
                'prompt_tokens' => null, 'completion_tokens' => null,
                'latency_ms' => 0, 'cost_usd' => null, 'error' => 'Unknown provider.',
            ];
        }

        $state = [
            'provider'          => (string) $model['provider'],
            'model_id'          => $spec['model_id'],
            'model_name'        => (string) ($model['model_name'] ?? 'Master'),
            'input_cost_per_1m' => isset($model['input_cost_per_1m']) ? (float) $model['input_cost_per_1m'] : null,
            'output_cost_per_1m'=> isset($model['output_cost_per_1m']) ? (float) $model['output_cost_per_1m'] : null,
            'splitter'          => new StreamTagSplitter(),
            'started_at'        => microtime(true),
            'first_token_at'    => null,
            'buffer'            => '',
            'raw_error_body'    => '',
            'content'           => '',
            'reasoning'         => '',
            'prompt_tokens'     => null,
            'completion_tokens' => null,
            'error'             => null,
            'emitted_done'      => false,
        ];

        $ch = self::createHandle($spec['url'], $spec['payload'], $spec['headers']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use ($slot, &$state, $emit, $deltaEvent, $reasoningEvent): int {
            // Abort upstream provider request immediately if the browser disconnected (saves tokens)
            if (connection_aborted()) {
                return 0;
            }
            $len = strlen($chunk);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($httpCode >= 400) {
                $state['raw_error_body'] .= $chunk;
                return $len;
            }
            $state['buffer'] .= $chunk;
            while (($pos = strpos($state['buffer'], "\n")) !== false) {
                $line = trim(substr($state['buffer'], 0, $pos));
                $state['buffer'] = substr($state['buffer'], $pos + 1);
                if ($line === '' || str_starts_with($line, ':') || !str_starts_with($line, 'data:')) {
                    continue;
                }
                $parsed = ResponseParser::parseSseData($state['provider'], trim(substr($line, 5)));
                if ($parsed['error'] !== null) {
                    $state['error'] = $parsed['error'];
                }
                if ($parsed['prompt_tokens'] !== null) {
                    $state['prompt_tokens'] = $parsed['prompt_tokens'];
                }
                if ($parsed['completion_tokens'] !== null) {
                    $state['completion_tokens'] = $parsed['completion_tokens'];
                }
                if ($parsed['reasoning'] !== '') {
                    if ($state['first_token_at'] === null) {
                        $state['first_token_at'] = microtime(true);
                    }
                    $state['reasoning'] .= $parsed['reasoning'];
                    $emit($reasoningEvent, ['slot' => $slot, 'text' => $parsed['reasoning']]);
                }
                if ($parsed['text'] !== '') {
                    if ($state['first_token_at'] === null) {
                        $state['first_token_at'] = microtime(true);
                    }
                    [$textDelta, $tagReasonDelta] = $state['splitter']->push($parsed['text']);
                    if ($tagReasonDelta !== '') {
                        $state['reasoning'] .= $tagReasonDelta;
                        $emit($reasoningEvent, ['slot' => $slot, 'text' => $tagReasonDelta]);
                    }
                    if ($textDelta !== '') {
                        $state['content'] .= $textDelta;
                        $emit($deltaEvent, ['slot' => $slot, 'text' => $textDelta]);
                    }
                }
            }
            return $len;
        });

        curl_exec($ch);
        self::finalizeStreamSlot($slot, $ch, $state, $emit, $doneEvent);
        curl_close($ch);

        return $state['final'];
    }

    /**
     * Build the Master evaluator prompt from worker results.
     *
     * @param list<array<string, mixed>> $modelResults
     */
    public static function buildMasterPrompt(string $userPrompt, array $modelResults): string
    {
        $eval = "You are an expert AI evaluator. A user asked the following question:\n\n";
        $eval .= "\"{$userPrompt}\"\n\n";
        $eval .= "The following AI models provided answers:\n\n";

        foreach ($modelResults as $result) {
            if (!empty($result['content']) && empty($result['error'])) {
                $eval .= "--- {$result['model_name']} ---\n{$result['content']}\n\n";
            }
        }

        $eval .= "Evaluate these responses and:\n";
        $eval .= "1. Identify which response is the **best** and explain why briefly.\n";
        $eval .= "2. Point out any incorrect or misleading information in any response.\n";
        $eval .= "3. If appropriate, provide a synthesized final answer combining the best parts.\n";
        $eval .= "Keep your evaluation concise and focused (2-4 paragraphs).";

        return $eval;
    }

    private static function finalizeStreamSlot(int $slot, \CurlHandle $ch, array &$state, callable $emit, string $doneEvent): void
    {
        $state['emitted_done'] = true;
        $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr   = curl_error($ch);
        $elapsedMs = (int) round((microtime(true) - $state['started_at']) * 1000);
        $ttftMs    = $state['first_token_at'] !== null
            ? (int) round(($state['first_token_at'] - $state['started_at']) * 1000)
            : null;

        $error = $state['error'];
        if ($error === null && ($httpCode >= 400 || $curlErr !== '')) {
            $decoded = json_decode($state['raw_error_body'], true);
            $error   = $decoded['error']['message']
                ?? (isset($decoded['error']) && is_string($decoded['error']) ? $decoded['error'] : null)
                ?? $decoded['message']
                ?? ($curlErr !== '' ? $curlErr : "HTTP {$httpCode} error.");
        }

        if (isset($state['splitter']) && $state['splitter'] instanceof StreamTagSplitter) {
            [$remText, $remReason] = $state['splitter']->flush();
            if ($remReason !== '') {
                $state['reasoning'] .= $remReason;
            }
            if ($remText !== '') {
                $state['content'] .= $remText;
            }
        }

        [$cleanContent, $inlineReasoning] = ResponseParser::extractInlineReasoning($state['content']);
        $reasoning = trim($state['reasoning'] . ($inlineReasoning !== '' ? "\n\n" . $inlineReasoning : ''));
        $content   = $inlineReasoning !== '' ? $cleanContent : $state['content'];

        // Estimate completion tokens if provider omitted usage in stream
        $compTokens = $state['completion_tokens'];
        if ($compTokens === null && $error === null && trim($content) !== '') {
            $compTokens = max(1, (int) ceil((strlen($content) + strlen($reasoning)) / 4));
        }

        $tokPerSec = ($compTokens !== null && $elapsedMs > 0)
            ? round($compTokens / ($elapsedMs / 1000.0), 1)
            : null;

        $costUsd = $error === null
            ? CostEstimator::estimate(
                $state['provider'],
                $state['model_id'],
                $state['prompt_tokens'],
                $compTokens,
                $state['input_cost_per_1m'] ?? null,
                $state['output_cost_per_1m'] ?? null
            )
            : null;

        $final = [
            'content'           => $error === null ? (trim($content) !== '' ? $content : '(No response)') : '',
            'reasoning'         => $reasoning !== '' ? $reasoning : null,
            'reasoning_ms'      => ($reasoning !== '' && $elapsedMs > 0) ? $elapsedMs : null,
            'prompt_tokens'     => $state['prompt_tokens'],
            'completion_tokens' => $compTokens,
            'latency_ms'        => $elapsedMs,
            'ttft_ms'           => $ttftMs,
            'tokens_per_sec'    => $tokPerSec,
            'cost_usd'          => $costUsd,
            'error'             => $error,
        ];
        $state['final'] = $final;

        $emit($doneEvent, [
            'slot'              => $slot,
            'model_name'        => $state['model_name'],
            'provider'          => $state['provider'],
            'content'           => $final['content'],
            'reasoning'         => $final['reasoning'],
            'reasoning_ms'      => $final['reasoning_ms'],
            'prompt_tokens'     => $final['prompt_tokens'],
            'completion_tokens' => $final['completion_tokens'],
            'latency_ms'        => $final['latency_ms'],
            'ttft_ms'           => $final['ttft_ms'],
            'tokens_per_sec'    => $final['tokens_per_sec'],
            'cost_usd'          => $final['cost_usd'],
            'error'             => $final['error'],
        ]);
    }

    /**
     * @param list<string> $headers
     */
    private static function createHandle(string $url, string $payload, array $headers): \CurlHandle
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        return $ch;
    }
}
