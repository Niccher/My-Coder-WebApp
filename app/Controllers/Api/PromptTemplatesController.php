<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\PromptTemplateModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class PromptTemplatesController extends BaseController
{
    use ResponseTrait;

    public function index(): ResponseInterface
    {
        $model = new PromptTemplateModel();
        return $this->respond($model->getForUser(auth()->id()));
    }

    public function save(?int $id = null): ResponseInterface
    {
        $userId = auth()->id();
        $body   = $this->request->getJSON(true) ?? [];
        $id     = $id ?? (int) ($body['id'] ?? 0);

        $rawSlug = strtolower(trim((string) ($body['slug'] ?? '')));
        $slug    = preg_replace('/[^a-z0-9\-_]/', '', ltrim($rawSlug, '/')) ?? '';
        $title   = trim((string) ($body['title'] ?? ''));
        $content = trim((string) ($body['content'] ?? ''));

        if ($slug === '' || $title === '' || $content === '') {
            return $this->fail('Slug, title, and template content are required.', 422);
        }

        $model = new PromptTemplateModel();
        $data  = [
            'user_id' => $userId,
            'slug'    => $slug,
            'title'   => $title,
            'content' => $content,
        ];

        if ($id > 0) {
            $existing = $model->where('id', $id)->where('user_id', $userId)->first();
            if (!$existing) {
                return $this->failNotFound('Prompt template not found.');
            }
            $conflict = $model->where('user_id', $userId)->where('slug', $slug)->where('id !=', $id)->first();
            if ($conflict) {
                return $this->fail('A prompt template with this slug already exists.', 422);
            }
            $model->update($id, $data);
            return $this->respond(['id' => $id, 'message' => 'Prompt template updated.']);
        }

        $dup = $model->where('user_id', $userId)->where('slug', $slug)->first();
        if ($dup) {
            $model->update($dup['id'], $data);
            return $this->respond(['id' => (int) $dup['id'], 'message' => 'Prompt template updated.']);
        }

        $newId = $model->insert($data, true);
        return $this->respondCreated(['id' => (int) $newId, 'message' => 'Prompt template created.']);
    }

    public function delete(int $id): ResponseInterface
    {
        $userId = auth()->id();
        $model  = new PromptTemplateModel();
        $row    = $model->where('id', $id)->where('user_id', $userId)->first();

        if (!$row) {
            return $this->failNotFound('Prompt template not found.');
        }

        $model->delete($id);
        return $this->respondDeleted(['message' => 'Prompt template deleted.']);
    }
}
