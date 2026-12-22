<?php

namespace App\Models;

use CodeIgniter\Model;

class MessageModel extends Model
{
    protected $table      = 'messages';
    protected $primaryKey = 'id';
    protected $allowedFields = ['conversation_id', 'role', 'model_name', 'content', 'reasoning', 'reasoning_ms'];
    protected $useTimestamps = true;
    protected $updatedField  = ''; // messages are immutable

    /**
     * Get all messages for a conversation, sorted by time
     */
    public function getForConversation(int $conversationId): array
    {
        return $this->where('conversation_id', $conversationId)
                    ->orderBy('created_at', 'ASC')
                    ->orderBy('id', 'ASC')
                    ->findAll();
    }

    /**
     * Save a user message
     */
    public function saveUserMessage(int $conversationId, string $content): int
    {
        return $this->insert([
            'conversation_id' => $conversationId,
            'role'            => 'user',
            'content'         => $content,
        ], true);
    }

    /**
     * Save an AI model response (with optional reasoning trace and duration)
     */
    public function saveAiMessage(
        int $conversationId,
        string $modelName,
        string $content,
        ?string $reasoning = null,
        ?int $reasoningMs = null
    ): int {
        return $this->insert([
            'conversation_id' => $conversationId,
            'role'            => 'ai',
            'model_name'      => $modelName,
            'content'         => $content,
            'reasoning'       => ($reasoning !== null && trim($reasoning) !== '') ? $reasoning : null,
            'reasoning_ms'    => ($reasoningMs !== null && $reasoningMs > 0) ? $reasoningMs : null,
        ], true);
    }
}
