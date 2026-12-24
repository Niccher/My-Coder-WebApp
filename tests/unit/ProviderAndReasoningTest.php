<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Api\ChatController;
use App\Libraries\ProviderRegistry;
use CodeIgniter\Test\CIUnitTestCase;

final class ProviderAndReasoningTest extends CIUnitTestCase
{
    public function testProvidersIncludeAnthropicAndCustomLocal(): void
    {
        $providers = ProviderRegistry::providers();

        $this->assertArrayHasKey('anthropic', $providers);
        $this->assertArrayHasKey('custom', $providers);
        $this->assertArrayHasKey('openai', $providers);
        $this->assertArrayHasKey('gemini', $providers);
        $this->assertFalse($providers['custom']['requires_key']);
        $this->assertTrue($providers['custom']['supports_base_url']);
    }

    public function testModelResolutionSupportsLegacyAliasesAndRawCustomIds(): void
    {
        $this->assertSame('deepseek-reasoner', ProviderRegistry::resolveModelId('deepseek', 'DeepSeek R1'));
        $this->assertSame('gemini-2.5-pro', ProviderRegistry::resolveModelId('gemini', 'Gemini 1.5 Pro'));
        $this->assertSame('claude-sonnet-4-5', ProviderRegistry::resolveModelId('anthropic', 'claude-sonnet-4-5'));
        $this->assertSame('my-custom-finetune:latest', ProviderRegistry::resolveModelId('custom', 'my-custom-finetune:latest'));
    }

    public function testSlotConfigurationAllowsLocalCustomWithoutApiKey(): void
    {
        $this->assertTrue(ProviderRegistry::isSlotConfigured([
            'provider'   => 'custom',
            'model_name' => 'qwen2.5-coder:7b',
            'api_key'    => '',
        ]));

        $this->assertFalse(ProviderRegistry::isSlotConfigured([
            'provider'   => 'anthropic',
            'model_name' => 'claude-sonnet-4-5',
            'api_key'    => '',
        ]));

        $this->assertTrue(ProviderRegistry::isSlotConfigured([
            'provider'   => 'anthropic',
            'model_name' => 'claude-sonnet-4-5',
            'api_key'    => 'sk-ant-test',
        ]));
    }

    public function testExtractModelIdsHandlesGeminiAndOpenAiPayloads(): void
    {
        $geminiIds = ProviderRegistry::extractModelIds('gemini', [
            'models' => [
                ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/embedding-001', 'supportedGenerationMethods' => ['embedContent']],
            ],
        ]);
        $this->assertSame(['gemini-2.5-flash'], $geminiIds);

        $openaiIds = ProviderRegistry::extractModelIds('openai', [
            'data' => [
                ['id' => 'gpt-4.1'],
                ['id' => 'text-embedding-3-large'],
                ['id' => 'o3'],
            ],
        ]);
        $this->assertSame(['gpt-4.1', 'o3'], $openaiIds);
    }

    public function testParseApiResponseCapturesNativeAndInlineReasoning(): void
    {
        $controller = new ChatController();

        // DeepSeek / OpenAI-compatible reasoning_content
        $dsRaw = json_encode([
            'choices' => [[
                'message' => [
                    'content'           => 'Final answer is 42.',
                    'reasoning_content' => 'Let me compute 6 * 7 = 42.',
                ],
            ]],
        ]);
        $dsRes = $controller->parseApiResponse('deepseek', $dsRaw, 200, 3800);
        $this->assertSame('Final answer is 42.', $dsRes['content']);
        $this->assertSame('Let me compute 6 * 7 = 42.', $dsRes['reasoning']);
        $this->assertSame(3800, $dsRes['reasoning_ms']);
        $this->assertNull($dsRes['error']);

        // Gemini native thought parts
        $gemRaw = json_encode([
            'candidates' => [[
                'content' => [
                    'parts' => [
                        ['text' => 'Internal step 1', 'thought' => true],
                        ['text' => 'Visible Gemini reply.'],
                    ],
                ],
            ]],
        ]);
        $gemRes = $controller->parseApiResponse('gemini', $gemRaw, 200, 2100);
        $this->assertSame('Visible Gemini reply.', $gemRes['content']);
        $this->assertSame('Internal step 1', $gemRes['reasoning']);
        $this->assertSame(2100, $gemRes['reasoning_ms']);

        // Anthropic thinking + text blocks
        $anthRaw = json_encode([
            'content' => [
                ['type' => 'thinking', 'thinking' => 'Analyzing edge cases...'],
                ['type' => 'text', 'text' => 'Clean Claude response.'],
            ],
        ]);
        $anthRes = $controller->parseApiResponse('anthropic', $anthRaw, 200, 4200);
        $this->assertSame('Clean Claude response.', $anthRes['content']);
        $this->assertSame('Analyzing edge cases...', $anthRes['reasoning']);
        $this->assertSame(4200, $anthRes['reasoning_ms']);

        // Inline <think> tags fallback (e.g., Ollama / vLLM local models)
        $localRaw = json_encode([
            'choices' => [[
                'message' => [
                    'content' => "<think>Checking syntax</think>\nHere is your code.",
                ],
            ]],
        ]);
        $localRes = $controller->parseApiResponse('custom', $localRaw, 200, 1500);
        $this->assertSame('Here is your code.', $localRes['content']);
        $this->assertSame('Checking syntax', $localRes['reasoning']);
    }

    public function testBaseUrlSanitization(): void
    {
        $this->assertSame(
            'http://localhost:11434/v1',
            ProviderRegistry::sanitizeBaseUrl('http://localhost:11434/v1/', 'custom')
        );
        $this->assertSame(
            'http://localhost:11434/v1',
            ProviderRegistry::sanitizeBaseUrl('file:///etc/passwd', 'custom')
        );
    }
}
