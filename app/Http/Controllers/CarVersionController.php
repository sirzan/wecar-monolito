<?php

namespace App\Http\Controllers;

use App\Models\CarBrand;
use App\Models\CarModel;
use App\Services\CarCatalog\CarVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CarVersionController extends Controller
{
    public function __invoke(Request $request, CarVersionService $versions): JsonResponse
    {
        $validated = $request->validate([
            'model_id' => ['nullable', 'uuid', 'exists:car_models,id'],
            'brand_id' => ['nullable', 'uuid', 'exists:car_brands,id'],
            'brand' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'year' => ['required', 'integer', 'min:1990', 'max:'.(date('Y') + 1)],
            'fast' => ['nullable', 'boolean'],
            'refresh' => ['nullable', 'boolean'],
        ]);

        $model = $this->resolveModel($validated);

        if (! $model) {
            return response()->json([
                'versions' => [],
                'error' => 'No encontramos ese modelo en el catálogo.',
            ], 422);
        }

        $list = $request->boolean('fast')
            ? $versions->fastVersionsFor($model, (int) $validated['year'])
            : $versions->versionsFor($model, (int) $validated['year'], $request->boolean('refresh'));

        return response()->json([
            'versions' => $list,
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveModel(array $validated): ?CarModel
    {
        if (! empty($validated['model_id'])) {
            $model = CarModel::query()->find($validated['model_id']);

            if ($model && (empty($validated['brand_id']) || $model->brand_id === $validated['brand_id'])) {
                return $model;
            }

            return null;
        }

        $rawBrand = trim((string) ($validated['brand'] ?? ''));
        $rawModel = trim((string) ($validated['model'] ?? ''));

        if ($rawBrand === '' || $rawModel === '') {
            return null;
        }

        $brandSlug = Str::slug($rawBrand);
        $brand = CarBrand::query()
            ->where('slug', $brandSlug)
            ->orWhereRaw('lower(name) = ?', [mb_strtolower($rawBrand)])
            ->first();

        if (! $brand) {
            return null;
        }

        $modelSlug = Str::slug($rawModel);
        $exact = CarModel::query()
            ->where('brand_id', $brand->getKey())
            ->where(function ($query) use ($rawModel, $modelSlug) {
                $query->where('slug', $modelSlug)
                    ->orWhereRaw('lower(name) = ?', [mb_strtolower($rawModel)]);
            })
            ->first();

        if ($exact) {
            return $exact;
        }

        // Respaldo flexible para autos externos donde el modelo puede incluir versión (ej. "corolla-le-cvt" o "highlander-35-limited").
        $candidates = CarModel::query()
            ->where('brand_id', $brand->getKey())
            ->get(['id', 'brand_id', 'name', 'slug']);

        $best = null;
        $bestLength = 0;

        foreach ($candidates as $candidate) {
            $candidateSlug = Str::slug($candidate->slug ?: $candidate->name);

            if ($candidateSlug === '') {
                continue;
            }

            if ($modelSlug === $candidateSlug || str_starts_with($modelSlug, $candidateSlug.'-') || str_contains($modelSlug, $candidateSlug)) {
                $length = strlen($candidateSlug);

                if ($length > $bestLength) {
                    $best = $candidate;
                    $bestLength = $length;
                }
            }
        }

        return $best;
    }
}
