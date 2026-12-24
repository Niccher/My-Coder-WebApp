<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\FolderModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class FoldersController extends BaseController
{
    use ResponseTrait;

    /**
     * GET /api/v1/folders
     * Returns all folders belonging to the authenticated user.
     */
    public function index(): ResponseInterface
    {
        $userId      = auth()->id();
        $folderModel = new FolderModel();

        return $this->respond($folderModel->getForUser($userId));
    }

    /**
     * POST /api/v1/folders
     * PUT/PATCH /api/v1/folders/{id}
     * Creates or updates a folder.
     */
    public function save(?int $id = null): ResponseInterface
    {
        $userId      = auth()->id();
        $body        = $this->request->getJSON(true) ?? [];
        $name        = trim($body['name'] ?? '');
        $id          = $id ?? (int) ($body['id'] ?? 0);
        $folderModel = new FolderModel();

        if (empty($name)) {
            return $this->fail('Folder name is required.', 422);
        }

        if ($id > 0) {
            $folder = $folderModel->where('id', $id)->where('user_id', $userId)->first();
            if (!$folder) {
                return $this->failNotFound('Folder not found.');
            }

            $folderModel->update($id, ['name' => $name]);

            return $this->respond([
                'id'      => $id,
                'name'    => $name,
                'message' => 'Folder updated successfully.',
            ]);
        }

        $newId = $folderModel->insert([
            'user_id' => $userId,
            'name'    => $name,
        ], true);

        return $this->respondCreated([
            'id'   => $newId,
            'name' => $name,
        ]);
    }

    /**
     * DELETE /api/v1/folders/{id}
     * Deletes a folder and unlinks all conversations previously in it.
     */
    public function delete(int $id): ResponseInterface
    {
        $userId      = auth()->id();
        $folderModel = new FolderModel();

        // Check ownership
        $folder = $folderModel->where('id', $id)->where('user_id', $userId)->first();
        if (!$folder) {
            return $this->failNotFound('Folder not found.');
        }

        // Unlink conversations and delete folder atomically
        $db = Database::connect();
        $db->transStart();
        $db->table('conversations')
            ->where('folder_id', $id)
            ->where('user_id', $userId)
            ->update(['folder_id' => null]);

        // Delete folder strictly for this user
        $folderModel->delete($id);
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Failed to delete folder.');
        }

        return $this->respondDeleted(['id' => $id]);
    }
}
