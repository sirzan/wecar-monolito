<?php

namespace App\Http\Controllers;

use App\Services\Assistant\WeCarAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssistantController extends Controller
{
    public function __construct(private readonly WeCarAssistantService $assistant) {}

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:12'],
            'messages.*.role' => ['required', 'string', Rule::in(['user', 'assistant'])],
            'messages.*.content' => ['required', 'string', 'min:1', 'max:600'],
            'context' => ['nullable', 'array'],
            'context.path' => ['nullable', 'string', 'max:200'],
            'context.car_slug' => ['nullable', 'string', 'max:200'],
            'context.car_kind' => ['nullable', 'string', Rule::in(['local', 'external'])],
            'context.car_title' => ['nullable', 'string', 'max:200'],
            'context.car_price' => ['nullable', 'numeric', 'min:0'],
            'context.car_year' => ['nullable', 'integer', 'min:1990', 'max:'.(date('Y') + 2)],
            'context.car_brand' => ['nullable', 'string', 'max:100'],
            'context.car_model' => ['nullable', 'string', 'max:100'],
        ]);

        $response = $this->assistant->chat(
            $validated['messages'],
            $validated['context'] ?? [],
            $request->user(),
        );

        return response()->json($response);
    }
}
