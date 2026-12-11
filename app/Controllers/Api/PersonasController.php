<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\PersonaModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class PersonasController extends BaseController
{
    use ResponseTrait;

    /**
     * GET /api/v1/personas
     *
     * Returns all custom personas defined by the authenticated user.
     *
     * @return ResponseInterface JSON array of persona records
     */
    public function index(): ResponseInterface
    {
        $userId = auth()->id();
        $model  = new PersonaModel();

        return $this->respond($model->getForUser($userId));
    }

    /**
     * POST /api/v1/personas
     * PUT/PATCH /api/v1/personas/{id}
     *
     * Creates or updates a persona for the authenticated user.
     *
     * @param int|null $id Optional persona ID from URL route
     * @return ResponseInterface JSON confirmation with persona ID or validation error
     */
    public function save(?int $id = null): ResponseInterface
    {
        $userId       = auth()->id();
        $body         = $this->request->getJSON(true) ?? [];
        $id           = $id ?? (int) ($body['id'] ?? 0);
        $name         = trim($body['name'] ?? '');
        $instructions = trim($body['instructions'] ?? '');
        $isDefault    = (bool) ($body['is_default'] ?? false);

        if ($name === '' || $instructions === '') {
            return $this->fail('Name and instructions are required.', 422);
        }

        $model = new PersonaModel();

        if ($isDefault) {
            $model->clearDefaults($userId);
        }

        $data = [
            'user_id'      => $userId,
            'name'         => $name,
            'instructions' => $instructions,
            'is_default'   => $isDefault,
        ];

        if ($id > 0) {
            $existing = $model->where('id', $id)->where('user_id', $userId)->first();
            if (!$existing) {
                return $this->failNotFound('Persona not found.');
            }
            $model->update($id, $data);

            return $this->respond([
                'message' => 'Persona updated successfully.',
                'id'      => $id,
            ]);
        }

        $newId = $model->insert($data, true);

        return $this->respondCreated([
            'message' => 'Persona created successfully.',
            'id'      => $newId,
        ]);
    }

    /**
     * DELETE /api/v1/personas/{id}
     *
     * Deletes a persona strictly belonging to the authenticated user.
     *
     * @param int $id Persona ID
     * @return ResponseInterface JSON confirmation or 404
     */
    public function delete(int $id): ResponseInterface
    {
        $userId  = auth()->id();
        $model   = new PersonaModel();
        $persona = $model->where('id', $id)->where('user_id', $userId)->first();

        if (!$persona) {
            return $this->failNotFound('Persona not found.');
        }

        $model->delete($id);

        return $this->respondDeleted(['message' => 'Persona deleted.']);
    }
}
