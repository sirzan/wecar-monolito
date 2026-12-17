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
            'context.selected_car' => ['nullable', 'array'],
            'context.selected_car.id' => ['nullable', 'string', 'max:100'],
            'context.selected_car.slug' => ['required_with:context.selected_car', 'string', 'max:200'],
            'context.selected_car.kind' => ['required_with:context.selected_car', 'string', Rule::in(['local', 'external'])],
            'context.selected_car.price' => ['nullable', 'numeric', 'min:0'],
            'context.selected_car.year' => ['nullable', 'integer', 'min:1990', 'max:'.(date('Y') + 1)],
            'context.selected_car.brand' => ['nullable', 'string', 'max:100'],
            'context.selected_car.model' => ['nullable', 'string', 'max:100'],
        ]);

        $response = $this->assistant->chat(
            $validated['messages'],
            $validated['context'] ?? [],
            $request->user(),
        );

        return response()->json($response);
    }
}
