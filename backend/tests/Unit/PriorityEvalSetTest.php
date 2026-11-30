<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Ai\PrioritySuggester;
use PHPUnit\Framework\TestCase;

/** Keeps the labelled evaluation set well-formed and balanced as it grows. */
final class PriorityEvalSetTest extends TestCase
{
    public function testEvalSetIsWellFormedAndCoversEveryLabel(): void
    {
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/priority-eval.json'), true, 16, JSON_THROW_ON_ERROR)['cases'];

        $ids = array_column($cases, 'id');
        $this->assertSame(count($ids), count(array_unique($ids)), 'Case ids must be unique');

        foreach ($cases as $case) {
            $this->assertNotSame('', trim($case['title']), $case['id']);
            $this->assertContains($case['expected'], PrioritySuggester::PRIORITIES, $case['id']);
            foreach ($case['accept'] ?? [] as $alt) {
                $this->assertContains($alt, PrioritySuggester::PRIORITIES, $case['id']);
                $this->assertNotSame($case['expected'], $alt, $case['id']);
            }
            $this->assertTrue($case['due_in_days'] === null || is_int($case['due_in_days']), $case['id']);
        }

        $counts = array_count_values(array_column($cases, 'expected'));
        foreach (PrioritySuggester::PRIORITIES as $label) {
            $this->assertGreaterThanOrEqual(5, $counts[$label] ?? 0, "Need at least 5 '{$label}' cases");
        }
    }
}
