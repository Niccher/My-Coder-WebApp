<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * ResponseParser — Normalizes both non-streaming JSON responses and incremental
 * SSE streaming chunks across OpenAI-compatible, Anthropic, and Gemini APIs.
 * Captures content, native/inline reasoning traces, and real token usage.
 */
class ResponseParser
{
    /**
     * Parse a complete non-streaming provider response.
     *
     * @return array{
     *   content: string,
     *   reasoning: ?string,
     *   reasoning_ms: ?int,
     *   prompt_tokens: ?int,
     *   completion_tokens: ?int,
     *   error: ?string
     * }
     */
    public static function parseNonStreaming(
        string $provider,
        ?string $raw,
        int $httpCode,
        int $elapsedMs = 0,
        string $curlErr = ''
    ): array {
        if (!$raw || $httpCode >= 400) {
            $decoded = json_decode($raw ?? '', true);
            $errMsg  = $decoded['error']['message']
                ?? (isset($decoded['error']) && is_string($decoded['error']) ? $decoded['error'] : null)
                ?? $decoded['message']
                ?? ($curlErr !== '' ? $curlErr : "HTTP {$httpCode} error.");

            return [
                'content'           => '',
                'reasoning'         => null,
                'reasoning_ms'      => null,
                'prompt_tokens'     => null,
                'completion_tokens' => null,
                'error'             => (string) $errMsg,
            ];
        }

        $data             = json_decode($raw, true);
        $content          = '';
        $reasoning        = '';
        $promptTokens     = null;
        $completionTokens = null;

        try {
            if ($provider === 'gemini') {
                $parts = $data['candidates'][0]['content']['parts'] ?? [];
                foreach ($parts as $part) {
                    if (!is_array($part) || !isset($part['text'])) {
                        continue;
                    }
                    if (!empty($part['thought'])) {
                        $reasoning .= ($reasoning !== '' ? "\n" : '') . $part['text'];
                    } else {
                        $content .= $part['text'];
                    }
                }
                if (isset($data['usageMetadata']) && is_array($data['usageMetadata'])) {
                    $promptTokens     = isset($data['usageMetadata']['promptTokenCount']) ? (int) $data['usageMetadata']['promptTokenCount'] : null;
                    $completionTokens = isset($data['usageMetadata']['candidatesTokenCount']) ? (int) $data['usageMetadata']['candidatesTokenCount'] : null;
                }
            } elseif ($provider === 'anthropic') {
                $blocks = $data['content'] ?? [];
                foreach ($blocks as $block) {
                    if (!is_array($block)) {
                        continue;
                    }
                    if (($block['type'] ?? '') === 'thinking' && !empty($block['thinking'])) {
                        $reasoning .= ($reasoning !== '' ? "\n" : '') . $block['thinking'];
                    } elseif (($block['type'] ?? '') === 'text' && isset($block['text'])) {
                        $content .= $block['text'];
                    }
                }
                if (isset($data['usage']) && is_array($data['usage'])) {
                    $promptTokens     = isset($data['usage']['input_tokens']) ? (int) $data['usage']['input_tokens'] : null;
                    $completionTokens = isset($data['usage']['output_tokens']) ? (int) $data['usage']['output_tokens'] : null;
                }
            } else {
                $msg = $data['choices'][0]['message'] ?? [];
                if (is_array($msg)) {
                    $content = (string) ($msg['content'] ?? '');
                    if (!empty($msg['reasoning_content']) && is_string($msg['reasoning_content'])) {
                        $reasoning = $msg['reasoning_content'];
                    } elseif (!empty($msg['reasoning']) && is_string($msg['reasoning'])) {
                        $reasoning = $msg['reasoning'];
                    }
                }
                if (isset($data['usage']) && is_array($data['usage'])) {
                    $promptTokens     = isset($data['usage']['prompt_tokens']) ? (int) $data['usage']['prompt_tokens'] : null;
                    $completionTokens = isset($data['usage']['completion_tokens']) ? (int) $data['usage']['completion_tokens'] : null;
                }
            }
        } catch (\Throwable) {
            $content = '';
        }

        [$cleanContent, $inlineReasoning] = self::extractInlineReasoning($content);
        if ($inlineReasoning !== '') {
            $reasoning = trim($reasoning . ($reasoning !== '' ? "\n\n" : '') . $inlineReasoning);
            $content   = $cleanContent;
        }

        $reasoning = trim($reasoning);

        return [
            'content'           => trim($content) !== '' ? $content : '(No response)',
            'reasoning'         => $reasoning !== '' ? $reasoning : null,
            'reasoning_ms'      => ($reasoning !== '' && $elapsedMs > 0) ? $elapsedMs : null,
            'prompt_tokens'     => $promptTokens,
            'completion_tokens' => $completionTokens,
            'error'             => null,
        ];
    }

