<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Ai\PrioritySuggester;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Validation\TaskValidator;

final class AiController
{
    public function __construct(private readonly PrioritySuggester $suggester)
    {
    }

    /** POST /api/ai/suggest-priority  {title, description?, due_date?} -> {priority, reason, source} */
    public function suggestPriority(Request $request): Response
    {
        $input = $request->json();
        // Reuse the task rules so the AI endpoint accepts exactly what a task can hold.
        $clean = TaskValidator::validate(array_intersect_key($input, array_flip(['title', 'description', 'due_date'])), TaskValidator::MODE_CREATE);
        if (!isset($clean['title'])) {
            throw HttpException::validation(['title' => 'Title is required.']);
        }

        return Response::json($this->suggester->suggest($clean['title'], $clean['description'], $clean['due_date']));
    }
}
