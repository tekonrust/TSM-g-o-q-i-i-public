<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Validation\TaskValidator;
use PHPUnit\Framework\TestCase;

final class TaskValidatorTest extends TestCase
{
    public function testCreateAppliesDefaultsAndTrims(): void
    {
        $clean = TaskValidator::validate(['title' => '  Write report  ', 'description' => '   ']);

        $this->assertSame('Write report', $clean['title']);
        $this->assertNull($clean['description']);
        $this->assertSame('todo', $clean['status']);
        $this->assertSame('medium', $clean['priority']);
        $this->assertNull($clean['due_date']);
    }

    public function testCreateCollectsAllFieldErrors(): void
    {
        try {
            TaskValidator::validate(['title' => '', 'status' => 'started', 'priority' => 'urgent', 'due_date' => '2026-02-30']);
            $this->fail('Expected validation error');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(['title', 'status', 'priority', 'due_date'], array_keys($e->fields));
        }
    }

    public function testTitleLongerThan200CharactersIsRejected(): void
    {
        $this->expectException(HttpException::class);
        TaskValidator::validate(['title' => str_repeat('x', 201)]);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $clean = TaskValidator::validate(['title' => 'A', 'id' => 99, 'created_at' => 'now']);

        $this->assertArrayNotHasKey('id', $clean);
        $this->assertArrayNotHasKey('created_at', $clean);
    }

    public function testPatchOnlyReturnsSentFields(): void
    {
        $clean = TaskValidator::validate(['status' => 'done'], TaskValidator::MODE_PATCH);

        $this->assertSame(['status' => 'done'], $clean);
    }

    public function testEmptyPatchIsABadRequest(): void
    {
        try {
            TaskValidator::validate([], TaskValidator::MODE_PATCH);
            $this->fail('Expected error');
        } catch (HttpException $e) {
            $this->assertSame(400, $e->status);
        }
    }

    public function testReplaceRequiresStatusAndPriority(): void
    {
        try {
            TaskValidator::validate(['title' => 'A'], TaskValidator::MODE_REPLACE);
            $this->fail('Expected error');
        } catch (HttpException $e) {
            $this->assertArrayHasKey('status', $e->fields);
            $this->assertArrayHasKey('priority', $e->fields);
        }
    }

    public function testDueDateCanBeCleared(): void
    {
        $this->assertSame(['due_date' => null], TaskValidator::validate(['due_date' => ''], TaskValidator::MODE_PATCH));
    }

    public function testListQueryDefaultsAndBounds(): void
    {
        $this->assertSame(['status' => null, 'page' => 1, 'per_page' => 10, 'user_id' => null], TaskValidator::listQuery([]));
        $this->assertSame('done', TaskValidator::listQuery(['status' => 'done'])['status']);

        $this->expectException(HttpException::class);
        TaskValidator::listQuery(['per_page' => '500']);
    }
}
