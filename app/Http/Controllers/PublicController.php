<?php

namespace App\Http\Controllers;

use App\Http\Resources\CarResource;
use App\Models\Agency;
use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarVersion;
use App\Models\ExternalListing;
use App\Models\Financiera;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Services\Certifications\CertificationConfig;
use App\Services\ExternalSearch\ExternalSearchService;
use App\Services\Pricing\CarPriceSuggestionService;
use App\Services\PublicationPlanService;
use App\Services\WarrantyQuoteService;
use App\Support\AgencyContext;
use App\Support\ExternalListingPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    public function __construct(
        private readonly ExternalSearchService $externalSearch,
        private readonly CertificationConfig $certifications,
    ) {}

    public function home(Request $request): Response
    {
        $homeLimit = 16;

        $featured = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile'])
            ->orderByDesc('featured')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit($homeLimit)
            ->get();

        $featuredPayload = CarResource::collection($featured)->resolve($request);
        $externalPayload = $this->externalSearch->searchStored($request->user(), ['sort' => 'recent'], $homeLimit)['results'];

        if ($externalPayload === []) {
            $externalPayload = $this->externalSearch->cached($request->user(), $homeLimit)['results'];
        }

        $homeCars = $this->interleaveHomeCars($featuredPayload, $externalPayload, $homeLimit);

        $brands = CarBrand::query()
            ->withCount(['models'])
            ->orderBy('name')
            ->limit(16)
            ->get(['id', 'name', 'slug', 'logo']);

        $financieras = Financiera::query()
            ->where('activo', true)
            ->orderByDesc('destacado')
            ->orderBy('orden')
            ->limit(8)
            ->get();

        $plans = Plan::query()
            ->where('is_active', true)
            ->where('type', 'publication')
            ->orderBy('sort_order')
            ->limit(3)
            ->get(['id', 'key_name', 'name', 'price', 'duration', 'max_cars', 'highlight']);

        return Inertia::render('Public/Home', [
            'featuredCars' => $featuredPayload,
            'externalCars' => $externalPayload,
            'homeCars' => $homeCars,
            'financieras' => $financieras,
            'brands' => $brands,
            'plans' => $plans,
            'seo' => [
                'title' => 'Wecar — Compra y vende autos seminuevos en México',
                'description' => 'Wecar: compra, vende y financia autos seminuevos en México. Búsqueda inteligente, certificación de 160 puntos y compra segura garantizada.',
                'canonical' => route('home'),
            ],
        ]);
    }

    /**
     * Cruza los autos publicados más recientes con los autos externos más recientes hasta completar el límite.
     *
     * @param  array<int, array<string, mixed>>  $localCars
     * @param  array<int, array<string, mixed>>  $externalCars
     * @return array<int, array{kind: 'local'|'external', key: string, car: array<string, mixed>}>
     */
    private function interleaveHomeCars(array $localCars, array $externalCars, int $limit): array
    {
        $half = (int) ceil($limit / 2);
        $localCount = count($localCars);
        $externalCount = count($externalCars);

        $takeLocal = min($localCount, max($half, $limit - $externalCount));
        $takeExternal = min($externalCount, $limit - $takeLocal);

        $locals = array_slice($localCars, 0, $takeLocal);
        $externals = array_slice($externalCars, 0, $takeExternal);

        $combined = [];
        $localIndex = 0;
        $externalIndex = 0;

        while (count($combined) < $limit && ($localIndex < count($locals) || $externalIndex < count($externals))) {
            if ($localIndex < count($locals)) {
                $car = $locals[$localIndex++];
                $combined[] = [
                    'kind' => 'local',
                    'key' => 'local-'.($car['id'] ?? $localIndex),
                    'car' => $car,
                ];
            }

            if (count($combined) < $limit && $externalIndex < count($externals)) {
                $car = $externals[$externalIndex++];
                $combined[] = [
                    'kind' => 'external',
                    'key' => 'external-'.($car['id'] ?? $externalIndex),
                    'car' => $car,
                ];
            }
        }

        return $combined;
    }

    public function comprar(Request $request): Response
    {
        $filters = $request->only([
            'q', 'brand', 'model', 'version', 'city', 'body', 'transmission', 'fuel', 'color',
            'min_price', 'max_price', 'min_year', 'max_year', 'min_km', 'max_km', 'sort',
        ]);

        foreach ([['min_price', 'max_price'], ['min_year', 'max_year'], ['min_km', 'max_km']] as [$min, $max]) {
            if (isset($filters[$min], $filters[$max]) && is_numeric($filters[$min]) && is_numeric($filters[$max]) && (float) $filters[$min] > (float) $filters[$max]) {
                [$filters[$min], $filters[$max]] = [$filters[$max], $filters[$min]];
            }
        }

        $hasFilters = collect($filters)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty();

        return $this->catalogResponse($request, $filters, [
            'title' => 'Comprar autos seminuevos en México — Wecar',
            'description' => 'Explora autos seminuevos certificados: filtra por marca, ciudad, precio, año y tipo de carrocería.',
            'canonical' => route('comprar'),
            'noindex' => $hasFilters,
        ]);
    }

    public function brandLanding(Request $request, CarBrand $brand): Response
    {
        return $this->catalogResponse($request, ['brand' => $brand->slug], [
            'title' => 'Autos '.$brand->name.' seminuevos en México — Wecar',
            'description' => 'Encuentra autos '.$brand->name.' seminuevos certificados, con financiamiento y compra segura en Wecar.',
            'canonical' => route('comprar.brand', $brand->slug),
            'noindex' => false,
        ]);
    }

    public function cityLanding(Request $request, string $city): Response
    {
        $city = urldecode($city);

        return $this->catalogResponse($request, ['city' => $city], [
            'title' => 'Autos seminuevos en '.$city.' — Wecar',
            'description' => 'Compra y vende autos seminuevos en '.$city.'. Catálogo certificado con financiamiento y compra segura.',
            'canonical' => route('comprar.city', $city),
            'noindex' => false,
        ]);
    }

    public function bodyLanding(Request $request, string $body): Response
    {
        $body = urldecode($body);

        return $this->catalogResponse($request, ['body' => $body], [
            'title' => 'Autos '.$body.' seminuevos en México — Wecar',
            'description' => 'Explora autos tipo '.$body.' seminuevos certificados con financiamiento y compra segura en Wecar.',
            'canonical' => route('comprar.body', $body),
            'noindex' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $seo
     */
    private function catalogResponse(Request $request, array $filters, array $seo): Response
    {
        $query = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile']);

        $query->when($filters['q'] ?? null, function (Builder $query, string $q) use ($filters) {
            $stopwords = ['de', 'del', 'la', 'el', 'los', 'las', 'en', 'con', 'para', 'hasta', 'menos', 'por', 'un', 'una', 'y', 'o', 'al'];
            $tokens = collect(preg_split('/[\s,]+/u', trim($q)) ?: [])
                ->map(fn (string $token) => trim($token, " .,;:\t\n\r\0\x0B"))
                ->filter(fn (string $token) => $token !== ''
                    && ! in_array(mb_strtolower($token), $stopwords, true)
                    && (mb_strlen($token) >= 2 || is_numeric($token)))
                ->unique(fn (string $token) => mb_strtolower($token))
                ->take(6)
                ->values();

            if ($tokens->isEmpty()) {
                $tokens = collect([trim($q)]);
            }

            foreach ($tokens as $token) {
                $term = '%'.$token.'%';
                $query->where(function (Builder $query) use ($term, $token) {
                    $query->whereLike('description', $term)
                        ->orWhereLike('city', $term)
                        ->orWhereLike('body', $term)
                        ->orWhereLike('transmission', $term)
                        ->orWhereLike('fuel', $term)
                        ->orWhereLike('color', $term)
                        ->orWhereHas('brand', fn (Builder $brand) => $brand
                            ->whereLike('name', $term)
                            ->orWhereLike('slug', $term))
                        ->orWhereHas('model', fn (Builder $model) => $model->whereLike('name', $term))
                        ->orWhereHas('version', fn (Builder $version) => $version->whereLike('name', $term));

                    if (preg_match('/^(19|20)\d{2}$/', $token) === 1) {
                        $query->orWhere('year', (int) $token);
                    }
                });
            }

            if (($filters['sort'] ?? 'recent') === 'recent' && trim($q) !== '') {
                $fullLike = '%'.mb_strtolower(trim($q)).'%';
                $query->orderByRaw(
                    '(CASE WHEN EXISTS (SELECT 1 FROM car_brands b WHERE b.id = cars.brand_id AND (LOWER(b.name) LIKE ? OR LOWER(b.slug) LIKE ?)) THEN 4 ELSE 0 END'
                    .' + CASE WHEN EXISTS (SELECT 1 FROM car_models m WHERE m.id = cars.model_id AND LOWER(m.name) LIKE ?) THEN 3 ELSE 0 END'
                    .' + CASE WHEN EXISTS (SELECT 1 FROM car_versions v WHERE v.id = cars.version_id AND LOWER(v.name) LIKE ?) THEN 2 ELSE 0 END) DESC',
                    [$fullLike, $fullLike, $fullLike, $fullLike],
                );
            }
        });

        $query->when($filters['brand'] ?? null, fn (Builder $query, string $brand) => $query->whereRelation('brand', 'slug', $brand));
        $query->when($filters['model'] ?? null, fn (Builder $query, string $model) => $query->where('model_id', $model));
        $query->when($filters['version'] ?? null, fn (Builder $query, string $version) => $query->where('version_id', $version));
        $query->when($filters['city'] ?? null, function (Builder $query, string $city) {
            $primary = trim(explode(',', $city)[0] ?? $city);
            $lower = Str::lower(Str::ascii($primary));
            $variants = in_array($lower, ['cdmx', 'ciudad de mexico', 'distrito federal'], true)
                ? ['CDMX', 'Ciudad de México', 'Ciudad de Mexico', 'Distrito Federal']
                : array_values(array_unique(array_filter([$city, $primary])));

            $query->where(function (Builder $query) use ($variants) {
                foreach ($variants as $variant) {
                    $query->orWhereLike('city', '%'.$variant.'%');
                }
            });
        });
        $query->when($filters['body'] ?? null, fn (Builder $query, string $body) => $query->where('body', $body));
        $query->when($filters['transmission'] ?? null, fn (Builder $query, string $transmission) => $query->where('transmission', $transmission));
        $query->when($filters['fuel'] ?? null, fn (Builder $query, string $fuel) => $query->where('fuel', $fuel));
        $query->when($filters['color'] ?? null, fn (Builder $query, string $color) => $query->where('color', $color));
        $query->when($filters['min_price'] ?? null, fn (Builder $query, $min) => $query->where('price', '>=', (float) $min));
        $query->when($filters['max_price'] ?? null, fn (Builder $query, $max) => $query->where('price', '<=', (float) $max));
        $query->when($filters['min_year'] ?? null, fn (Builder $query, $min) => $query->where('year', '>=', (int) $min));
        $query->when($filters['max_year'] ?? null, fn (Builder $query, $max) => $query->where('year', '<=', (int) $max));
        $query->when($filters['min_km'] ?? null, fn (Builder $query, $min) => $query->where('km', '>=', (int) $min));
        $query->when($filters['max_km'] ?? null, fn (Builder $query, $max) => $query->where('km', '<=', (int) $max));

        match ($filters['sort'] ?? 'recent') {
            'price-asc' => $query->orderBy('price'),
            'price-desc' => $query->orderByDesc('price'),
            'year-desc' => $query->orderByDesc('year'),
            'km-asc' => $query->orderBy('km'),
            default => $query->orderByDesc('published_at')->orderByDesc('created_at'),
        };

        $perPage = 24;
        $currentPage = max(1, (int) $request->integer('page', 1));
        $globalOffset = ($currentPage - 1) * $perPage;
        $localTotal = (clone $query)->count();

        $localCars = $globalOffset < $localTotal
            ? (clone $query)
                ->offset($globalOffset)
                ->limit(min($perPage, $localTotal - $globalOffset))
                ->get()
            : collect();

        $externalLimit = max(0, $perPage - $localCars->count());
        $externalOffset = max(0, $globalOffset - $localTotal);
        $storedExternal = $this->externalSearch->searchStored(
            $request->user(),
            $filters,
            $externalLimit,
            $externalOffset,
        );

        $combinedTotal = $localTotal + $storedExternal['total'];
        $combinedLastPage = max(1, (int) ceil($combinedTotal / $perPage));

        return Inertia::render('Public/Comprar', [
            'filters' => $filters,
            'cars' => [
                'data' => CarResource::collection($localCars)->resolve($request),
                'meta' => [
                    'current_page' => $currentPage,
                    'last_page' => $combinedLastPage,
                    'per_page' => $perPage,
                    'total' => $localTotal,
                ],
            ],
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $combinedLastPage,
                'per_page' => $perPage,
                'total' => $combinedTotal,
                'base_path' => '/'.ltrim($request->path(), '/'),
            ],
            'options' => $this->catalogOptions(),
            'externalCars' => $storedExternal['results'],
            'externalTotal' => $storedExternal['total'],
            'smartSearch' => $request->boolean('smart'),
            'seo' => $seo,
        ]);
    }

    public function externalShow(Request $request, string $id): RedirectResponse
    {
        $listing = ExternalListing::query()
            ->where('external_id', $id)
            ->orWhere('slug', $id)
            ->first();

        abort_if($listing === null, 404);

        return redirect()->route('external.detail', $listing->slug, 301);
    }

    public function externalDetail(string $slug): Response
    {
        $listing = ExternalListing::query()
            ->where('slug', $slug)
            ->first();

        abort_if($listing === null, 404);

        $financing = [
            'min_rate' => (float) (Financiera::query()
                ->where('activo', true)
                ->whereNotNull('tasa_min')
                ->where('tasa_min', '>', 0)
                ->min('tasa_min') ?? 12.5),
            'max_term' => max(12, (int) (Financiera::query()
                ->where('activo', true)
                ->where('plazo_max', '>', 0)
                ->max('plazo_max') ?? 72)),
            'service_fee_rate' => 0.025,
        ];

        $car = ExternalListingPresenter::car($listing);
        $external = ExternalListingPresenter::external($listing);

        return Inertia::render('Public/AutoDetalle', [
            'car' => $car,
            'external' => $external,
            'similar' => [],
            'priceReference' => [
                'samples' => 0,
                'min' => null,
                'p25' => null,
                'median' => null,
                'p75' => null,
                'max' => null,
                'confidence' => 'none',
                'scope' => 'external',
            ],
            'financing' => $financing,
            'seo' => [
                'title' => $listing->title.' — Wecar',
                'description' => Str::limit(
                    'Anuncio externo publicado en '.$listing->source.'. '.$listing->title.'. Revisa el precio, kilometraje y detalles antes de contactar al vendedor.',
                    160,
                ),
                'canonical' => route('external.detail', $listing->slug),
                'image' => $car['image'],
                'images' => array_values(array_filter($car['gallery'] ?? [])),
                'noindex' => true,
                'robots' => 'noindex,follow',
                'availability' => 'https://schema.org/InStock',
            ],
        ]);
    }

    public function autoShow(string $car, CarPriceSuggestionService $priceSuggestions): Response|RedirectResponse
    {
        $model = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile', 'owner'])
            ->where('slug', $car)
            ->first()
            ?? Car::query()->published()->whereKey($car)->first();

        abort_if($model === null, 404);

        if ($model->slug !== $car) {
            return redirect()->route('autos.show', $model->slug, 301);
        }

        $similar = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile'])
            ->where('id', '!=', $model->getKey())
            ->where(function (Builder $query) use ($model) {
                $query->where('brand_id', $model->brand_id)
                    ->orWhere('body', $model->body);
            })
            ->orderByDesc('featured')
            ->orderByDesc('published_at')
            ->limit(6)
            ->get();

        if ($similar->count() < 6) {
            $fallback = Car::query()
                ->published()
                ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile'])
                ->whereNotIn('id', [$model->getKey(), ...$similar->pluck('id')->all()])
                ->orderByDesc('featured')
                ->orderByDesc('published_at')
                ->limit(6 - $similar->count())
                ->get();

            $similar = $similar->concat($fallback)->values();
        }

        $priceReference = $model->model
            ? $priceSuggestions->comparables(
                $model->model,
                (int) $model->year,
                $model->version_id,
                (int) $model->km,
                $model->getKey(),
            )
            : ['samples' => 0, 'min' => null, 'p25' => null, 'median' => null, 'p75' => null, 'max' => null, 'confidence' => 'none', 'scope' => 'model'];

        $financing = [
            'min_rate' => (float) (Financiera::query()
                ->where('activo', true)
                ->whereNotNull('tasa_min')
                ->where('tasa_min', '>', 0)
                ->min('tasa_min') ?? 12.5),
            'max_term' => max(12, (int) (Financiera::query()
                ->where('activo', true)
                ->where('plazo_max', '>', 0)
                ->max('plazo_max') ?? 72)),
            'service_fee_rate' => 0.025,
        ];

        $indexable = $model->isSeoIndexable();
        $location = $model->city ?: $model->state;
        $fallbackTitle = trim(implode(' ', array_filter([
            $model->brand?->name,
            $model->model?->name,
            $model->version?->name,
            $model->year,
        ])));

        if ($location) {
            $fallbackTitle .= ' en '.$location;
        }

        $fallbackTitle = Str::limit(trim($fallbackTitle).' | Wecar', 72, '');
        $descriptionSuffix = trim(implode(' · ', array_filter([
            $location,
            number_format((int) $model->km, 0, '.', ',').' km',
            number_format((float) $model->price, 0, '.', ',').' MXN',
        ])));

        $description = $model->seo_description
            ?: trim(Str::limit(strip_tags((string) $model->description), 120).' '.$descriptionSuffix);

        return Inertia::render('Public/AutoDetalle', [
            'car' => (new CarResource($model))->resolve(request()),
            'similar' => CarResource::collection($similar)->resolve(request()),
            'priceReference' => $priceReference,
            'financing' => $financing,
            'seo' => [
                'title' => $model->seo_title ?: $fallbackTitle,
                'description' => Str::limit($description ?: 'Auto seminuevo certificado en Wecar.', 160, ''),
                'canonical' => route('autos.show', $model->slug),
                'image' => $this->absoluteImage($model->image ?? data_get($model->gallery, 0)),
                'images' => collect($model->gallery ?? [])
                    ->map(fn (string $image) => $this->absoluteImage($image))
                    ->filter()
                    ->values()
                    ->all(),
                'noindex' => ! $indexable,
                'robots' => $indexable ? 'index,follow,max-image-preview:large' : 'noindex,follow',
                'availability' => $model->status?->name === 'vendido'
                    ? 'https://schema.org/SoldOut'
                    : 'https://schema.org/InStock',
            ],
        ]);
    }

    public function comparar(Request $request): Response
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn (string $id) => trim($id))
            ->filter()
            ->unique()
            ->take(3)
            ->values();

        $internalIds = $ids->reject(fn (string $id) => str_starts_with($id, 'ext-') || strlen($id) === 32);

        $cars = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile'])
            ->whereIn('id', $internalIds)
            ->get()
            ->sortBy(fn (Car $car) => $ids->search($car->getKey()))
            ->values()
            ->map(fn (Car $car) => (new CarResource($car))->resolve($request));

        $externalIds = $ids
            ->filter(fn (string $id): bool => strlen($id) === 32)
            ->values()
            ->all();

        $externalCars = collect($this->externalSearch->cachedByIds($request->user(), $externalIds)['results'])
            ->filter(fn (array $car) => $ids->contains($car['id']))
            ->map(fn (array $car) => [
                'id' => $car['id'],
                'slug' => 'externo-'.$car['id'],
                'title' => $car['title'],
                'year' => $car['year'] ?? 0,
                'km' => $car['km'] ?? 0,
                'price' => $car['price'] ?? 0,
                'image' => $car['imageUrl'],
                'transmission' => null,
                'fuel' => null,
                'body' => null,
                'color' => null,
                'city' => $car['location'],
                'url' => route('external.show', $car['id']),
                'agency' => null,
                'owner_name' => $car['platformName'] ?? 'Otra plataforma',
            ]);

        $compareCars = $cars->concat($externalCars)->sortBy(fn (array $car) => $ids->search($car['id']))->values();

        return Inertia::render('Public/Comparar', [
            'cars' => $compareCars,
            'seo' => [
                'title' => 'Comparar autos — Wecar',
                'description' => 'Compara hasta 3 autos seminuevos lado a lado: precio, kilometraje, año y equipamiento.',
                'canonical' => route('comparar'),
            ],
        ]);
    }

    public function vende(Request $request, PublicationPlanService $publicationPlans): Response
    {
        $user = $request->user();
        $agency = $user ? app(AgencyContext::class)->current($request) : null;
        $agency = $agency && $user?->belongsToAgency($agency) ? $agency : null;

        $plans = Plan::query()
            ->where('is_active', true)
            ->where('type', 'publication')
            ->whereIn('audience', $agency ? ['agency', 'both'] : ['user', 'both'])
            ->orderBy('sort_order')
            ->get();

        $activeSubscription = $user && ! $agency ? $publicationPlans->activeForUser($user) : null;
        $activePlan = $activeSubscription ? [
            'name' => $publicationPlans->planFor($activeSubscription)?->name ?? data_get($activeSubscription->metadata, 'plan_name'),
            'key' => $publicationPlans->planFor($activeSubscription)?->key_name,
            'ends_at' => $activeSubscription->ends_at?->toIso8601String(),
            'max_cars' => $publicationPlans->maxCars($activeSubscription),
            'used_cars' => $publicationPlans->activeCarsCount($user),
        ] : null;

        $agencyPlan = $agency ? $publicationPlans->planForAgency($agency) : null;
        $agencyPlanData = $agency ? [
            'name' => $agencyPlan?->name ?? ucfirst($agency->plan),
            'ends_at' => $agency->plan_expires_at?->toIso8601String(),
            'max_cars' => max((int) $agency->max_cars, 1),
            'used_cars' => $publicationPlans->activeAgencyCarsCount($agency),
            'active' => $agency->isPlanActive(),
        ] : null;

        return Inertia::render('Public/Vende', [
            'brands' => CarBrand::query()->with('models:id,brand_id,name')->orderBy('name')->get(['id', 'name', 'slug']),
            'plans' => $plans,
            'activePlan' => $activePlan,
            'agencyPlan' => $agencyPlanData,
            'defaultWhatsapp' => $user ? ($user->profile?->phone ?? $user->phone) : null,
            'filters' => [
                'bodies' => ['Sedán', 'SUV', 'Hatchback', 'Pickup', 'Coupé', 'Van'],
                'transmissions' => ['Automática', 'Manual', 'CVT'],
                'fuels' => ['Gasolina', 'Diésel', 'Híbrido', 'Eléctrico'],
                'colors' => ['Blanco', 'Blanco perla', 'Negro', 'Negro brillante', 'Gris', 'Gris Oxford', 'Gris grafito', 'Plata', 'Platinado', 'Rojo', 'Vino', 'Guinda', 'Azul', 'Azul marino', 'Turquesa', 'Verde', 'Verde oliva', 'Café', 'Beige', 'Arena', 'Amarillo', 'Naranja', 'Dorado', 'Bronce', 'Morado', 'Rosa', 'Otro'],
            ],
            'seo' => [
                'title' => 'Vende tu auto en minutos — Wecar',
                'description' => 'Publica tu auto gratis, recibe ofertas de compradores reales y cobra seguro.',
                'canonical' => route('vende'),
            ],
        ]);
    }

    public function credito(): Response
    {
        return Inertia::render('Public/Credito', [
            'financieras' => Financiera::query()->where('activo', true)->orderBy('orden')->get(),
            'brands' => CarBrand::query()->with('models:id,brand_id,name')->orderBy('name')->get(['id', 'name', 'slug']),
            'seo' => [
                'title' => 'Crédito automotriz — Wecar',
                'description' => 'Simula tu crédito, compara financieras y compra con el mejor esquema de pago.',
                'canonical' => route('credito'),
            ],
        ]);
    }

    public function garantia(Request $request, WarrantyQuoteService $warrantyQuotes): Response
    {
        $user = $request->user();

        return Inertia::render('Public/Garantia', [
            'settings' => SiteSetting::get('warranty_config', []),
            'quote' => [
                'service_fee_rate' => $warrantyQuotes->rate(),
                'valid_days' => $warrantyQuotes->validDays(),
                'price_min' => $warrantyQuotes->priceMin(),
                'price_max' => $warrantyQuotes->priceMax(),
                'contact_email' => $warrantyQuotes->contactEmail(),
            ],
            'profile' => $user ? [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? $user->profile?->phone,
            ] : null,
            'seo' => [
                'title' => 'Garantía Wecar',
                'description' => 'Validación mecánica y legal, acompañamiento y garantía extendida en cada compra.',
                'canonical' => route('garantia'),
            ],
        ]);
    }

    public function certificaciones(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Public/Certificaciones', [
            'brands' => CarBrand::query()->with('models:id,brand_id,name')->orderBy('name')->get(['id', 'name', 'slug']),
            'certification' => $this->certifications->publicPayload(),
            'profile' => $user ? [
                'full_name' => $user->profile?->full_name ?? $user->name,
                'email' => $user->email,
                'whatsapp' => $user->profile?->phone ?? $user->phone ?? '',
                'state' => $user->profile?->state ?? '',
            ] : null,
            'seo' => [
                'title' => 'Certificaciones Wecar',
                'description' => 'Inspección de 160 puntos mecánicos y legales para autos aprobados.',
                'canonical' => route('certificaciones'),
            ],
        ]);
    }

    public function nosotros(): Response
    {
        return Inertia::render('Public/Nosotros', [
            'settings' => SiteSetting::get('about_page', []),
            'seo' => [
                'title' => 'Nosotros — Wecar',
                'description' => 'Conoce la historia de Wecar y cómo transformamos la compra de autos en México.',
                'canonical' => route('nosotros'),
            ],
        ]);
    }

    public function contacto(): Response
    {
        return Inertia::render('Public/Contacto', [
            'settings' => SiteSetting::get('contact_info', []),
            'seo' => [
                'title' => 'Contacto — Wecar',
                'description' => 'Contáctanos por teléfono, correo o WhatsApp. Estamos para ayudarte.',
                'canonical' => route('contacto'),
            ],
        ]);
    }

    public function terminos(): Response
    {
        return Inertia::render('Public/Terminos', [
            'settings' => SiteSetting::get('terms_conditions', []),
            'seo' => [
                'title' => 'Términos y condiciones — Wecar',
                'description' => 'Términos y condiciones de uso de la plataforma Wecar.',
                'canonical' => route('terminos'),
            ],
        ]);
    }

    public function privacidad(): Response
    {
        return Inertia::render('Public/Privacidad', [
            'settings' => SiteSetting::get('privacy_policy', []),
            'seo' => [
                'title' => 'Aviso de privacidad — Wecar',
                'description' => 'Aviso de privacidad y tratamiento de datos personales de Wecar.',
                'canonical' => route('privacidad'),
            ],
        ]);
    }

    public function agencia(string $slug): Response
    {
        $agency = Agency::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $cars = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency', 'owner.profile'])
            ->where('agency_id', $agency->getKey())
            ->orderByDesc('published_at')
            ->paginate(24);

        return Inertia::render('Public/Agencia', [
            'agency' => $agency,
            'cars' => [
                'data' => CarResource::collection($cars->items())->resolve(request()),
                'meta' => [
                    'current_page' => $cars->currentPage(),
                    'last_page' => $cars->lastPage(),
                    'per_page' => $cars->perPage(),
                    'total' => $cars->total(),
                ],
            ],
            'seo' => [
                'title' => $agency->name.' — Agencia Wecar',
                'description' => $agency->description
                    ?? 'Autos seminuevos certificados de '.$agency->name.' en Wecar.',
                'canonical' => route('agencia.show', $agency->slug),
                'image' => $agency->logo,
            ],
        ]);
    }

    private function absoluteImage(?string $image): ?string
    {
        if (! filled($image)) {
            return null;
        }

        $base = rtrim((string) config('seo.base_url', config('app.url')), '/');

        if (Str::startsWith($image, ['http://', 'https://'])) {
            $host = parse_url($image, PHP_URL_HOST);
            $path = parse_url($image, PHP_URL_PATH) ?: '/';

            $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

            if ($host === 'localhost' || $host === '127.0.0.1' || ($isIp && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false)) {
                return $base.'/'.ltrim($path, '/');
            }

            return $image;
        }

        return $base.'/'.ltrim($image, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogOptions(): array
    {
        $publishedCars = Car::query()->published();
        $activeExternal = ExternalListing::query()
            ->where(function (Builder $query): void {
                $query->where('last_seen_at', '>=', now()->subDays((int) config('external_search.cache_days', 7)))
                    ->orWhereNull('last_seen_at');
            });

        $brandCounts = (clone $publishedCars)
            ->selectRaw('brand_id, count(*) as total')
            ->whereNotNull('brand_id')
            ->groupBy('brand_id')
            ->pluck('total', 'brand_id');

        $externalMakeCounts = (clone $activeExternal)
            ->selectRaw('make, count(*) as total')
            ->whereNotNull('make')
            ->groupBy('make')
            ->pluck('total', 'make');

        $brands = CarBrand::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (CarBrand $brand) => [
                'id' => $brand->getKey(),
                'name' => $brand->name,
                'slug' => $brand->slug,
                'count' => (int) ($brandCounts[$brand->getKey()] ?? 0) + (int) ($externalMakeCounts[$brand->slug] ?? 0),
            ]);

        $cityTotals = [];

        foreach ((clone $publishedCars)->selectRaw('city, count(*) as total')->whereNotNull('city')->groupBy('city')->get() as $row) {
            $cityName = trim((string) $row->city);

            if ($cityName !== '') {
                $cityTotals[$cityName] = ($cityTotals[$cityName] ?? 0) + (int) $row->total;
            }
        }

        foreach ((clone $activeExternal)->selectRaw('location, count(*) as total')->whereNotNull('location')->groupBy('location')->get() as $row) {
            $cityName = trim((string) $row->location);

            if ($cityName !== '') {
                $cityTotals[$cityName] = ($cityTotals[$cityName] ?? 0) + (int) $row->total;
            }
        }

        arsort($cityTotals);
        $cities = collect(array_slice($cityTotals, 0, 25, true))
            ->map(fn (int $count, string $value) => ['value' => $value, 'count' => $count])
            ->values();

        $bodies = (clone $publishedCars)
            ->selectRaw('body, count(*) as total')
            ->whereNotNull('body')
            ->groupBy('body')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['value' => $row->body, 'count' => (int) $row->total]);

        $transmissions = (clone $publishedCars)
            ->selectRaw('transmission, count(*) as total')
            ->whereNotNull('transmission')
            ->groupBy('transmission')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['value' => $row->transmission, 'count' => (int) $row->total]);

        $fuels = (clone $publishedCars)
            ->selectRaw('fuel, count(*) as total')
            ->whereNotNull('fuel')
            ->groupBy('fuel')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['value' => $row->fuel, 'count' => (int) $row->total]);

        $models = CarModel::query()
            ->orderBy('name')
            ->get(['id', 'name', 'brand_id'])
            ->map(fn (CarModel $model) => [
                'id' => $model->getKey(),
                'name' => $model->name,
                'brand_id' => $model->brand_id,
            ]);

        $versions = CarVersion::query()
            ->orderBy('name')
            ->get(['id', 'name', 'model_id'])
            ->map(fn (CarVersion $version) => [
                'id' => $version->getKey(),
                'name' => $version->name,
                'model_id' => $version->model_id,
            ]);

        $colors = (clone $publishedCars)
            ->selectRaw('color, count(*) as total')
            ->whereNotNull('color')
            ->groupBy('color')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['value' => $row->color, 'count' => (int) $row->total]);

        $carMinPrice = (clone $publishedCars)->min('price');
        $carMaxPrice = (clone $publishedCars)->max('price');
        $extMinPrice = (clone $activeExternal)->whereNotNull('price')->min('price');
        $extMaxPrice = (clone $activeExternal)->whereNotNull('price')->max('price');
        $minPrices = array_values(array_filter([$carMinPrice, $extMinPrice], fn ($v) => $v !== null && (float) $v > 0));
        $maxPrices = array_values(array_filter([$carMaxPrice, $extMaxPrice], fn ($v) => $v !== null && (float) $v > 0));

        $minPrice = $minPrices !== [] ? min($minPrices) : 0;
        $maxPrice = $maxPrices !== [] ? max($maxPrices) : 1000000;
        $carMinYear = (clone $publishedCars)->min('year');
        $carMaxYear = (clone $publishedCars)->max('year');
        $extMinYear = (clone $activeExternal)->whereNotNull('year')->min('year');
        $extMaxYear = (clone $activeExternal)->whereNotNull('year')->max('year');
        $minYears = array_values(array_filter([$carMinYear, $extMinYear], fn ($v) => $v !== null));
        $maxYears = array_values(array_filter([$carMaxYear, $extMaxYear], fn ($v) => $v !== null));
        $minYear = $minYears !== [] ? min($minYears) : 2000;
        $maxYear = $maxYears !== [] ? max($maxYears) : (int) date('Y') + 1;

        return [
            'brands' => $brands,
            'models' => $models,
            'versions' => $versions,
            'cities' => $cities,
            'bodies' => $bodies,
            'transmissions' => $transmissions,
            'fuels' => $fuels,
            'colors' => $colors,
            'price' => ['min' => (float) $minPrice, 'max' => (float) $maxPrice],
            'year' => ['min' => (int) $minYear, 'max' => (int) $maxYear],
        ];
    }
}
