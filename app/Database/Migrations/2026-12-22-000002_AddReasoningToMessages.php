<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddReasoningToMessages extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('messages', [
            'reasoning' => [
                'type'    => 'LONGTEXT',
                'null'    => true,
                'default' => null,
                'comment' => 'Captured native reasoning/thinking trace from AI models',
                'after'   => 'content',
            ],
            'reasoning_ms' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'comment'    => 'Thinking/response duration in milliseconds',
                'after'      => 'reasoning',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('messages', ['reasoning', 'reasoning_ms']);
    }
}
