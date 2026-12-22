<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * StreamTagSplitter — Stateful streaming parser that intercepts inline
 * `<think>...</think>`, `<thought>...</thought>`, and `[THOUGHT]...[/THOUGHT]`
 * tags across arbitrary chunk boundaries and routes them to reasoning vs text.
 */
class StreamTagSplitter
{
    private const OPEN_TAGS = [
        '<think>'   => '</think>',
        '<thought>' => '</thought>',
        '[thought]' => '[/thought]',
    ];

    private bool $inReasoning = false;
    private string $closingTag = '';
    private string $pending = '';

    /**
     * Feed a streamed chunk and receive `[textDelta, reasoningDelta]`.
     *
     * @return array{0: string, 1: string}
     */
    public function push(string $chunk): array
    {
        if ($chunk === '') {
            return ['', ''];
        }

        $buf       = $this->pending . $chunk;
        $this->pending = '';
        $textOut   = '';
        $reasonOut = '';

        while ($buf !== '') {
            $lower = strtolower($buf);

            if (!$this->inReasoning) {
                $bestPos = null;
                $bestOpen = '';
                foreach (self::OPEN_TAGS as $open => $close) {
                    $pos = strpos($lower, $open);
                    if ($pos !== false && ($bestPos === null || $pos < $bestPos)) {
                        $bestPos  = $pos;
                        $bestOpen = $open;
                    }
                }

                if ($bestPos !== null) {
                    $textOut .= substr($buf, 0, $bestPos);
                    $buf = substr($buf, $bestPos + strlen($bestOpen));
                    $this->inReasoning = true;
                    $this->closingTag  = self::OPEN_TAGS[$bestOpen];
                    continue;
                }

                // Hold back a potential partial opening tag at the tail (e.g. "<thi")
                $hold = $this->partialSuffixLength($lower, array_keys(self::OPEN_TAGS));
                if ($hold > 0) {
                    $textOut .= substr($buf, 0, strlen($buf) - $hold);
                    $this->pending = substr($buf, -$hold);
                } else {
                    $textOut .= $buf;
                }
                break;
            }

            // Currently inside a reasoning tag -> look for matching closing tag
            $closePos = strpos($lower, $this->closingTag);
            if ($closePos !== false) {
                $reasonOut .= substr($buf, 0, $closePos);
                $buf = substr($buf, $closePos + strlen($this->closingTag));
                $this->inReasoning = false;
                $this->closingTag  = '';
                continue;
            }

            $hold = $this->partialSuffixLength($lower, [$this->closingTag]);
            if ($hold > 0) {
                $reasonOut .= substr($buf, 0, strlen($buf) - $hold);
                $this->pending = substr($buf, -$hold);
            } else {
                $reasonOut .= $buf;
            }
            break;
        }

        return [$textOut, $reasonOut];
    }

    /**
     * Flush any remaining buffered tail when the stream finishes.
     *
     * @return array{0: string, 1: string}
     */
    public function flush(): array
    {
        $rem = $this->pending;
        $this->pending = '';
        if ($rem === '') {
            return ['', ''];
        }
        return $this->inReasoning ? ['', $rem] : [$rem, ''];
    }

    /**
     * @param list<string> $tags
     */
    private function partialSuffixLength(string $lowerBuf, array $tags): int
    {
        $bufLen = strlen($lowerBuf);
        $maxHold = 0;
        foreach ($tags as $tag) {
            $tagLen = strlen($tag);
            $limit  = min($bufLen, $tagLen - 1);
            for ($len = $limit; $len >= 1; $len--) {
                if (substr($lowerBuf, -$len) === substr($tag, 0, $len)) {
                    if ($len > $maxHold) {
                        $maxHold = $len;
                    }
                    break;
                }
            }
        }
        return $maxHold;
    }
}
