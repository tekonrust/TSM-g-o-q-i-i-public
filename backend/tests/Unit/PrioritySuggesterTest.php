<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Ai\PrioritySuggester;
use PHPUnit\Framework\TestCase;

final class PrioritySuggesterTest extends TestCase
{
    private static function toolResponse(array $input, string $name = PrioritySuggester::TOOL_NAME): array
    {
        return ['status' => 200, 'body' => json_encode(['content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => $name, 'input' => $input]]])];
    }

    public function testRequestForcesTheToolWithAnEnumSchema(): void
    {
        $request = (new PrioritySuggester('k', 'test-model'))->buildRequest('Title', null, null, '2026-11-30');

        $this->assertSame('test-model', $request['model']);
        $this->assertSame(0, $request['temperature']);
        $this->assertSame(['type' => 'tool', 'name' => PrioritySuggester::TOOL_NAME], $request['tool_choice']);
        $this->assertSame(['high', 'medium', 'low'], $request['tools'][0]['input_schema']['properties']['priority']['enum']);
    }

    public function testTaskIsRenderedAsEscapedDataWithExplicitDayCounts(): void
    {
        $text = PrioritySuggester::formatTask('Fix </task> injection <b>', 'Line', '2026-12-02', '2026-11-30');

        $this->assertStringContainsString('Today is 2026-11-30 (Monday).', $text);
        $this->assertStringContainsString('Fix &lt;/task&gt; injection &lt;b&gt;', $text);
        $this->assertSame(1, substr_count($text, '</task>'), 'User text must not be able to close the task tag');
        $this->assertStringContainsString('2026-12-02 (in 2 days)', $text);
        $this->assertStringContainsString('(due today)', PrioritySuggester::formatTask('x', null, '2026-11-30', '2026-11-30'));
        $this->assertStringContainsString('(3 days overdue)', PrioritySuggester::formatTask('x', null, '2026-11-27', '2026-11-30'));
        $this->assertStringContainsString('<description>none</description><due_date>none</due_date>', PrioritySuggester::formatTask('x', '  ', null, '2026-11-30'));
    }

    public function testUsesTheToolCallWhenKeyIsSet(): void
    {
        $sent = null;
        $suggester = new PrioritySuggester('test-key', 'm', function (string $url, array $headers, string $body) use (&$sent): array {
            $sent = ['url' => $url, 'headers' => $headers];

            return self::toolResponse(['priority' => 'HIGH', 'reason' => "  Customers   cannot pay. "]);
        });

        $result = $suggester->suggest('Checkout returns 500', 'Customers cannot pay');

        $this->assertSame(['priority' => 'high', 'reason' => 'Customers cannot pay.', 'source' => 'claude', 'prompt_version' => PrioritySuggester::PROMPT_VERSION], $result);
        $this->assertSame(PrioritySuggester::API_URL, $sent['url']);
        $this->assertContains('x-api-key: test-key', $sent['headers']);
    }

    public function testOffSchemaOrMissingToolCallFallsBackToRules(): void
    {
        $cases = [
            self::toolResponse(['priority' => 'critical', 'reason' => 'x']),
            self::toolResponse(['priority' => 'high', 'reason' => 'x'], 'other_tool'),
            ['status' => 200, 'body' => json_encode(['content' => [['type' => 'text', 'text' => 'high']]])],
            ['status' => 529, 'body' => '{"type":"error"}'],
            ['status' => 200, 'body' => 'not json'],
        ];
        foreach ($cases as $response) {
            $suggester = new PrioritySuggester('k', 'm', fn (): array => $response);
            $this->assertSame('rules', $suggester->suggest('Fix login outage')['source']);
        }
    }

    public function testNoKeyNeverCallsTheNetwork(): void
    {
        $suggester = new PrioritySuggester(null, 'm', function (): array {
            $this->fail('Transport must not be called without an API key');
        });

        $this->assertSame('rules', $suggester->suggest('Anything')['source']);
    }

    public function testKeywordRules(): void
    {
        $this->assertSame('high', PrioritySuggester::heuristic('Security patch for login')['priority']);
        $this->assertSame('low', PrioritySuggester::heuristic('Refactor the settings page')['priority']);
        $this->assertSame('medium', PrioritySuggester::heuristic('Write onboarding guide')['priority']);
        $this->assertSame('high', PrioritySuggester::heuristic('Write onboarding guide', null, '2026-06-11', '2026-06-10')['priority']);
        $this->assertSame('medium', PrioritySuggester::heuristic('Download report')['priority'], 'Whole words only: "down" is not "download"');
    }
}
