<?php

namespace App\Models;

use CodeIgniter\Model;

class MessageModel extends Model
{
    protected $table      = 'messages';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'conversation_id',
        'role',
        'model_name',
        'slot',
        'provider',
        'content',
        'reasoning',
        'reasoning_ms',
        'prompt_tokens',
        'completion_tokens',
        'latency_ms',
        'cost_usd',
        'is_winner',
    ];
    protected $useTimestamps = true;
    protected $updatedField  = ''; // messages are immutable

    public function getForConversation(int $conversationId): array
    {
        return $this->where('conversation_id', $conversationId)
                    ->orderBy('created_at', 'ASC')
                    ->orderBy('id', 'ASC')
                    ->findAll();
    }

    public function saveUserMessage(int $conversationId, string $content): int
    {
        return (int) $this->insert([
            'conversation_id' => $conversationId,
            'role'            => 'user',
            'content'         => $content,
        ], true);
    }

    /**
     * Save an AI model response with optional reasoning and telemetry metadata.
     *
     * @param array<string, mixed> $meta
     */
    public function saveAiMessage(
        int $conversationId,
        string $modelName,
        string $content,
        ?string $reasoning = null,
        ?int $reasoningMs = null,
        array $meta = []
    ): int {
        return (int) $this->insert([
            'conversation_id'   => $conversationId,
            'role'              => 'ai',
            'model_name'        => $modelName,
            'slot'              => isset($meta['slot']) ? (int) $meta['slot'] : null,
            'provider'          => !empty($meta['provider']) ? (string) $meta['provider'] : null,
            'content'           => $content,
            'reasoning'         => ($reasoning !== null && trim($reasoning) !== '') ? $reasoning : null,
            'reasoning_ms'      => ($reasoningMs !== null && $reasoningMs > 0) ? $reasoningMs : null,
            'prompt_tokens'     => isset($meta['prompt_tokens']) ? (int) $meta['prompt_tokens'] : null,
            'completion_tokens' => isset($meta['completion_tokens']) ? (int) $meta['completion_tokens'] : null,
            'latency_ms'        => isset($meta['latency_ms']) ? (int) $meta['latency_ms'] : null,
            'cost_usd'          => isset($meta['cost_usd']) ? (float) $meta['cost_usd'] : null,
            'is_winner'         => !empty($meta['is_winner']) ? 1 : 0,
        ], true);
    }

    /**
     * Promote a specific AI message as the Winner for its turn (clearing sibling winners in the same turn).
     */
    public function markWinner(int $conversationId, int $messageId): bool
    {
        $messages = $this->getForConversation($conversationId);
        $targetIdx = -1;
        foreach ($messages as $idx => $m) {
            if ((int) $m['id'] === $messageId && $m['role'] === 'ai') {
                $targetIdx = $idx;
                break;
            }
        }
        if ($targetIdx === -1) {
            return false;
        }

        // Find contiguous AI message IDs belonging to the same turn
        $turnIds = [$messageId];
        for ($i = $targetIdx - 1; $i >= 0 && $messages[$i]['role'] === 'ai'; $i--) {
            $turnIds[] = (int) $messages[$i]['id'];
        }
        for ($i = $targetIdx + 1; $i < count($messages) && $messages[$i]['role'] === 'ai'; $i++) {
            $turnIds[] = (int) $messages[$i]['id'];
        }

        $this->whereIn('id', $turnIds)->set(['is_winner' => 0])->update();
        $this->update($messageId, ['is_winner' => 1]);
        return true;
    }

    /**
     * Aggregate real token usage, latency, and estimated USD cost for a user.
     *
     * @return array{totals: array<string, mixed>, by_model: list<array<string, mixed>>}
     */
    public function getUserUsageSummary(int $userId, int $days = 30): array
    {
        $db    = \Config\Database::connect();
        $since = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        $totals = $db->table('messages')
            ->select('COUNT(messages.id) as replies, COALESCE(SUM(prompt_tokens), 0) as prompt_tokens, COALESCE(SUM(completion_tokens), 0) as completion_tokens, COALESCE(SUM(cost_usd), 0) as total_cost_usd, COALESCE(AVG(latency_ms), 0) as avg_latency_ms')
            ->join('conversations', 'conversations.id = messages.conversation_id')
            ->where('conversations.user_id', $userId)
            ->where('messages.role', 'ai')
            ->where('messages.created_at >=', $since)
            ->get()
            ->getRowArray() ?? [];

        $byModel = $db->table('messages')
            ->select('messages.model_name, messages.provider, COUNT(messages.id) as replies, COALESCE(SUM(prompt_tokens), 0) as prompt_tokens, COALESCE(SUM(completion_tokens), 0) as completion_tokens, COALESCE(SUM(cost_usd), 0) as cost_usd, COALESCE(AVG(latency_ms), 0) as avg_latency_ms')
            ->join('conversations', 'conversations.id = messages.conversation_id')
            ->where('conversations.user_id', $userId)
            ->where('messages.role', 'ai')
            ->where('messages.created_at >=', $since)
            ->groupBy('messages.model_name, messages.provider')
            ->orderBy('cost_usd', 'DESC')
            ->get()
            ->getResultArray();

        return [
            'days'     => $days,
            'totals'   => $totals,
            'by_model' => $byModel,
        ];
    }
}
