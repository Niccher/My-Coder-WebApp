<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\AI\CostEstimator;
use App\Libraries\AI\HistoryBuilder;
use App\Libraries\AI\PricingCatalogService;
use App\Libraries\AI\ProviderRequestBuilder;
use App\Libraries\AI\ResponseParser;
use App\Libraries\AI\StreamTagSplitter;
use App\Libraries\AI\UrlContextFetcher;
use App\Libraries\ProviderRegistry;
use CodeIgniter\Test\CIUnitTestCase;

final class AiServicesTest extends CIUnitTestCase
{
    public function testCostEstimatorComputesPaidAndFreeModels(): void
    {
        $this->assertSame(0.0, CostEstimator::estimate('custom', 'llama3.2', 1000, 500));
        $this->assertSame(0.0, CostEstimator::estimate('openrouter', 'deepseek/deepseek-r1:free', 2000, 1000));

        // GPT-4o: $2.50 / 1M input, $10.00 / 1M output -> 1000 in ($0.0025) + 500 out ($0.005) = $0.0075
        $this->assertSame(0.0075, CostEstimator::estimate('openai', 'gpt-4o', 1000, 500));
        $this->assertNull(CostEstimator::estimate('openai', 'gpt-4o', null, null));
    }

    public function testSseParserHandlesOpenAiAnthropicAndGeminiChunks(): void
    {
        $oai = ResponseParser::parseSseData('openai', json_encode([
            'choices' => [['delta' => ['content' => 'Hello', 'reasoning_content' => 'Plan']]],
            'usage'   => ['prompt_tokens' => 12, 'completion_tokens' => 4],
        ]));
        $this->assertSame('Hello', $oai['text']);
        $this->assertSame('Plan', $oai['reasoning']);
        $this->assertSame(12, $oai['prompt_tokens']);
        $this->assertSame(4, $oai['completion_tokens']);

        $anthThink = ResponseParser::parseSseData('anthropic', json_encode([
            'type'  => 'content_block_delta',
            'delta' => ['type' => 'thinking_delta', 'thinking' => 'Step 1'],
        ]));
        $this->assertSame('Step 1', $anthThink['reasoning']);

        $gem = ResponseParser::parseSseData('gemini', json_encode([
            'candidates'    => [['content' => ['parts' => [['text' => 'Hi']]]]],
            'usageMetadata' => ['promptTokenCount' => 20, 'candidatesTokenCount' => 5],
        ]));
        $this->assertSame('Hi', $gem['text']);
        $this->assertSame(20, $gem['prompt_tokens']);
        $this->assertSame(5, $gem['completion_tokens']);

        $done = ResponseParser::parseSseData('openai', '[DONE]');
        $this->assertTrue($done['done']);
    }

    public function testHistoryBuilderPromotesWinnerContextAcrossAllModels(): void
    {
        $history = [
            ['role' => 'user', 'content' => 'Compare A vs B'],
            ['role' => 'ai', 'model_name' => 'gpt-4.1', 'content' => 'GPT answer', 'is_winner' => 0],
            ['role' => 'ai', 'model_name' => 'claude-sonnet-4-5', 'content' => 'Claude winning answer', 'is_winner' => 1],
            ['role' => 'user', 'content' => 'Elaborate on point 2'],
        ];

        $turns = HistoryBuilder::selectTurnsForModel($history, 'gpt-4.1');
        $this->assertCount(3, $turns);
        $this->assertSame('Claude winning answer', $turns[1]['content']);
    }

    public function testProviderRequestBuilderSupportsMultimodalAndGeminiSearch(): void
    {
        $history = [['role' => 'user', 'content' => 'Describe this screenshot']];
        $attachments = [['name' => 'screen.png', 'mime_type' => 'image/png', 'data_base64' => 'iVBORw0KGgo=']];

        $gemSpec = ProviderRequestBuilder::build(
            ['provider' => 'gemini', 'model_name' => 'gemini-2.5-flash', 'api_key' => 'test'],
            $history,
            '',
            true,
            $attachments,
            true
        );
        $this->assertStringContainsString('streamGenerateContent?alt=sse', $gemSpec['url']);
        $gemPayload = json_decode($gemSpec['payload'], true);
        $this->assertArrayHasKey('tools', $gemPayload);
        $this->assertSame('image/png', $gemPayload['contents'][0]['parts'][1]['inline_data']['mime_type']);

        $anthSpec = ProviderRequestBuilder::build(
            ['provider' => 'anthropic', 'model_name' => 'claude-sonnet-4-5', 'api_key' => 'sk-ant'],
            $history,
            '',
            true,
            [['name' => 'spec.pdf', 'mime_type' => 'application/pdf', 'data_base64' => 'JVBERi0=']],
            false
        );
        $anthPayload = json_decode($anthSpec['payload'], true);
        $this->assertTrue($anthPayload['stream']);
        $this->assertSame('document', $anthPayload['messages'][0]['content'][0]['type']);
    }

