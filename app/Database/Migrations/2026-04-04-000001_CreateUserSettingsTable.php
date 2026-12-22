<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateUserSettingsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'user_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'model_slot' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'comment'    => '1-6 = worker models, 7 = Master evaluator, 8 = encrypted Web Search config',
            ],
            'model_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
            'provider' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'comment'    => 'openai|anthropic|gemini|deepseek|grok|kimi|minimax|groq|openrouter|custom|tavily|brave',
            ],
            'base_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'default'    => null,
                'comment'    => 'Custom OpenAI-compatible or local base URL (Ollama, LM Studio, vLLM)',
            ],
            'api_key' => [
                'type'    => 'TEXT',
                'null'    => true,
                'comment' => 'AES-256-CTR encrypted API key',
            ],
            'history_limit' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'null'     => true,
                'default'  => null,
                'comment'  => 'Max messages to include as context. NULL = unlimited.',
            ],
            'temperature' => [
                'type'       => 'DECIMAL',
                'constraint' => '3,2',
                'null'       => true,
                'default'    => null,
                'comment'    => 'Sampling temperature (0.00-2.00). NULL = provider default.',
            ],
            'max_tokens' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'comment'    => 'Maximum output tokens. NULL = provider default.',
            ],
            'reasoning_effort' => [
                'type'       => 'VARCHAR',
                'constraint' => 16,
                'null'       => true,
                'default'    => null,
                'comment'    => 'low|medium|high. NULL = provider default.',
            ],
            'is_enabled' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'comment'    => '1 = active slot, 0 = muted from composer',
            ],
            'input_cost_per_1m' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,4',
                'null'       => true,
                'default'    => null,
                'comment'    => 'Optional custom USD input rate per 1M tokens',
            ],
            'output_cost_per_1m' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,4',
                'null'       => true,
                'default'    => null,
                'comment'    => 'Optional custom USD output rate per 1M tokens',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'model_slot']);
        $this->forge->createTable('user_settings', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('user_settings', true);
    }
}
