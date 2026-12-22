<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSlotTuningAndEndpointToUserSettings extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('user_settings', [
            'base_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'default'    => null,
                'comment'    => 'Custom OpenAI-compatible or local base URL (e.g. Ollama, LM Studio, vLLM)',
                'after'      => 'provider',
            ],
            'temperature' => [
                'type'       => 'DECIMAL',
                'constraint' => '3,2',
                'null'       => true,
                'default'    => null,
                'comment'    => 'Sampling temperature (0.00-2.00). NULL = provider default.',
                'after'      => 'history_limit',
            ],
            'max_tokens' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'comment'    => 'Maximum output tokens. NULL = provider default.',
                'after'      => 'temperature',
            ],
            'reasoning_effort' => [
                'type'       => 'VARCHAR',
                'constraint' => 16,
                'null'       => true,
                'default'    => null,
                'comment'    => 'Reasoning effort level: low|medium|high. NULL = provider default.',
                'after'      => 'max_tokens',
            ],
            'is_enabled' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'comment'    => '1 = active slot, 0 = muted from composer',
                'after'      => 'reasoning_effort',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('user_settings', [
            'base_url',
            'temperature',
            'max_tokens',
            'reasoning_effort',
            'is_enabled',
        ]);
    }
}