    public function testUrlContextFetcherBlocksSsrfAndNormalizesGitHub(): void
    {
        $this->assertFalse(UrlContextFetcher::validateUrl('http://127.0.0.1:3306/')['ok']);
        $this->assertFalse(UrlContextFetcher::validateUrl('http://[::1]:8080/')['ok']);
        $this->assertFalse(UrlContextFetcher::validateUrl('http://localhost:8080/')['ok']);
        $this->assertFalse(UrlContextFetcher::validateUrl('http://169.254.169.254/latest/meta-data/')['ok']);
        $this->assertFalse(UrlContextFetcher::validateUrl('file:///etc/passwd')['ok']);

        $this->assertSame(
            'https://example.com/docs/v2/guide',
            UrlContextFetcher::resolveRedirectUrl('https://example.com/docs/v1/index.html', '/docs/v2/guide')
        );
        $this->assertSame(
            'https://cdn.example.com/file.txt',
            UrlContextFetcher::resolveRedirectUrl('https://example.com/page', '//cdn.example.com/file.txt')
        );
        $this->assertSame(
            'http://169.254.169.254/latest/meta-data/',
            UrlContextFetcher::resolveRedirectUrl('https://evil.example/redir', 'http://169.254.169.254/latest/meta-data/')
        );

        $this->assertSame(
            'https://raw.githubusercontent.com/Niccher/My-Coder-WebApp/dev/README.md',
            UrlContextFetcher::normalizeGitHubUrl('https://github.com/Niccher/My-Coder-WebApp/blob/dev/README.md')
        );
        $this->assertSame(
            'https://github.com/Niccher/My-Coder-WebApp/pull/42.diff',
            UrlContextFetcher::normalizeGitHubUrl('https://github.com/Niccher/My-Coder-WebApp/pull/42')
        );
    }

    public function testProviderRegistrySanitizeBaseUrlBlocksMetadataAndInternalServices(): void
    {
        $default = 'http://localhost:11434/v1';
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://169.254.169.254/latest/meta-data', 'custom'));
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://metadata.google.internal/computeMetadata/v1', 'custom'));
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://dozzle:8080/api', 'custom'));
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://coder-dozzle:8080/api', 'custom'));
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://mysql:3306', 'custom'));
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://coder-mysql:3306', 'custom'));
        $this->assertSame($default, ProviderRegistry::sanitizeBaseUrl('http://coder-webapp:80', 'custom'));
        $this->assertSame('http://localhost:11434/v1', ProviderRegistry::sanitizeBaseUrl('http://localhost:11434/v1/', 'custom'));
        $this->assertSame('https://llm.example.com/v1', ProviderRegistry::sanitizeBaseUrl('https://llm.example.com/v1/', 'custom'));
    }

    public function testPricingCatalogServiceAndCustomOverrides(): void
    {
        $rates = PricingCatalogService::parseOpenRouterPayload([
            'data' => [
                ['id' => 'openai/gpt-5', 'pricing' => ['prompt' => '0.00000125', 'completion' => '0.00001']],
                ['id' => 'x-ai/grok-4', 'pricing' => ['prompt' => '0.000003', 'completion' => '0.000015']],
            ],
        ]);

        $this->assertSame([1.25, 10.0], $rates['openai/gpt-5']);
        $this->assertSame([1.25, 10.0], $rates['gpt-5']);

        // Tier 3: Live catalog lookup
        $this->assertSame(0.00625, CostEstimator::estimate('openai', 'gpt-5', 1000, 500, null, null, $rates));
        // Tier 1: Per-slot custom rate override wins over live catalog
        $this->assertSame(0.003, CostEstimator::estimate('openai', 'gpt-5', 1000, 500, 2.0, 2.0, $rates));
    }

    public function testStreamTagSplitterHandlesChunkedThinkTags(): void
    {
        $splitter = new StreamTagSplitter();
        $chunks = ['Hello <th', 'ink>step 1', ' & step 2</thi', 'nk> world!'];
        $text = '';
        $reasoning = '';
        foreach ($chunks as $c) {
            [$t, $r] = $splitter->push($c);
            $text .= $t;
            $reasoning .= $r;
        }
        [$rt, $rr] = $splitter->flush();
        $text .= $rt;
        $reasoning .= $rr;

        $this->assertSame('Hello  world!', $text);
        $this->assertSame('step 1 & step 2', $reasoning);
    }

    public function testOpenRouterExtractionDoesNotClipAt250(): void
    {
        $items = [];
        for ($i = 0; $i < 310; $i++) {
            $items[] = ['id' => sprintf('vendor-%03d/model', $i)];
        }
        $items[] = ['id' => 'x-ai/grok-4'];
        $ids = ProviderRegistry::extractModelIds('openrouter', ['data' => $items]);
        $this->assertCount(311, $ids);
        $this->assertContains('x-ai/grok-4', $ids);
    }
}
