<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AiSearchController extends Controller
{
    private const ALLOWED = [
        'q', 'brand', 'model', 'version', 'body', 'transmission', 'fuel',
        'min_price', 'max_price', 'min_year', 'max_year',
    ];

    private const STOPWORDS = ['de', 'del', 'la', 'el', 'los', 'las', 'en', 'con', 'para', 'hasta', 'menos', 'por', 'un', 'una', 'y', 'o', 'al'];

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:200'],
        ]);

        $query = trim($validated['q']);
        $deterministic = $this->deterministic($query);
        $apiKey = config('services.openai.key');

        if (! $apiKey) {
            return response()->json([
                'source' => 'fallback',
                'filters' => $this->sanitize($deterministic, $query),
            ]);
        }

        try {
            $response = Http::withToken($apiKey)
                ->timeout(20)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Eres un asistente de búsqueda de autos en México. Devuelve SOLO un objeto JSON con los filtros aplicables. Claves permitidas: q, brand, model, version, body, transmission, fuel, min_price, max_price, min_year, max_year. brand debe ser el slug de una marca del catálogo. model y version deben ser el id del catálogo cuando exista. Conserva la intención completa del usuario; no recortes nombres de marca o modelo (por ejemplo "Mercedes Benz Clase C" es Mercedes-Benz / Clase C). No inventes valores.',
                        ],
                        [
                            'role' => 'user',
                            'content' => 'Catálogo disponible: '.json_encode($this->catalogContext(), JSON_UNESCAPED_UNICODE)."\n\nBúsqueda del usuario: ".$query,
                        ],
                    ],
                ]);

            $response->throw();

            $content = (string) $response->json('choices.0.message.content', '{}');
            $filters = json_decode($content, true);

            if (! is_array($filters)) {
                throw new \RuntimeException('Respuesta inválida de IA.');
            }

            // Los datos deterministas del catálogo tienen prioridad sobre la IA.
            $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
            $filters = array_merge($filters, array_filter($deterministic, fn ($value) => $value !== null && $value !== ''));

            return response()->json([
                'source' => 'ai',
                'filters' => $this->sanitize($filters, $query),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'source' => 'fallback',
                'filters' => $this->sanitize($deterministic, $query),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function deterministic(string $query): array
    {
        $normalized = $this->normalize($query);
        $filters = [];
        $working = ' '.$normalized.' ';

        if (preg_match('/\b(19[89]\d|20\d{2})\b/', $normalized, $yearMatch)) {
            $filters['min_year'] = (int) $yearMatch[1];
            $filters['max_year'] = (int) $yearMatch[1];
            $working = ' '.trim(str_replace($yearMatch[1], ' ', $working)).' ';
        }

        $brand = $this->matchBrand($working);

        if ($brand) {
            $filters['brand'] = $brand->slug;
            foreach ($this->brandAliases($brand) as $alias) {
                $working = str_replace(' '.$alias.' ', ' ', $working);
            }
        }

        $modelQuery = $brand
            ? CarModel::query()->where('brand_id', $brand->getKey())
            : CarModel::query();
        $model = $this->matchModel($working, $modelQuery->get(['id', 'name', 'brand_id']));

        if ($model) {
            $filters['model'] = $model->getKey();
            $working = str_replace(' '.$this->normalize($model->name).' ', ' ', $working);
        }

        if ($model && isset($filters['min_year']) && $filters['min_year'] === $filters['max_year']) {
            $versions = CarVersion::query()
                ->where('model_id', $model->getKey())
                ->where('year', $filters['min_year'])
                ->get(['id', 'name']);

            $version = $this->matchVersion($working, $versions);

            if ($version) {
                $filters['version'] = $version->getKey();
                $working = str_replace(' '.$this->normalize($version->name).' ', ' ', $working);
            }
        }

        $remaining = collect(preg_split('/\s+/', trim($working)) ?: [])
            ->map(fn (string $word) => trim($word))
            ->filter(fn (string $word) => $word !== '' && ! in_array($word, self::STOPWORDS, true) && ! is_numeric($word))
            ->implode(' ');

        if ($remaining !== '') {
            $filters['q'] = $remaining;
        }

        return $filters;
    }

    private function matchBrand(string $working): ?CarBrand
    {
        $brands = CarBrand::query()->get(['id', 'name', 'slug'])
            ->sortByDesc(fn (CarBrand $brand) => mb_strlen($this->normalize($brand->name)));

        foreach ($brands as $brand) {
            foreach ($this->brandAliases($brand) as $alias) {
                if ($alias !== '' && str_contains($working, ' '.$alias.' ')) {
                    return $brand;
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function brandAliases(CarBrand $brand): array
    {
        $aliases = [
            $this->normalize($brand->name),
            $this->normalize($brand->slug),
        ];

        $slug = Str::slug($brand->slug);
        $extra = match ($slug) {
            'mercedes-benz' => ['mercedes benz', 'mercedes', 'benz'],
            'volkswagen' => ['volkswagen', 'vw'],
            'chevrolet' => ['chevrolet', 'chevy'],
            'bmw' => ['bmw'],
            default => [],
        };

        return array_values(array_unique(array_filter([...$aliases, ...$extra])));
    }

    /**
     * @param  Collection<int, CarModel>  $models
     */
    private function matchModel(string $working, $models): ?CarModel
    {
        $sorted = $models->sortByDesc(fn (CarModel $model) => mb_strlen($this->normalize($model->name)));

        foreach ($sorted as $model) {
            $name = $this->normalize($model->name);

            if ($name !== '' && (str_contains($working, ' '.$name.' ') || str_contains($working, ' '.str_replace('clase ', '', $name).' '))) {
                return $model;
            }

            // «Clase C» también suele escribirse como «C» tras la marca.
            if (str_starts_with($name, 'clase ')) {
                $short = trim(substr($name, 6));

                if ($short !== '' && str_contains($working, ' '.$short.' ')) {
                    return $model;
                }
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, CarVersion>  $versions
     */
    private function matchVersion(string $working, $versions): ?CarVersion
    {
        $sorted = $versions->sortByDesc(fn (CarVersion $version) => mb_strlen($this->normalize($version->name)));

        foreach ($sorted as $version) {
            $name = $this->normalize($version->name);

            if ($name !== '' && str_contains($working, ' '.$name.' ')) {
                return $version;
            }
        }

        return null;
    }

    private function normalize(string $value): string
    {
        $value = Str::ascii(mb_strtolower($value));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogContext(): array
    {
        return [
            'brands' => CarBrand::query()->orderBy('name')->get(['id', 'name', 'slug'])->map(fn (CarBrand $brand) => [
                'slug' => $brand->slug,
                'name' => $brand->name,
                'models' => CarModel::query()
                    ->where('brand_id', $brand->getKey())
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (CarModel $model) => ['id' => $model->getKey(), 'name' => $model->name])
                    ->values(),
            ]),
            'bodies' => Car::query()->published()->whereNotNull('body')->distinct()->pluck('body')->values(),
            'transmissions' => Car::query()->published()->whereNotNull('transmission')->distinct()->pluck('transmission')->values(),
            'fuels' => Car::query()->published()->whereNotNull('fuel')->distinct()->pluck('fuel')->values(),
            'price' => [
                'min' => (float) (Car::query()->published()->min('price') ?? 0),
                'max' => (float) (Car::query()->published()->max('price') ?? 0),
            ],
            'year' => [
                'min' => (int) (Car::query()->published()->min('year') ?? 2000),
                'max' => (int) (Car::query()->published()->max('year') ?? (int) date('Y')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function sanitize(array $filters, string $query): array
    {
        $clean = [];

        foreach (self::ALLOWED as $key) {
            if (! isset($filters[$key]) || $filters[$key] === '' || $filters[$key] === null) {
                continue;
            }

            $clean[$key] = is_scalar($filters[$key]) ? (string) $filters[$key] : null;
        }

        if (! isset($clean['q']) && ! isset($clean['brand']) && ! isset($clean['model'])) {
            $clean['q'] = $query;
        }

        // Si no hubo filtros estructurados, conservamos la consulta original tal cual.
        if (count($clean) === 1 && isset($clean['q'])) {
            $clean['q'] = $query;
        }

        return $clean;
    }
}
