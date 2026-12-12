<?php

namespace App\Models;

use CodeIgniter\Model;

class FolderModel extends Model
{
    protected $table         = 'folders';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['user_id', 'name'];

    /**
     * Get all folders for a specific user, ordered alphabetically by name
     */
    public function getForUser(int $userId): array
    {
        return $this->where('user_id', $userId)->orderBy('name', 'ASC')->findAll();
    }
}
