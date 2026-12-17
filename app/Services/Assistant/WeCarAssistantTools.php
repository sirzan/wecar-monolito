<?php

namespace App\Services\Assistant;

use App\Http\Resources\CarResource;
use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\ExternalListing;
use App\Models\Financiera;
use App\Models\User;
use App\Services\CreditOfferService;
use App\Services\CreditScoringService;
use App\Services\ExternalSearch\ExternalSearchCacheService;
use App\Services\MembershipService;
use App\Services\VehicleSearchQueryParser;
use App\Support\ExternalListingPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class WeCarAssistantTools
{
    public function __construct(
        private readonly ExternalSearchCacheService $externalCache,
        private readonly CreditScoringService $scoring,
        private readonly CreditOfferService $offers,
        private readonly MembershipService $memberships,
        private readonly VehicleSearchQueryParser $queryParser,
    ) {}

    /**
     * Definiciones de herramientas compatibles con OpenAI Chat Completions Function Calling.
     *
     * @return array<int, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_technical_auto_info',
                    'description' => 'Entrega orientación técnica general y segura sobre vehículos. Úsala para preguntas de mantenimiento, motor, transmisión, testigos, inspección de autos usados, híbridos/eléctricos o consumo. No inventa especificaciones exactas de un modelo.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'topic' => [
                                'type' => 'string',
                                'enum' => [
                                    'maintenance',
                                    'engine',
                                    'transmission',
                                    'warning_lights',
                                    'buying_inspection',
                                    'hybrid_electric',
                                    'fuel_economy',
                                    'general',
                                ],
                            ],
                            'question' => ['type' => 'string'],
                            'brand' => ['type' => 'string'],
                            'model' => ['type' => 'string'],
                            'year' => ['type' => 'integer'],
                        ],
                        'required' => ['topic', 'question'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_wecar_info',
                    'description' => 'Consulta información verificada sobre servicios, procesos y navegación de WeCar. Úsala para preguntas generales sobre WeCar que no requieran buscar un vehículo específico.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'topic' => [
                                'type' => 'string',
                                'enum' => [
                                    'services',
                                    'buy',
                                    'sell',
                                    'financing',
                                    'certifications',
                                    'warranty',
                                    'agencies',
                                    'comparison',
                                    'contact',
                                ],
                                'description' => 'Tema específico de WeCar que el usuario quiere conocer.',
                            ],
                        ],
                        'required' => ['topic'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'search_inventory',
                    'description' => 'Busca autos reales disponibles en el catálogo local y en anuncios externos guardados en la base de datos de WeCar. Úsala siempre que el usuario pida buscar, recomendar o explorar autos.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'q' => ['type' => 'string', 'description' => 'Texto libre adicional si no queda cubierto por los demás filtros.'],
                            'brand' => ['type' => 'string', 'description' => 'Marca del auto (ej. toyota, honda, mazda, ford, volkswagen, nissan).'],
                            'model' => ['type' => 'string', 'description' => 'Modelo del auto (ej. Corolla, Civic, CX-5, Fiesta).'],
                            'city' => ['type' => 'string', 'description' => 'Ciudad o estado en México (ej. Monterrey, CDMX, Guadalajara, Querétaro).'],
                            'body' => ['type' => 'string', 'description' => 'Tipo de carrocería (SUV, Sedán, Hatchback, Pickup, Coupé, Van).'],
                            'transmission' => ['type' => 'string', 'description' => 'Transmisión (Automática, Manual, CVT).'],
                            'fuel' => ['type' => 'string', 'description' => 'Combustible (Gasolina, Híbrido, Eléctrico, Diésel).'],
                            'min_price' => ['type' => 'number', 'description' => 'Precio mínimo en MXN.'],
                            'max_price' => ['type' => 'number', 'description' => 'Precio máximo en MXN.'],
                            'min_year' => ['type' => 'integer', 'description' => 'Año mínimo del vehículo.'],
                            'max_year' => ['type' => 'integer', 'description' => 'Año máximo del vehículo.'],
                            'max_km' => ['type' => 'integer', 'description' => 'Kilometraje máximo.'],
                            'sort' => ['type' => 'string', 'enum' => ['recent', 'price-asc', 'price-desc', 'year-desc', 'km-asc']],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_car_details',
                    'description' => 'Obtiene la ficha completa de un auto específico (local o externo) por su slug o id.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'slug' => ['type' => 'string', 'description' => 'Slug o identificador del vehículo.'],
                            'kind' => ['type' => 'string', 'enum' => ['local', 'external'], 'description' => 'Tipo de anuncio si se conoce.'],
                        ],
                        'required' => ['slug'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'simulate_financing',
                    'description' => 'Calcula una simulación o precalificación real de crédito automotriz en MXN usando el motor financiero de WeCar y las financieras activas.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'price' => ['type' => 'number', 'description' => 'Precio del auto en MXN.'],
                            'year' => ['type' => 'integer', 'description' => 'Año del vehículo (ej. 2022).'],
                            'brand' => ['type' => 'string', 'description' => 'Marca del vehículo (ej. Toyota).'],
                            'model' => ['type' => 'string', 'description' => 'Modelo del vehículo (ej. Corolla).'],
                            'condition' => ['type' => 'string', 'enum' => ['new', 'used'], 'description' => 'Condición del auto (new o used).'],
                            'down_payment_pct' => ['type' => 'number', 'description' => 'Porcentaje de enganche (10 a 80).'],
                            'down_payment_amount' => ['type' => 'number', 'description' => 'Monto de enganche en MXN si el usuario dio una cantidad fija en lugar de porcentaje.'],
                            'term_months' => ['type' => 'integer', 'description' => 'Plazo en meses (12, 24, 36, 48, 60 o 72).'],
                            'monthly_income' => ['type' => 'number', 'description' => 'Ingreso mensual neto del solicitante en MXN (opcional).'],
                            'monthly_debts' => ['type' => 'number', 'description' => 'Deudas mensuales actuales en MXN (opcional).'],
                            'bureau' => ['type' => 'string', 'enum' => ['excelente', 'bueno', 'regular', 'sin-historial', 'malo'], 'description' => 'Historial en Buró de Crédito (opcional).'],
                            'employment' => ['type' => 'string', 'enum' => ['fijo', 'honorarios', 'negocio', 'eventual'], 'description' => 'Tipo de empleo (opcional).'],
                            'tenure_years' => ['type' => 'number', 'description' => 'Antigüedad laboral en años (opcional).'],
                            'age' => ['type' => 'integer', 'description' => 'Edad del solicitante (opcional).'],
                        ],
                        'required' => ['price'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_financieras_policies',
                    'description' => 'Consulta las financieras activas en WeCar, sus tasas, enganche mínimo, edad máxima de vehículo permitida y políticas/requisitos.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string', 'description' => 'Nombre o slug parcial de la financiera (ej. BBVA, Santander, Kavak).'],
                            'type' => ['type' => 'string', 'enum' => ['banco', 'financiera_marca', 'autofinanciamiento', 'prendaria', 'fintech']],
                            'vehicle_age' => ['type' => 'integer', 'description' => 'Antigüedad del vehículo en años para filtrar financieras que lo acepten.'],
                            'max_down_payment_pct' => ['type' => 'number', 'description' => 'Enganche máximo disponible del cliente en porcentaje.'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{
     *     modelPayload: array<string, mixed>,
     *     cars?: array<int, array<string, mixed>>,
     *     financing?: array<string, mixed>|null,
     *     catalogUrl?: string|null
     * }
     */
    public function execute(string $name, array $arguments, ?User $user = null): array
    {
        return match ($name) {
            'search_inventory' => $this->searchInventory($arguments),
            'get_car_details' => $this->getCarDetails($arguments),
            'get_technical_auto_info' => $this->getTechnicalAutoInfo($arguments),
            'get_wecar_info' => $this->getWecarInfo($arguments),
            'simulate_financing' => $this->simulateFinancing($arguments, $user),
            'list_financieras_policies' => $this->listFinancierasPolicies($arguments),
            default => [
                'modelPayload' => ['error' => 'Herramienta no soportada.'],
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{modelPayload: array<string, mixed>, cars: array<int, array<string, mixed>>, catalogUrl: string}
     */
    public function searchInventory(array $args): array
    {
        $query = is_string($args['q'] ?? null) ? trim($args['q']) : '';
        $parsed = $query !== '' ? $this->queryParser->parse($query) : [];

        foreach ($parsed as $key => $value) {
            if ($key === 'q' || ! array_key_exists($key, $args) || $args[$key] === null || $args[$key] === '') {
                $args[$key] = $value;
            }
        }

        $filters = $this->normalizeSearchFilters($args);

        $localQuery = Car::query()
            ->published()
            ->with(['brand', 'model', 'version', 'status', 'agency']);

        if (filled($filters['q'] ?? null)) {
            $tokens = array_values(array_filter(
                preg_split('/[\s,]+/u', trim((string) $filters['q'])) ?: [],
                static fn (string $token): bool => mb_strlen($token) >= 2,
            ));

            foreach (array_slice($tokens, 0, 5) as $token) {
                $term = '%'.$token.'%';
                $localQuery->where(function (Builder $query) use ($term, $token) {
                    $query->whereLike('description', $term)
                        ->orWhereLike('city', $term)
                        ->orWhereLike('body', $term)
                        ->orWhereLike('transmission', $term)
                        ->orWhereLike('fuel', $term)
                        ->orWhereHas('brand', fn (Builder $q) => $q->whereLike('name', $term))
                        ->orWhereHas('model', fn (Builder $q) => $q->whereLike('name', $term))
                        ->orWhereHas('version', fn (Builder $q) => $q->whereLike('name', $term));

                    if (preg_match('/^(19|20)\d{2}$/', $token) === 1) {
                        $query->orWhere('year', (int) $token);
                    }
                });
            }
        }

        if (filled($filters['brand'] ?? null)) {
            $localQuery->whereRelation('brand', 'slug', $filters['brand']);
        }
        if (filled($filters['model'] ?? null)) {
            $localQuery->where('model_id', $filters['model']);
        }
        if (filled($filters['city'] ?? null)) {
            $city = (string) $filters['city'];
            $lower = Str::lower(Str::ascii($city));
            $variants = in_array($lower, ['cdmx', 'ciudad de mexico', 'distrito federal'], true)
                ? ['CDMX', 'Ciudad de México', 'Ciudad de Mexico', 'Distrito Federal']
                : [$city];

            $localQuery->where(function (Builder $q) use ($variants) {
                foreach ($variants as $variant) {
                    $q->orWhereLike('city', '%'.$variant.'%');
                }
            });
        }
        if (filled($filters['body'] ?? null)) {
            $localQuery->whereLike('body', '%'.$filters['body'].'%');
        }
        if (filled($filters['transmission'] ?? null)) {
            $localQuery->whereLike('transmission', '%'.$filters['transmission'].'%');
        }
        if (filled($filters['fuel'] ?? null)) {
            $localQuery->whereLike('fuel', '%'.$filters['fuel'].'%');
        }
        if (isset($filters['min_price'])) {
            $localQuery->where('price', '>=', (float) $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $localQuery->where('price', '<=', (float) $filters['max_price']);
        }
        if (isset($filters['min_year'])) {
            $localQuery->where('year', '>=', (int) $filters['min_year']);
        }
        if (isset($filters['max_year'])) {
            $localQuery->where('year', '<=', (int) $filters['max_year']);
        }
        if (isset($filters['max_km'])) {
            $localQuery->where('km', '<=', (int) $filters['max_km']);
        }

        match ($filters['sort'] ?? 'recent') {
            'price-asc' => $localQuery->orderBy('price'),
            'price-desc' => $localQuery->orderByDesc('price'),
            'year-desc' => $localQuery->orderByDesc('year'),
            'km-asc' => $localQuery->orderBy('km'),
            default => $localQuery->orderByDesc('published_at')->orderByDesc('created_at'),
        };

        $localTotal = (clone $localQuery)->count();
        $localCars = $localQuery->limit(6)->get()->map(fn (Car $car) => $this->formatLocalCar($car))->all();

        $externalResult = $this->externalCache->searchListings($filters, 6, 0, true);
        $externalTotal = $externalResult['total'];
        $externalCars = array_map(fn (array $car) => $this->formatExternalCar($car), $externalResult['results']);

        $cards = $this->interleaveCards($localCars, $externalCars, 6);
        $catalogUrl = $this->buildCatalogUrl($filters);

        return [
            'cars' => $cards,
            'catalogUrl' => $catalogUrl,
            'modelPayload' => [
                'local_total' => $localTotal,
                'external_total' => $externalTotal,
                'combined_total' => $localTotal + $externalTotal,
                'catalog_url' => $catalogUrl,
                'results' => array_map(fn (array $card) => [
                    'kind' => $card['kind'],
                    'slug' => $card['slug'],
                    'title' => $card['title'],
                    'brand' => $card['brand'],
                    'model' => $card['model'],
                    'year' => $card['year'],
                    'price' => $card['price'],
                    'km' => $card['km'],
                    'location' => $card['location'],
                    'platform' => $card['platformName'],
                    'url' => $card['url'],
                ], $cards),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function parseSearchQuery(string $text): array
    {
        return $this->queryParser->parse($text);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{modelPayload: array<string, mixed>, cars?: array<int, array<string, mixed>>}
     */
    public function getCarDetails(array $args): array
    {
        $slug = trim((string) ($args['slug'] ?? ''));
        $kind = is_string($args['kind'] ?? null) ? $args['kind'] : null;

        if ($slug === '') {
            return ['modelPayload' => ['found' => false, 'message' => 'Slug no proporcionado.']];
        }

        if ($kind !== 'external') {
            $local = Car::query()
                ->published()
                ->with(['brand', 'model', 'version', 'status', 'agency'])
                ->where('slug', $slug)
                ->when(Str::isUuid($slug), fn (Builder $q) => $q->orWhere('id', $slug))
                ->first();

            if ($local !== null) {
                $card = $this->formatLocalCar($local);

                return [
                    'cars' => [$card],
                    'modelPayload' => [
                        'found' => true,
                        'kind' => 'local',
                        'title' => $card['title'],
                        'brand' => $local->brand?->name,
                        'model' => $local->model?->name,
                        'version' => $local->version?->name,
                        'year' => (int) $local->year,
                        'price' => (float) $local->price,
                        'km' => $local->km,
                        'city' => $local->city,
                        'transmission' => $local->transmission,
                        'fuel' => $local->fuel,
                        'body' => $local->body,
                        'color' => $local->color,
                        'accepts_trade' => (bool) $local->accepts_trade,
                        'agency' => $local->agency?->name,
                        'description' => Str::limit(strip_tags((string) $local->description), 400),
                        'url' => $card['url'],
                    ],
                ];
            }
        }

        $external = ExternalListing::query()
            ->where('slug', $slug)
            ->orWhere('external_id', $slug)
            ->first();

        if ($external?->isStale()) {
            return ['modelPayload' => [
                'found' => false,
                'message' => 'El anuncio externo ya no tiene una actualización reciente en la base de datos.',
            ]];
        }

        if ($external !== null) {
            $presented = ExternalListingPresenter::car($external);
            $cardData = ExternalListingPresenter::card($external);
            $card = $this->formatExternalCar($cardData, $presented);

            return [
                'cars' => [$card],
                'modelPayload' => [
                    'found' => true,
                    'kind' => 'external',
                    'title' => $presented['title'],
                    'brand' => $presented['brand'],
                    'model' => $presented['model'],
                    'version' => $presented['version'],
                    'year' => $presented['year'],
                    'price' => $presented['price'],
                    'km' => $presented['km'],
                    'location' => $presented['city'],
                    'platform' => $card['platformName'],
                    'description' => Str::limit((string) ($presented['description'] ?? ''), 350),
                    'url' => $card['url'],
                ],
            ];
        }

        return ['modelPayload' => ['found' => false, 'message' => 'No se encontró ese vehículo en el inventario activo.']];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{modelPayload: array<string, mixed>}
     */
    public function getWecarInfo(array $args): array
    {
        $topic = is_string($args['topic'] ?? null) ? $args['topic'] : 'services';

        $topics = [
            'services' => [
                'title' => 'Servicios de WeCar',
                'summary' => 'WeCar permite explorar, comprar y vender autos, consultar opciones de financiamiento, comparar vehículos y solicitar servicios de certificación y garantía.',
                'links' => [
                    ['label' => 'Comprar autos', 'url' => route('comprar')],
                    ['label' => 'Vender un auto', 'url' => route('vende')],
                    ['label' => 'Financiamiento', 'url' => route('credito')],
                    ['label' => 'Certificaciones', 'url' => route('certificaciones')],
                    ['label' => 'Garantía', 'url' => route('garantia')],
                ],
            ],
            'buy' => [
                'title' => 'Comprar un auto en WeCar',
                'summary' => 'Puedes buscar autos publicados en WeCar y anuncios disponibles de otras plataformas desde el catálogo. Usa filtros de marca, modelo, año, precio, ciudad y características.',
                'links' => [
                    ['label' => 'Abrir catálogo', 'url' => route('comprar')],
                ],
            ],
            'sell' => [
                'title' => 'Vender un auto en WeCar',
                'summary' => 'Puedes publicar un auto proporcionando sus datos, fotografías y medios de contacto. El catálogo muestra la publicación cuando cumple las condiciones de publicación correspondientes.',
                'links' => [
                    ['label' => 'Publicar un auto', 'url' => route('vende')],
                ],
            ],
            'financing' => [
                'title' => 'Financiamiento automotriz',
                'summary' => 'WeCar permite simular mensualidades, enganche y plazo, y consultar opciones de financieras activas. Las simulaciones son referenciales hasta que una financiera revise la solicitud.',
                'links' => [
                    ['label' => 'Simular financiamiento', 'url' => route('credito')],
                ],
            ],
            'certifications' => [
                'title' => 'Certificaciones WeCar',
                'summary' => 'Puedes solicitar una certificación para revisar aspectos mecánicos y legales de un vehículo y agendar una cita conforme a la disponibilidad publicada.',
                'links' => [
                    ['label' => 'Ver certificaciones', 'url' => route('certificaciones')],
                ],
            ],
            'warranty' => [
                'title' => 'Garantía WeCar',
                'summary' => 'WeCar ofrece un cotizador de garantía para consultar el costo estimado y la vigencia de una cotización con los datos del vehículo.',
                'links' => [
                    ['label' => 'Cotizar garantía', 'url' => route('garantia')],
                ],
            ],
            'agencies' => [
                'title' => 'Agencias en WeCar',
                'summary' => 'Las agencias pueden administrar inventario, equipo, leads y facturación. Sus autos publicados aparecen dentro del catálogo y sus perfiles públicos tienen una página propia.',
                'links' => [
                    ['label' => 'Explorar catálogo', 'url' => route('comprar')],
                ],
            ],
            'comparison' => [
                'title' => 'Comparador de vehículos',
                'summary' => 'Puedes seleccionar hasta tres vehículos del catálogo, incluyendo vehículos externos disponibles, y compararlos por precio, año, kilometraje y características disponibles.',
                'links' => [
                    ['label' => 'Abrir comparador', 'url' => route('comparar')],
                ],
            ],
            'contact' => [
                'title' => 'Contacto WeCar',
                'summary' => 'Puedes comunicarte con WeCar desde la página de contacto para solicitar ayuda sobre publicaciones, compras, financiamiento, certificaciones o garantía.',
                'links' => [
                    ['label' => 'Contactar a WeCar', 'url' => route('contacto')],
                ],
            ],
        ];

        $data = $topics[$topic] ?? $topics['services'];

        return [
            'modelPayload' => [
                'verified' => true,
                'topic' => array_key_exists($topic, $topics) ? $topic : 'services',
                ...$data,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{modelPayload: array<string, mixed>}
     */
    public function getTechnicalAutoInfo(array $args): array
    {
        $topic = is_string($args['topic'] ?? null) ? $args['topic'] : 'general';

        $topics = [
            'maintenance' => [
                'title' => 'Mantenimiento preventivo',
                'summary' => 'El mantenimiento preventivo reduce fallas y ayuda a conservar el valor del auto.',
                'guidance' => [
                    'Consulta el manual y respeta sus intervalos de servicio.',
                    'Revisa aceite, filtros, líquidos, frenos, llantas, batería y suspensión.',
                    'Registra servicios y conserva facturas para demostrar el cuidado del vehículo.',
                ],
            ],
            'engine' => [
                'title' => 'Motor',
                'summary' => 'El estado del motor debe evaluarse con el auto frío y caliente, no solo por su apariencia.',
                'guidance' => [
                    'Busca arranque fácil, ralentí estable, humo anormal, fugas y ruidos metálicos.',
                    'Revisa temperatura, testigos y posibles rastros de mezcla de aceite y refrigerante.',
                    'Una inspección profesional y un escaneo son recomendables antes de comprar un usado.',
                ],
            ],
            'transmission' => [
                'title' => 'Transmisión',
                'summary' => 'Cada transmisión tiene sensaciones y mantenimiento distintos; una prueba de manejo es esencial.',
                'guidance' => [
                    'Una automática debe hacer cambios suaves, sin golpes ni retrasos excesivos.',
                    'Una CVT puede sentirse diferente, pero no debe presentar tirones, zumbidos anormales o pérdida de respuesta.',
                    'En una manual revisa embrague, cambios, ruido y punto de acoplamiento.',
                ],
            ],
            'warning_lights' => [
                'title' => 'Testigos del tablero',
                'summary' => 'Un testigo encendido debe interpretarse junto con los síntomas del vehículo y su manual.',
                'guidance' => [
                    'Si aparece aceite, temperatura, frenos o una alerta roja, detén el auto en un lugar seguro y solicita asistencia.',
                    'Check engine puede tener causas menores o graves; requiere un escaneo para conocer el código.',
                    'No borres códigos ni desconectes la batería antes de diagnosticar el problema.',
                ],
            ],
            'buying_inspection' => [
                'title' => 'Revisión antes de comprar un usado',
                'summary' => 'Una revisión documental, mecánica y legal ayuda a reducir riesgos antes de pagar.',
                'guidance' => [
                    'Confirma NIV/VIN, factura, historial, adeudos, placas y coincidencia de documentos.',
                    'Haz una prueba de manejo con arranque en frío y revisa motor, transmisión, frenos, suspensión y llantas.',
                    'Solicita un escaneo y una inspección independiente; la certificación de WeCar puede complementar este proceso.',
                ],
            ],
            'hybrid_electric' => [
                'title' => 'Vehículos híbridos y eléctricos',
                'summary' => 'Además del estado general, importa la salud de la batería de tracción y el sistema de carga.',
                'guidance' => [
                    'Verifica autonomía, historial de carga, garantías y reportes de batería.',
                    'Revisa cable, cargador, conectores y alertas del sistema híbrido o eléctrico.',
                    'No manipules componentes de alto voltaje; cualquier diagnóstico debe hacerlo personal especializado.',
                ],
            ],
            'fuel_economy' => [
                'title' => 'Consumo de combustible',
                'summary' => 'El consumo real depende de tráfico, carga, estilo de manejo, llantas, mantenimiento y clima.',
                'guidance' => [
                    'Compara consumos bajo condiciones similares y no solo la cifra de ficha técnica.',
                    'Presión correcta de llantas, afinación y aceleraciones suaves ayudan al rendimiento.',
                    'Si el consumo empeora de forma repentina, revisa fugas, sensores, frenos y códigos de diagnóstico.',
                ],
            ],
            'general' => [
                'title' => 'Orientación técnica automotriz',
                'summary' => 'Puedo orientarte con mantenimiento, compra de usados, motores, transmisiones, testigos, consumo y tecnología híbrida o eléctrica.',
                'guidance' => [
                    'Para una recomendación específica necesito marca, modelo, año y el síntoma o uso que te preocupa.',
                    'La orientación técnica general no sustituye un diagnóstico profesional.',
                ],
            ],
        ];

        $data = $topics[$topic] ?? $topics['general'];

        return [
            'modelPayload' => [
                'verified' => false,
                'scope' => 'orientacion_tecnica_general',
                'topic' => array_key_exists($topic, $topics) ? $topic : 'general',
                'vehicle' => array_filter([
                    'brand' => $args['brand'] ?? null,
                    'model' => $args['model'] ?? null,
                    'year' => $args['year'] ?? null,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''),
                'question' => is_string($args['question'] ?? null) ? Str::limit($args['question'], 300) : '',
                ...$data,
                'disclaimer' => 'Información general; para fallas, seguridad o especificaciones exactas consulta el manual y un técnico certificado.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{modelPayload: array<string, mixed>, financing: array<string, mixed>|null}
     */
    public function simulateFinancing(array $args, ?User $user = null): array
    {
        if (! isset($args['price']) || ! is_numeric($args['price']) || (float) $args['price'] <= 0) {
            return [
                'financing' => null,
                'modelPayload' => [
                    'ready' => false,
                    'needsInput' => ['price'],
                    'message' => 'Necesito el precio del vehículo para calcular una simulación.',
                ],
            ];
        }

        $price = max(50000.0, (float) $args['price']);
        $year = isset($args['year']) && is_numeric($args['year']) ? (int) $args['year'] : ((int) date('Y') - 3);
        $brand = is_string($args['brand'] ?? null) ? trim($args['brand']) : '';
        $model = is_string($args['model'] ?? null) ? trim($args['model']) : '';
        $condition = in_array($args['condition'] ?? null, ['new', 'used'], true) ? (string) $args['condition'] : 'used';
        $termMonths = max(12, min(72, (int) ($args['term_months'] ?? 48)));

        if (isset($args['down_payment_amount']) && is_numeric($args['down_payment_amount']) && (float) $args['down_payment_amount'] > 0) {
            $downPayment = min($price * 0.85, max($price * 0.1, (float) $args['down_payment_amount']));
            $downPaymentPct = (int) round(($downPayment / $price) * 100);
        } else {
            $downPaymentPct = max(10, min(80, (int) round((float) ($args['down_payment_pct'] ?? 20))));
            $downPayment = round(($price * $downPaymentPct) / 100);
        }

        $hasUserProfile = isset($args['monthly_income']) || isset($args['bureau']) || isset($args['age']);
        $income = isset($args['monthly_income']) && is_numeric($args['monthly_income']) && (float) $args['monthly_income'] > 0
            ? (float) $args['monthly_income']
            : max(35000.0, round($price * 0.12));
        $debts = isset($args['monthly_debts']) && is_numeric($args['monthly_debts']) ? max(0.0, (float) $args['monthly_debts']) : 0.0;
        $bureau = in_array($args['bureau'] ?? null, ['excelente', 'bueno', 'regular', 'sin-historial', 'malo'], true)
            ? (string) $args['bureau']
            : 'bueno';
        $employment = in_array($args['employment'] ?? null, ['fijo', 'honorarios', 'negocio', 'eventual'], true)
            ? (string) $args['employment']
            : 'fijo';
        $tenure = isset($args['tenure_years']) && is_numeric($args['tenure_years']) ? max(0.0, (float) $args['tenure_years']) : 3.0;
        $age = isset($args['age']) && is_numeric($args['age']) ? max(18, min(90, (int) $args['age'])) : 32;

        $input = [
            'ingreso' => $income,
            'edad' => $age,
            'antiguedad' => $tenure,
            'empleo' => $employment,
            'historial' => $bureau,
            'deudas' => $debts,
            'precio' => $price,
            'enganche' => $downPayment,
            'plazo' => $termMonths,
            'car_year' => $year,
            'brand' => $brand,
            'vehicle_condition' => $condition,
        ];

        $financieras = Financiera::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->get();

        $scoring = $this->scoring->calculate($input);
        $risk = $this->scoring->riskLevel($scoring['score'], $scoring['dti']);
        $hasMembership = $user !== null && $this->memberships->isSubscribed($user);

        $allOffers = collect($this->offers->generate($input, $scoring['score'], $financieras, $hasMembership))
            ->reject(fn (array $offer) => ($offer['tipo'] ?? null) === 'prendaria')
            ->values();

        $eligibleOffers = $allOffers->filter(fn (array $offer) => (bool) $offer['elegible'])->values();
        $topOffers = ($eligibleOffers->isNotEmpty() ? $eligibleOffers : $allOffers)->take(4)->map(fn (array $offer) => [
            'nombre' => $offer['nombre'],
            'tipo' => $offer['tipo'],
            'elegible' => (bool) $offer['elegible'],
            'mensualidad' => round((float) $offer['mensualidad']),
            'tasa' => (float) $offer['tasa'],
            'cat' => (float) $offer['cat'],
            'plazoEfectivo' => (int) $offer['plazo_efectivo'],
            'probabilidadAprobacion' => (int) $offer['aprobacion'],
            'motivo' => $offer['motivo'],
            'politicasUrl' => $offer['politicas_url'] ?? null,
            'politicasResumen' => filled($offer['politicas_resumen'] ?? null)
                ? Str::limit((string) $offer['politicas_resumen'], 260, '…')
                : null,
        ])->values()->all();

        $financedAmount = max(0, round($price - $downPayment));
        $serviceFee = round($financedAmount * 0.025);
        $creditQuery = array_filter([
            'precio' => (string) round($price),
            'year' => (string) $year,
            'brand' => $brand !== '' ? $brand : null,
            'model' => $model !== '' ? $model : null,
        ]);
        $creditUrl = '/credito'.($creditQuery !== [] ? '?'.http_build_query($creditQuery) : '');

        $financing = [
            'vehicleLabel' => trim(implode(' ', array_filter([$brand, $model, $year]))) ?: 'Vehículo cotizado',
            'price' => round($price),
            'downPayment' => round($downPayment),
            'downPaymentPct' => $downPaymentPct,
            'financedAmount' => $financedAmount,
            'termMonths' => $termMonths,
            'serviceFee' => $serviceFee,
            'estimatedMonthly' => $topOffers[0]['mensualidad'] ?? round($this->scoring->monthlyPayment($financedAmount, 12.5, $termMonths)),
            'score' => $scoring['score'],
            'riskLevel' => $risk,
            'isEstimate' => ! $hasUserProfile,
            'eligibleCount' => $eligibleOffers->count(),
            'totalFinancieras' => $allOffers->count(),
            'creditUrl' => $creditUrl,
            'topOffers' => $topOffers,
        ];

        return [
            'financing' => $financing,
            'modelPayload' => $financing,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{modelPayload: array<string, mixed>}
     */
    public function listFinancierasPolicies(array $args): array
    {
        $query = Financiera::query()->where('activo', true);

        if (filled($args['name'] ?? null)) {
            $needle = trim((string) $args['name']);
            $query->where(function (Builder $q) use ($needle) {
                $q->whereLike('nombre', '%'.$needle.'%')
                    ->orWhereLike('slug', '%'.Str::slug($needle).'%');
            });
        }

        if (filled($args['type'] ?? null)) {
            $query->where('tipo', (string) $args['type']);
        }

        if (isset($args['vehicle_age']) && is_numeric($args['vehicle_age'])) {
            $age = (int) $args['vehicle_age'];
            $query->where(function (Builder $q) use ($age) {
                $q->whereNull('max_vehicle_age')->orWhere('max_vehicle_age', '>=', $age);
            });
        }

        if (isset($args['max_down_payment_pct']) && is_numeric($args['max_down_payment_pct'])) {
            $pct = (float) $args['max_down_payment_pct'];
            $query->where(function (Builder $q) use ($pct) {
                $q->whereNull('enganche_pct')->orWhere('enganche_pct', '<=', $pct);
            });
        }

        $rows = $query->orderByDesc('destacado')->orderBy('orden')->limit(10)->get();

        return [
            'modelPayload' => [
                'count' => $rows->count(),
                'financieras' => $rows->map(fn (Financiera $item) => [
                    'nombre' => $item->nombre,
                    'tipo' => $item->tipo,
                    'tasa_min' => $item->tasa_min,
                    'tasa_max' => $item->tasa_max,
                    'cat_min' => $item->cat_min,
                    'cat_max' => $item->cat_max,
                    'enganche_pct' => $item->enganche_pct,
                    'plazo_max' => $item->plazo_max,
                    'score_min' => $item->score_min,
                    'max_vehicle_age' => $item->max_vehicle_age,
                    'vehicle_condition' => $item->vehicle_condition,
                    'brand_scope' => $item->brand_scope,
                    'requires_membership' => (bool) $item->requires_membership,
                    'aplica_para' => $item->aplica_para,
                    'notas' => $item->notas,
                    'politicas_url' => $item->politicas_url,
                    'politicas_resumen' => filled($item->politicas_resumen)
                        ? Str::limit((string) $item->politicas_resumen, 400, '…')
                        : null,
                ])->all(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function normalizeSearchFilters(array $args): array
    {
        $filters = [];

        if (filled($args['brand'] ?? null)) {
            $brandInput = trim((string) $args['brand']);
            $brandSlug = Str::slug($brandInput);
            $brand = CarBrand::query()
                ->where('slug', $brandSlug)
                ->orWhereRaw('lower(name) = ?', [mb_strtolower($brandInput)])
                ->first(['id', 'slug']);

            $filters['brand'] = $brand?->slug ?? $brandSlug;

            if (filled($args['model'] ?? null) && $brand !== null) {
                $modelInput = trim((string) $args['model']);

                if (Str::isUuid($modelInput)) {
                    $modelRow = CarModel::query()
                        ->whereKey($modelInput)
                        ->where('brand_id', $brand->getKey())
                        ->first(['id']);
                } else {
                    $modelRow = CarModel::query()
                        ->where('brand_id', $brand->getKey())
                        ->where(function (Builder $q) use ($modelInput) {
                            $q->where('slug', Str::slug($modelInput))
                                ->orWhereRaw('lower(name) = ?', [mb_strtolower($modelInput)])
                                ->orWhereLike('name', '%'.$modelInput.'%');
                        })
                        ->first(['id']);
                }

                if ($modelRow !== null) {
                    $filters['model'] = (string) $modelRow->getKey();
                } else {
                    $filters['q'] = trim((($args['q'] ?? '').' '.$modelInput));
                }
            }
        } elseif (filled($args['model'] ?? null)) {
            $filters['q'] = trim((($args['q'] ?? '').' '.(string) $args['model']));
        }

        foreach (['q', 'city', 'body', 'transmission', 'fuel', 'sort'] as $key) {
            if (! isset($filters[$key]) && filled($args[$key] ?? null)) {
                $filters[$key] = trim((string) $args[$key]);
            }
        }

        foreach (['min_price', 'max_price', 'min_year', 'max_year', 'max_km'] as $numKey) {
            if (isset($args[$numKey]) && is_numeric($args[$numKey]) && (float) $args[$numKey] > 0) {
                $filters[$numKey] = (string) round((float) $args[$numKey]);
            }
        }

        return $filters;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLocalCar(Car $car): array
    {
        $resolved = (new CarResource($car))->resolve();

        return [
            'kind' => 'local',
            'id' => (string) $car->getKey(),
            'slug' => (string) $car->slug,
            'title' => (string) ($resolved['title'] ?? trim(implode(' ', array_filter([$car->brand?->name, $car->model?->name, $car->year])))),
            'brand' => $car->brand?->name,
            'model' => $car->model?->name,
            'version' => $car->version?->name,
            'year' => (int) $car->year,
            'price' => (float) $car->price,
            'km' => $car->km !== null ? (int) $car->km : null,
            'location' => $car->city ?: $car->state,
            'image' => $resolved['image'] ?? null,
            'gallery' => $resolved['gallery'] ?? [],
            'body' => $car->body,
            'transmission' => $car->transmission,
            'fuel' => $car->fuel,
            'platformName' => 'WeCar',
            'platformColor' => '#FF5A1F',
            'platformInitials' => 'WC',
            'url' => route('autos.show', $car->slug),
        ];
    }

    /**
     * @param  array<string, mixed>  $car
     * @param  array<string, mixed>|null  $presented
     * @return array<string, mixed>
     */
    private function formatExternalCar(array $car, ?array $presented = null): array
    {
        return [
            'kind' => 'external',
            'id' => (string) ($car['id'] ?? ''),
            'slug' => (string) ($car['slug'] ?? $car['id'] ?? ''),
            'title' => (string) ($car['title'] ?? 'Vehículo externo'),
            'brand' => $presented['brand'] ?? $car['brand'] ?? null,
            'model' => $presented['model'] ?? $car['model'] ?? null,
            'version' => $presented['version'] ?? null,
            'year' => isset($car['year']) && is_numeric($car['year']) ? (int) $car['year'] : null,
            'price' => isset($car['price']) && is_numeric($car['price']) ? (float) $car['price'] : null,
            'km' => isset($car['km']) && is_numeric($car['km']) ? (int) $car['km'] : null,
            'location' => is_string($car['location'] ?? null) ? $car['location'] : null,
            'image' => is_string($car['imageUrl'] ?? null) ? $car['imageUrl'] : null,
            'gallery' => is_array($car['gallery'] ?? null) ? $car['gallery'] : [],
            'body' => $car['body'] ?? null,
            'transmission' => $car['transmission'] ?? null,
            'fuel' => $car['fuel'] ?? null,
            'platformName' => (string) ($car['platformName'] ?? 'Otra plataforma'),
            'platformColor' => (string) ($car['platformColor'] ?? '#0f1729'),
            'platformInitials' => (string) ($car['platformInitials'] ?? 'EX'),
            'url' => (string) ($car['url'] ?? route('external.detail', $car['slug'] ?? $car['id'])),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $locals
     * @param  array<int, array<string, mixed>>  $externals
     * @return array<int, array<string, mixed>>
     */
    private function interleaveCards(array $locals, array $externals, int $limit): array
    {
        $combined = [];
        $li = 0;
        $ei = 0;

        while (count($combined) < $limit && ($li < count($locals) || $ei < count($externals))) {
            if ($li < count($locals)) {
                $combined[] = $locals[$li++];
            }

            if (count($combined) < $limit && $ei < count($externals)) {
                $combined[] = $externals[$ei++];
            }
        }

        return $combined;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function buildCatalogUrl(array $filters): string
    {
        $allowed = ['q', 'brand', 'model', 'city', 'body', 'transmission', 'fuel', 'min_price', 'max_price', 'min_year', 'max_year', 'max_km', 'sort'];
        $query = [];

        foreach ($allowed as $key) {
            if (filled($filters[$key] ?? null)) {
                $query[$key] = (string) $filters[$key];
            }
        }

        return '/comprar'.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
