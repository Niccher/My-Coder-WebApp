<?php

namespace App\Models;

use CodeIgniter\Model;

class PromptTemplateModel extends Model
{
    protected $table         = 'prompt_templates';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['user_id', 'slug', 'title', 'content'];

    public function getForUser(int $userId): array
    {
        return $this->where('user_id', $userId)
                    ->orderBy('slug', 'ASC')
                    ->findAll();
    }
}
