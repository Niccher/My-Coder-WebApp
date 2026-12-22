<?php

declare(strict_types=1);

namespace App\Libraries\AI;

/**
 * HistoryBuilder — Converts stored conversation messages into provider-specific
 * message arrays with per-model isolation, "Continue with Winner" shared context,
 * and native multimodal attachment formatting on the latest user turn.
 */
class HistoryBuilder
{
    /**
     * Filter conversation history into an ordered list of user/assistant turns
     * for a specific model, promoting any `is_winner = 1` reply as the shared
     * assistant context for that turn across all models.
     *
     * @param list<array<string, mixed>> $history
     * @return list<array{role: string, content: string}>
     */
    public static function selectTurnsForModel(array $history, string $modelName): array
    {
        $turns = [];
        $count = count($history);
        $i = 0;

        while ($i < $count) {
            $msg = $history[$i];
            if (($msg['role'] ?? '') === 'user') {
                $turns[] = [
                    'role'    => 'user',
                    'content' => (string) ($msg['content'] ?? ''),
                ];
                $i++;
                continue;
            }

            // Collect contiguous AI replies belonging to the preceding user turn
            $aiBatch = [];
            while ($i < $count && ($history[$i]['role'] ?? '') === 'ai') {
                $aiBatch[] = $history[$i];
                $i++;
            }

            // Prefer explicitly promoted Winner message if present in this turn
            $chosen = null;
            foreach ($aiBatch as $candidate) {
                if (!empty($candidate['is_winner'])) {
                    $chosen = $candidate;
                    break;
                }
            }

            // Otherwise select this specific model's own reply
            if ($chosen === null) {
                foreach ($aiBatch as $candidate) {
                    if (($candidate['model_name'] ?? '') === $modelName) {
                        $chosen = $candidate;
                        break;
                    }
                }
            }

            if ($chosen !== null) {
                $turns[] = [
                    'role'    => 'assistant',
                    'content' => (string) ($chosen['content'] ?? ''),
                ];
            }
        }

        return $turns;
    }

    /**
     * Build OpenAI-compatible messages array (supports multimodal image_url on last user turn).
     *
     * @param list<array<string, mixed>> $history
     * @param list<array{name: string, mime_type: string, data_base64: string}> $attachments
     * @return list<array<string, mixed>>
     */
    public static function buildOpenAiMessages(
        array $history,
        string $modelName,
        string $systemInstructions,
        array $attachments = []
    ): array {
        $messages = [];
        if ($systemInstructions !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemInstructions];
        }

        $turns = self::selectTurnsForModel($history, $modelName);
        $lastUserIdx = -1;
        foreach ($turns as $idx => $t) {
            if ($t['role'] === 'user') {
                $lastUserIdx = $idx;
            }
        }

        foreach ($turns as $idx => $t) {
            if ($idx === $lastUserIdx && !empty($attachments)) {
                $parts = [['type' => 'text', 'text' => $t['content']]];
                foreach ($attachments as $att) {
                    $mime = $att['mime_type'] ?? '';
                    $b64  = $att['data_base64'] ?? '';
                    if ($b64 === '') {
                        continue;
                    }
                    if (str_starts_with($mime, 'image/')) {
                        $parts[] = [
                            'type'      => 'image_url',
                            'image_url' => ['url' => "data:{$mime};base64,{$b64}"],
                        ];
                    } else {
                        $parts[] = [
                            'type' => 'text',
                            'text' => "[Attached file: {$att['name']} ({$mime}) — binary attachment not supported as inline image on this endpoint]",
                        ];
                    }
                }
                $messages[] = ['role' => 'user', 'content' => $parts];
            } else {
                $messages[] = ['role' => $t['role'], 'content' => $t['content']];
            }
        }

        return $messages;
    }

    /**
     * Build Anthropic Messages API array (supports native image & PDF document blocks).
     *
     * @param list<array<string, mixed>> $history
     * @param list<array{name: string, mime_type: string, data_base64: string}> $attachments
     * @return list<array<string, mixed>>
     */
    public static function buildAnthropicMessages(
        array $history,
        string $modelName,
        array $attachments = []
    ): array {
        $turns    = self::selectTurnsForModel($history, $modelName);
        $messages = [];
        $lastRole = null;

        foreach ($turns as $t) {
            if ($t['role'] === $lastRole && !empty($messages)) {
                $last = count($messages) - 1;
                $messages[$last]['content'] .= "\n\n" . $t['content'];
            } else {
                $messages[] = ['role' => $t['role'], 'content' => $t['content']];
                $lastRole   = $t['role'];
            }
        }

        while (!empty($messages) && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        if (!empty($attachments) && !empty($messages)) {
            for ($idx = count($messages) - 1; $idx >= 0; $idx--) {
                if ($messages[$idx]['role'] === 'user') {
                    $blocks = [];
                    foreach ($attachments as $att) {
                        $mime = $att['mime_type'] ?? '';
                        $b64  = $att['data_base64'] ?? '';
                        if ($b64 === '') {
                            continue;
                        }
                        if (str_starts_with($mime, 'image/')) {
                            $blocks[] = [
                                'type'   => 'image',
                                'source' => [
                                    'type'       => 'base64',
                                    'media_type' => $mime,
                                    'data'       => $b64,
                                ],
                            ];
                        } elseif ($mime === 'application/pdf') {
                            $blocks[] = [
                                'type'   => 'document',
                                'source' => [
                                    'type'       => 'base64',
                                    'media_type' => 'application/pdf',
                                    'data'       => $b64,
                                ],
                            ];
                        }
                    }
                    $blocks[] = ['type' => 'text', 'text' => (string) $messages[$idx]['content']];
                    $messages[$idx]['content'] = $blocks;
                    break;
                }
            }
        }

        return $messages;
    }

    /**
     * Build Gemini `contents` array (supports native inline_data for images & PDFs).
     *
     * @param list<array<string, mixed>> $history
     * @param list<array{name: string, mime_type: string, data_base64: string}> $attachments
     * @return list<array<string, mixed>>
     */
    public static function buildGeminiContents(
        array $history,
        string $modelName,
        array $attachments = []
    ): array {
        $turns    = self::selectTurnsForModel($history, $modelName);
        $contents = [];
        $lastRole = null;

        foreach ($turns as $t) {
            $gRole = $t['role'] === 'user' ? 'user' : 'model';
            if ($gRole === 'user' && $lastRole === 'user' && !empty($contents)) {
                $last = count($contents) - 1;
                $contents[$last]['parts'][0]['text'] .= "\n\n" . $t['content'];
            } else {
                $contents[] = ['role' => $gRole, 'parts' => [['text' => $t['content']]]];
                $lastRole   = $gRole;
            }
        }

        if (!empty($attachments) && !empty($contents)) {
            for ($idx = count($contents) - 1; $idx >= 0; $idx--) {
                if ($contents[$idx]['role'] === 'user') {
                    foreach ($attachments as $att) {
                        $mime = $att['mime_type'] ?? '';
                        $b64  = $att['data_base64'] ?? '';
                        if ($b64 !== '' && (str_starts_with($mime, 'image/') || $mime === 'application/pdf')) {
                            $contents[$idx]['parts'][] = [
                                'inline_data' => [
                                    'mime_type' => $mime,
                                    'data'      => $b64,
                                ],
                            ];
                        }
                    }
                    break;
                }
            }
        }

        return $contents;
    }
}
