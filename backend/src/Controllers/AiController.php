<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Ai\PrioritySuggester;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Security\RateLimiter;
use App\Validation\TaskValidator;

final class AiController
{
    public function __construct(private readonly PrioritySuggester $suggester, private readonly RateLimiter $limiter)
    {
    }

    /** POST /api/ai/suggest-priority  {title, description?, due_date?} -> {priority, reason, source} */
    public function suggestPriority(Request $request): Response
    {
        $input = $request->json();
        // Each call can cost money upstream: 20 per user per 10 minutes.
        $this->limiter->consume('ai:user:' . $request->user['id'], 20, 600, 'Too many suggestions requested. Try again in a few minutes.');
        // Reuse the task rules so the AI endpoint accepts exactly what a task can hold.
        $clean = TaskValidator::validate(array_intersect_key($input, array_flip(['title', 'description', 'due_date'])), TaskValidator::MODE_CREATE);
        if (!isset($clean['title'])) {
            throw HttpException::validation(['title' => 'Title is required.']);
        }

        return Response::json($this->suggester->suggest($clean['title'], $clean['description'], $clean['due_date']));
    }
}