    /**
     * Parse a single `data: ...` SSE payload line from a streaming provider response.
     *
     * @return array{
     *   text: string,
     *   reasoning: string,
     *   prompt_tokens: ?int,
     *   completion_tokens: ?int,
     *   done: bool,
     *   error: ?string
     * }
     */
    public static function parseSseData(string $provider, string $jsonPayload): array
    {
        $empty = [
            'text'              => '',
            'reasoning'         => '',
            'prompt_tokens'     => null,
            'completion_tokens' => null,
            'done'              => false,
            'error'             => null,
        ];

        $trimmed = trim($jsonPayload);
        if ($trimmed === '' || $trimmed === '[DONE]') {
            $empty['done'] = ($trimmed === '[DONE]');
            return $empty;
        }

        $data = json_decode($trimmed, true);
        if (!is_array($data)) {
            return $empty;
        }

        if (isset($data['error'])) {
            $errMsg = is_array($data['error'])
                ? ($data['error']['message'] ?? json_encode($data['error']))
                : (string) $data['error'];
            $empty['error'] = $errMsg;
            return $empty;
        }

        if ($provider === 'gemini') {
            $parts = $data['candidates'][0]['content']['parts'] ?? [];
            foreach ($parts as $part) {
                if (!is_array($part) || !isset($part['text'])) {
                    continue;
                }
                if (!empty($part['thought'])) {
                    $empty['reasoning'] .= (string) $part['text'];
                } else {
                    $empty['text'] .= (string) $part['text'];
                }
            }
            if (isset($data['usageMetadata']) && is_array($data['usageMetadata'])) {
                $empty['prompt_tokens']     = isset($data['usageMetadata']['promptTokenCount']) ? (int) $data['usageMetadata']['promptTokenCount'] : null;
                $empty['completion_tokens'] = isset($data['usageMetadata']['candidatesTokenCount']) ? (int) $data['usageMetadata']['candidatesTokenCount'] : null;
            }
            return $empty;
        }

        if ($provider === 'anthropic') {
            $type = (string) ($data['type'] ?? '');
            if ($type === 'message_start' && isset($data['message']['usage']['input_tokens'])) {
                $empty['prompt_tokens'] = (int) $data['message']['usage']['input_tokens'];
            } elseif ($type === 'content_block_delta' && isset($data['delta'])) {
                $deltaType = (string) ($data['delta']['type'] ?? '');
                if ($deltaType === 'text_delta' && isset($data['delta']['text'])) {
                    $empty['text'] = (string) $data['delta']['text'];
                } elseif ($deltaType === 'thinking_delta' && isset($data['delta']['thinking'])) {
                    $empty['reasoning'] = (string) $data['delta']['thinking'];
                }
            } elseif ($type === 'message_delta' && isset($data['usage']['output_tokens'])) {
                $empty['completion_tokens'] = (int) $data['usage']['output_tokens'];
            } elseif ($type === 'message_stop') {
                $empty['done'] = true;
            }
            return $empty;
        }

        // OpenAI-compatible SSE chunk
        $delta = $data['choices'][0]['delta'] ?? [];
        if (is_array($delta)) {
            if (isset($delta['content']) && is_string($delta['content'])) {
                $empty['text'] = $delta['content'];
            }
            if (isset($delta['reasoning_content']) && is_string($delta['reasoning_content'])) {
                $empty['reasoning'] = $delta['reasoning_content'];
            } elseif (isset($delta['reasoning']) && is_string($delta['reasoning'])) {
                $empty['reasoning'] = $delta['reasoning'];
            }
        }
        if (isset($data['usage']) && is_array($data['usage'])) {
            $empty['prompt_tokens']     = isset($data['usage']['prompt_tokens']) ? (int) $data['usage']['prompt_tokens'] : null;
            $empty['completion_tokens'] = isset($data['usage']['completion_tokens']) ? (int) $data['usage']['completion_tokens'] : null;
        }

        return $empty;
    }

    /**
     * Extract inline `<think>...</think>`, `<thought>...</thought>`, or `[THOUGHT]...[/THOUGHT]` blocks.
     *
     * @return array{0: string, 1: string} [cleanedContent, extractedReasoning]
     */
    public static function extractInlineReasoning(string $text): array
    {
        if ($text === '') {
            return ['', ''];
        }

        $captured = [];
        $patterns = [
            '/<think>([\s\S]*?)<\/think>/i',
            '/<thought>([\s\S]*?)<\/thought>/i',
            '/\[THOUGHT\]([\s\S]*?)\[\/THOUGHT\]/i',
        ];

        $cleaned = $text;
        foreach ($patterns as $pattern) {
            $cleaned = preg_replace_callback($pattern, static function (array $m) use (&$captured): string {
                $inner = trim($m[1] ?? '');
                if ($inner !== '') {
                    $captured[] = $inner;
                }
                return '';
            }, $cleaned) ?? $cleaned;
        }

        return [trim($cleaned), trim(implode("\n\n", $captured))];
    }
}
