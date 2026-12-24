<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ConversationModel;
use App\Models\FolderModel;
use App\Models\MessageModel;
use App\Models\PersonaModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class ConversationsController extends BaseController
{
    use ResponseTrait;

    /**
     * GET /api/v1/conversations
     * Returns all conversations for the current user (for sidebar listing)
     */
    public function index(): ResponseInterface
    {
        $userId = auth()->id();
        $model  = new ConversationModel();
        return $this->respond($model->getForUser($userId));
    }

    /**
     * GET /api/v1/conversations/paginated
     * Returns a paginated list of conversations with model summaries for the authenticated user.
     *
     * @return ResponseInterface
     */
    public function listPaginated(): ResponseInterface
    {
        $userId = auth()->id();
        $page   = (int) $this->request->getGet('page') ?: 1;
        $search = (string) $this->request->getGet('search');
        $limit  = 10;
        $offset = ($page - 1) * $limit;

        $db = \Config\Database::connect();
        $builder = $db->table('conversations');
        $builder->select('conversations.*, GROUP_CONCAT(DISTINCT messages.model_name) as models')
                ->join('messages', 'messages.conversation_id = conversations.id AND messages.role = "ai"', 'left')
                ->where('conversations.user_id', $userId);
        
        if (!empty($search)) {
            $builder->like('conversations.title', $search);
        }

        $builder->groupBy('conversations.id');
        $total = $builder->countAllResults(false);

        $builder->orderBy('conversations.updated_at', 'DESC');
        $builder->limit($limit, $offset);
        $results = $builder->get()->getResultArray();

        return $this->respond([
            'data'  => $results,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'pages' => ceil($total / $limit),
        ]);
    }

    /**
     * GET /api/v1/conversations/{id}
     * Returns a conversation with all messages
     */
    public function show($id): ResponseInterface
    {
        $userId    = auth()->id();
        $convModel = new ConversationModel();
        
        if (is_numeric($id)) {
            $conv = $convModel->select('conversations.*, personas.name as persona_name')
                             ->join('personas', 'personas.id = conversations.persona_id', 'left')
                             ->where('conversations.id', $id)
                             ->where('conversations.user_id', $userId)
                             ->first();
        } else {
            $conv = $convModel->select('conversations.*, personas.name as persona_name')
                             ->join('personas', 'personas.id = conversations.persona_id', 'left')
                             ->where('conversations.uuid', $id)
                             ->where('conversations.user_id', $userId)
                             ->first();
        }

        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $msgModel = new MessageModel();
        $conv['messages'] = $msgModel->getForConversation((int)$conv['id']);

        return $this->respond($conv);
    }

    /**
     * DELETE /api/v1/conversations/{id}
     */
    public function delete(int $id): ResponseInterface
    {
        $userId    = auth()->id();
        $convModel = new ConversationModel();
        $conv      = $convModel->findForUser($id, $userId);

        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $msgModel = new MessageModel();
        $msgModel->where('conversation_id', $id)->delete();
        $convModel->delete($id);
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Failed to delete conversation.');
        }

        return $this->respondDeleted(['message' => 'Conversation deleted.']);
    }

    /**
     * POST /api/v1/conversations/{id}/branch
     * Body: { "message_id": int }
     * Creates a new conversation forked from the given message point.
     */
    public function branch(int $id): ResponseInterface
    {
        $userId    = auth()->id();
        $convModel = new ConversationModel();
        $conv      = $convModel->findForUser($id, $userId);

        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $body      = $this->request->getJSON(true);
        $messageId = (int) ($body['message_id'] ?? 0);

        if ($messageId <= 0) {
            return $this->fail('message_id is required.', 422);
        }

        $msgModel = new MessageModel();

        // Find the target message to get its created_at timestamp
        $targetMsg = $msgModel->find($messageId);
        if (!$targetMsg || (int) $targetMsg['conversation_id'] !== $id) {
            return $this->failNotFound('Message not found in this conversation.');
        }

        // Fetch all messages up to and including the target message
        $messagesToCopy = $msgModel
            ->where('conversation_id', $id)
            ->where('id <=', (int) $targetMsg['id'])
            ->orderBy('created_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        // Create the new branched conversation and copy messages atomically
        $branchTitle = mb_substr($conv['title'], 0, 50) . ' (Branch)';
        $db          = \Config\Database::connect();
        $db->transStart();

        $newConvId = $convModel->insert(['user_id' => $userId, 'title' => $branchTitle], true);

        // Bulk-insert copied messages (preserving reasoning, telemetry, and winner flag)
        foreach ($messagesToCopy as $msg) {
            $msgModel->insert([
                'conversation_id'   => $newConvId,
                'role'              => $msg['role'],
                'model_name'        => $msg['model_name'] ?? null,
                'slot'              => $msg['slot'] ?? null,
                'provider'          => $msg['provider'] ?? null,
                'content'           => $msg['content'],
                'reasoning'         => $msg['reasoning'] ?? null,
                'reasoning_ms'      => $msg['reasoning_ms'] ?? null,
                'prompt_tokens'     => $msg['prompt_tokens'] ?? null,
                'completion_tokens' => $msg['completion_tokens'] ?? null,
                'latency_ms'        => $msg['latency_ms'] ?? null,
                'cost_usd'          => $msg['cost_usd'] ?? null,
                'is_winner'         => $msg['is_winner'] ?? 0,
            ]);
        }

        $db->transComplete();
        if ($db->transStatus() === false) {
            return $this->failServerError('Failed to branch conversation.');
        }

        // Retrieve the new conversation's UUID
        $newConv = $convModel->find($newConvId);

        return $this->respond([
            'conversation_id' => $newConvId,
            'uuid'            => $newConv['uuid'] ?? null,
            'title'           => $branchTitle,
            'message_count'   => count($messagesToCopy),
        ], 201);
    }

    /**
     * POST /api/v1/conversations/{id}/truncate
     * Body: { "from_message_id": int }
     * Deletes all messages from the given message_id onward (used by Edit & Re-send).
     */
    public function truncate(int $id): ResponseInterface
    {
        $userId    = auth()->id();
        $convModel = new ConversationModel();
        $conv      = $convModel->findForUser($id, $userId);

        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $body          = $this->request->getJSON(true) ?? [];
        $fromMessageId = (int) ($body['from_message_id'] ?? 0);
        if ($fromMessageId <= 0) {
            return $this->fail('from_message_id is required.', 422);
        }

        $msgModel = new MessageModel();
        $target   = $msgModel->find($fromMessageId);
        if (!$target || (int) $target['conversation_id'] !== $id) {
            return $this->failNotFound('Message not found in this conversation.');
        }

        $msgModel->where('conversation_id', $id)
                 ->where('id >=', $fromMessageId)
                 ->delete();

        return $this->respond(['message' => 'Conversation truncated.', 'from_message_id' => $fromMessageId]);
    }

    /**
     * PATCH/PUT /api/v1/conversations/{id}
     */
    public function update(int $id): ResponseInterface
    {
        $userId    = auth()->id();
        $convModel = new ConversationModel();
        $conv      = $convModel->findForUser($id, $userId);

        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $body = $this->request->getJSON(true) ?? [];
        $data = [];

        if (isset($body['title'])) {
            $title = trim($body['title']);
            if ($title !== '') {
                $data['title'] = $title;
            }
        }
        if (array_key_exists('folder_id', $body)) {
            $folderId = !empty($body['folder_id']) ? (int) $body['folder_id'] : null;
            if ($folderId !== null) {
                $folderModel = new FolderModel();
                $exists = $folderModel->where('id', $folderId)->where('user_id', $userId)->countAllResults();
                if ($exists === 0) {
                    return $this->fail('Invalid or unauthorized folder.', 403);
                }
            }
            $data['folder_id'] = $folderId;
        }

        if (array_key_exists('persona_id', $body)) {
            $personaId = !empty($body['persona_id']) ? (int) $body['persona_id'] : null;
            if ($personaId !== null) {
                $personaModel = new PersonaModel();
                $exists = $personaModel->where('id', $personaId)->where('user_id', $userId)->countAllResults();
                if ($exists === 0) {
                    return $this->fail('Invalid or unauthorized persona.', 403);
                }
            }
            $data['persona_id'] = $personaId;
        }

        if (!empty($data)) {
            $data['updated_at'] = date('Y-m-d H:i:s');
            $convModel->update($id, $data);
        }

        return $this->respond([
            'message' => 'Conversation updated successfully.',
            'conversation' => $convModel->find($id),
        ]);
    }

    /**
     * PATCH /api/v1/conversations/{id}/folder
     */
    public function updateFolder(int $id): ResponseInterface
    {
        $userId    = auth()->id();
        $convModel = new ConversationModel();
        $conv      = $convModel->findForUser($id, $userId);

        if (!$conv) {
            return $this->failNotFound('Conversation not found.');
        }

        $body     = $this->request->getJSON(true);
        $folderId = !empty($body['folder_id']) ? (int) $body['folder_id'] : null;

        if ($folderId !== null) {
            $folderModel = new FolderModel();
            $exists = $folderModel->where('id', $folderId)->where('user_id', $userId)->countAllResults();
            if ($exists === 0) {
                return $this->fail('Invalid or unauthorized folder.', 403);
            }
        }

        $db = \Config\Database::connect();
        $db->table('conversations')
           ->where('id', $id)
           ->where('user_id', $userId)
           ->update(['folder_id' => $folderId]);

        return $this->respond(['message' => 'Folder updated successfully']);
    }
}
