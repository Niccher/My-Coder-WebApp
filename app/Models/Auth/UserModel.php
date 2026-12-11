<?php

namespace App\Models\Auth;

use CodeIgniter\Shield\Models\UserModel as ShieldUserModel;

class UserModel extends ShieldUserModel
{
    protected function initialize(): void
    {
        parent::initialize();
        $this->allowedFields = array_merge($this->allowedFields, [
            'avatar',
            'bio',
        ]);
    }
}

