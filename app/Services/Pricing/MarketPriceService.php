<?php

namespace App\Services\Pricing;

use App\Models\Car;
use App\Models\CarModel;
use App\Models\ExternalListing;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MarketPriceService
{
    private const MIN_SANE_PRICE = 35_000;

    private const MAX_SANE_PRICE = 15_000_000;

    private const SUCCESS_TTL_HOURS = 12;

    private const EMPTY_TTL_MINUTES = 5;

    private const ERROR_TTL_MINUTES = 1;

    private const EXPECTED_KM_PER_YEAR = 15_000;

    private const TIMEOUT_SECONDS = 30;

    /**
     * @return array<string, mixed>
     */
    public function suggest(
        CarModel $model,
        int $year,
        ?string $versionName = null,
        ?int $km = null,
        bool $forceRefresh = false,
    ): array {
        $cleanVersion = $this->cleanVersion($versionName);
        $key = $this->cacheKey($model, $year, $cleanVersion);

        if (! $forceRefresh) {
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return [
                    ...$this->applyMileageAdjustment($cached, $km, $year),
                    'cached' => true,
                ];
            }
        }

        $lock = null;
        $acquired = false;

        try {
            $lock = Cache::lock('market-price:lock:'.$key, 55);
            $acquired = $lock->get();

            if (! $acquired && ! $forceRefresh) {
                usleep(300_000);
                $cached = Cache::get($key);

                if (is_array($cached)) {
                    return [
                        ...$this->applyMileageAdjustment($cached, $km, $year),
                        'cached' => true,
                    ];
                }
            }
        } catch (\Throwable) {
            $acquired = false;
        }

        try {
            $result = $this->fetch($model, $year, $cleanVersion);
            Cache::put($key, $result, $this->ttlFor($result));

            return [
                ...$this->applyMileageAdjustment($result, $km, $year),
                'cached' => false,
            ];
        } finally {
            if ($lock && $acquired) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                    // El lock pudo expirar.
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(CarModel $model, int $year, string $version): array
    {
        $apiKey = (string) config('services.firecrawl.key');

        if ($apiKey === '') {
            return $this->empty('FIRECRAWL_API_KEY no configurada');
        }

        $model->loadMissing('brand');

        $brand = trim((string) ($model->brand?->name ?? ''));
        $modelName = trim((string) $model->name);

        $anchor = $this->marketAnchor($model, $year);

        try {
            $primaryResult = $this->searchAndAggregate($apiKey, $brand, $modelName, $version, $year, $anchor);

            if (($primaryResult['samples'] ?? 0) > 0 || $version === '') {
                return $primaryResult;
            }

            // Fallback automático sin versión cuando el nombre de versión del catálogo es demasiado específico.
            $fallbackResult = $this->searchAndAggregate($apiKey, $brand, $modelName, '', $year, $anchor);

            if (($fallbackResult['samples'] ?? 0) > 0) {
                $fallbackResult['match_level'] = 'model';

                return $fallbackResult;
            }

            return $primaryResult;
        } catch (\Throwable $exception) {
            Log::warning('Firecrawl market price request error', [
                'model' => $modelName,
                'year' => $year,
                'error' => $exception->getMessage(),
            ]);

            return $this->empty('Error al consultar precios');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function searchAndAggregate(
        string $apiKey,
        string $brand,
        string $modelName,
        string $version,
        int $year,
        ?int $anchor = null,
    ): array {
        $query = trim(implode(' ', array_filter([
            $brand,
            $modelName,
            $version,
            (string) $year,
            'Libro Azul Guía EBC precio México pesos',
        ])));

        $response = Http::withToken($apiKey)
            ->connectTimeout(8)
            ->timeout(self::TIMEOUT_SECONDS)
            ->post('https://api.firecrawl.dev/v2/search', $this->firecrawlPayload(
                $query,
                5,
                $brand,
                $modelName,
                $version,
                $year,
            ));

        $results = $this->extractSearchResults($response, 'libro_azul', $modelName, $year);

        if ($results === null) {
            return $this->empty('No se pudo consultar Libro Azul en este momento.');
        }

        return $this->aggregate(
            $results,
            $brand,
            $modelName,
            $version,
            $year,
            $anchor,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function firecrawlPayload(
        string $query,
        int $limit,
        string $brand,
        string $modelName,
        string $version,
        int $year,
    ): array {
        $carLabel = trim(implode(' ', array_filter([$brand, $modelName, $version, (string) $year])));
        $minFloor = number_format($this->minSanePriceForYear($year), 0, '.', ',');

        return [
            'query' => $query,
            'limit' => $limit,
            'includeDomains' => ['libroazul.com', 'libroazul.com.mx'],
            'country' => 'MX',
            'location' => 'Mexico',
            'scrapeOptions' => [
                'onlyMainContent' => true,
                'formats' => [
                    [
                        'type' => 'json',
                        'prompt' => implode(' ', [
                            "Estoy buscando el precio de mercado en México para el auto usado/seminuevo {$carLabel} (año {$year}).",
                            'Extrae únicamente precios de CONTADO de autos USADOS/SEMINUEVOS del modelo y año exactos en pesos mexicanos (MXN) como números enteros sin símbolos ni separadores.',
                            "PROHIBIDO extraer precios de autos nuevos 0 km, precios de lista de agencia, otros años, otros modelos, enganches, mensualidades, bonos, seguros o montos menores a \${$minFloor} MXN.",
                            'PROHIBIDO extraer precios en dólares (USD/US$), pesos colombianos (COP), chilenos (CLP) o argentinos (ARS); si la página no está en MXN marca moneda como "USD" u "OTRA".',
                            'Si la página no muestra una valuación explícita para este modelo y año exactos, deja todos los campos de precio en null y valuaciones en [].',
                            'Rellena marca, modelo, anio, precio_minimo, precio_sugerido y precio_maximo (y precio_compra / precio_venta si es Libro Azul o Guía EBC).',
                            'Si la página contiene varias unidades o versiones, inclúyelas también en valuaciones[].',
                        ]),
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'marca' => ['type' => ['string', 'null']],
                                'modelo' => ['type' => ['string', 'null']],
                                'anio' => ['type' => ['integer', 'null']],
                                'moneda' => ['type' => ['string', 'null'], 'enum' => ['MXN', 'USD', 'OTRA', null]],
                                'es_libro_azul' => ['type' => ['boolean', 'null']],
                                'tipo_registro' => ['type' => ['string', 'null'], 'enum' => ['libro_azul', 'guia_precios', 'seminuevo_venta', 'auto_nuevo', 'financiamiento', null]],
                                'precio_minimo' => ['type' => ['number', 'null']],
                                'precio_sugerido' => ['type' => ['number', 'null']],
                                'precio_maximo' => ['type' => ['number', 'null']],
                                'precio_compra' => ['type' => ['number', 'null']],
                                'precio_venta' => ['type' => ['number', 'null']],
                                'valuaciones' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'marca' => ['type' => ['string', 'null']],
                                            'modelo' => ['type' => ['string', 'null']],
                                            'anio' => ['type' => ['integer', 'null']],
                                            'version' => ['type' => ['string', 'null']],
                                            'moneda' => ['type' => 'string', 'enum' => ['MXN', 'USD', 'OTRA']],
                                            'tipo_registro' => ['type' => 'string', 'enum' => ['libro_azul', 'guia_precios', 'seminuevo_venta', 'auto_nuevo', 'financiamiento']],
                                            'precio_compra' => ['type' => ['number', 'null']],
                                            'precio_venta' => ['type' => ['number', 'null']],
                                            'precio_sugerido' => ['type' => ['number', 'null']],
                                            'precio_minimo' => ['type' => ['number', 'null']],
                                            'precio_maximo' => ['type' => ['number', 'null']],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    ['type' => 'markdown'],
                ],
            ],
        ];
    }

    /**
     * @return array<int, mixed>|null
     */
    private function extractSearchResults(mixed $response, string $channel, string $modelName, int $year): ?array
    {
        if (! $response instanceof Response) {
            Log::warning('Firecrawl market price pool exception', [
                'channel' => $channel,
                'model' => $modelName,
                'year' => $year,
                'error' => $response instanceof \Throwable ? $response->getMessage() : 'Respuesta inválida',
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Firecrawl market price request failed', [
                'channel' => $channel,
                'status' => $response->status(),
                'model' => $modelName,
                'year' => $year,
            ]);

            return null;
        }

        $json = $response->json();
        $results = $json['data']['web'] ?? $json['web'] ?? $json['data'] ?? $json['results'] ?? [];

        return is_array($results) ? $results : [];
    }

    /**
     * @param  array<int, mixed>  $results
     * @return array<string, mixed>
     */
    private function aggregate(
        array $results,
        string $brand,
        string $modelName,
        string $version,
        int $year,
        ?int $anchor = null,
    ): array {
        $items = $this->collectItems($results, 'libro_azul', $brand, $modelName, $version, $year);

        if ($items === []) {
            $items = $this->collectFromMarkdownFallback($results, 'libro_azul', $brand, $modelName, $version, $year);
        }

        $libroAzulPool = array_values(array_filter(
            $items,
            fn (array $item) => ($item['record_type'] ?? '') === 'libro_azul',
        ));

        if ($libroAzulPool === []) {
            return $this->empty('Libro Azul no tiene una valuación para este vehículo.');
        }

        return $this->summarize($libroAzulPool, [], 'libro_azul', $version, $year, $anchor);
    }

    /**
     * @param  array<int, mixed>  $results
     * @return array<int, array<string, mixed>>
     */
    private function collectItems(
        array $results,
        string $channel,
        string $brand,
        string $modelName,
        string $version,
        int $year,
    ): array {
        $items = [];

        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }

            $sourceUrl = (string) ($result['url'] ?? data_get($result, 'metadata.sourceURL') ?? '');

            if (! $this->isAllowedMexicanUrl($sourceUrl)) {
                continue;
            }

            $extracted = $result['json'] ?? $result['extract'] ?? data_get($result, 'data.json');

            if (! is_array($extracted)) {
                continue;
            }

            $pageTitle = (string) ($result['title'] ?? '');
            $isLibroAzulPage = $this->isLibroAzulSource($sourceUrl, $pageTitle, (bool) ($extracted['es_libro_azul'] ?? false));

            if (! $isLibroAzulPage) {
                continue;
            }

            $effectiveChannel = 'libro_azul';

            $pageItems = [];

            if (is_array($extracted['valuaciones'] ?? null) && $extracted['valuaciones'] !== []) {
                foreach ($extracted['valuaciones'] as $raw) {
                    if (! is_array($raw)) {
                        continue;
                    }

                    $normalized = $this->normalizeValuation($raw, $sourceUrl, $effectiveChannel, $brand, $modelName, $version, $year, $pageTitle);

                    if ($normalized !== null) {
                        $pageItems[] = $normalized;
                    }
                }
            }

            // Si valuaciones[] venía vacío o no produjo ítems, tomamos el resumen plano de primer nivel (como en getLibroAzulPrice TS).
            if ($pageItems === [] && $this->hasFlatPriceFields($extracted)) {
                $normalizedFlat = $this->normalizeValuation($extracted, $sourceUrl, $effectiveChannel, $brand, $modelName, $version, $year, $pageTitle);

                if ($normalizedFlat !== null) {
                    $pageItems[] = $normalizedFlat;
                }
            }

            foreach ($pageItems as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $extracted
     */
    private function hasFlatPriceFields(array $extracted): bool
    {
        foreach (['precio_sugerido', 'precio_minimo', 'precio_maximo', 'precio_compra', 'precio_venta'] as $field) {
            if (isset($extracted[$field]) && $extracted[$field] !== null && $extracted[$field] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private function normalizeValuation(
        array $raw,
        string $sourceUrl,
        string $channel,
        string $brand,
        string $modelName,
        string $version,
        int $year,
        string $pageTitle = '',
    ): ?array {
        $currency = strtoupper(trim((string) ($raw['moneda'] ?? 'MXN')));

        if ($currency !== '' && $currency !== 'MXN') {
            return null;
        }

        $rawRecordType = strtolower(trim((string) ($raw['tipo_registro'] ?? '')));

        if (in_array($rawRecordType, ['auto_nuevo', 'financiamiento'], true)) {
            return null;
        }

        $isLibroAzul = $this->isLibroAzulSource($sourceUrl, $pageTitle, (bool) ($raw['es_libro_azul'] ?? false))
            || $rawRecordType === 'libro_azul';

        if (! $isLibroAzul) {
            return null;
        }

        $recordType = 'libro_azul';

        $extractedBrand = trim((string) ($raw['marca'] ?? ''));

        if ($extractedBrand !== '' && ! $this->matchesBrand($extractedBrand, $brand)) {
            return null;
        }

        $extractedYear = isset($raw['anio']) && is_numeric($raw['anio']) ? (int) $raw['anio'] : null;

        if ($extractedYear !== null && $extractedYear > 1900 && $extractedYear !== $year) {
            return null;
        }

        $pageContext = trim($pageTitle.' '.$sourceUrl);

        if ($extractedYear === null && $pageContext !== '') {
            if (preg_match_all('/\b(199\d|20[0-3]\d)\b/', $pageContext, $yearMatches)) {
                $contextYears = array_map('intval', array_unique($yearMatches[1]));

                if (! in_array($year, $contextYears, true)) {
                    return null;
                }
            }
        }

        $extractedModel = trim((string) ($raw['modelo'] ?? ''));

        if ($extractedModel !== '' && ! $this->matchesModel($extractedModel, $brand, $modelName)) {
            return null;
        }

        if ($extractedModel === '' && $pageContext !== '' && ! $this->matchesModel($pageContext, $brand, $modelName)) {
            return null;
        }

        $buy = $this->sanePrice($raw['precio_compra'] ?? null, $year);
        $sell = $this->sanePrice($raw['precio_venta'] ?? null, $year);
        $suggested = $this->sanePrice($raw['precio_sugerido'] ?? null, $year);
        $legacyMin = $this->sanePrice($raw['precio_minimo'] ?? null, $year);
        $legacyMax = $this->sanePrice($raw['precio_maximo'] ?? null, $year);

        if ($legacyMin !== null && $legacyMax !== null && $legacyMin > $legacyMax) {
            [$legacyMin, $legacyMax] = [$legacyMax, $legacyMin];
        }

        if ($buy === null && $legacyMin !== null && $recordType === 'libro_azul') {
            $buy = $legacyMin;
        }

        if ($sell === null && $legacyMax !== null && $recordType === 'libro_azul') {
            $sell = $legacyMax;
        }

        if ($buy !== null && $sell !== null && $buy > $sell) {
            $buy = null;
        }

        // Si el LLM no dio precio_sugerido pero sí dio min y max coherentes, usamos su punto medio.
        if ($suggested === null && $legacyMin !== null && $legacyMax !== null) {
            $suggested = (int) round(($legacyMin + $legacyMax) / 2);
        }

        $representative = $suggested ?? $sell ?? $buy ?? $legacyMin ?? $legacyMax;

        if ($representative === null) {
            return null;
        }

        // Si precio_minimo es un enganche disfrazado (< 55% del precio sugerido), lo ignoramos.
        if ($legacyMin !== null && $legacyMin < ($representative * 0.55)) {
            $legacyMin = null;
        }

        // Si precio_maximo está desproporcionado (> 175% del precio sugerido), lo ignoramos.
        if ($legacyMax !== null && $legacyMax > ($representative * 1.75)) {
            $legacyMax = null;
        }

        $extractedVersion = trim((string) ($raw['version'] ?? ''));
        $versionContext = $extractedVersion !== '' ? $extractedVersion : ($pageTitle.' '.$sourceUrl);
        $versionMatched = $version !== '' && $versionContext !== '' && $this->matchesVersion($versionContext, $version);

        return [
            'buy' => $buy,
            'sell' => $sell,
            'suggested' => $representative,
            'min' => $legacyMin ?? $buy ?? $representative,
            'max' => $legacyMax ?? $sell ?? $representative,
            'record_type' => $recordType,
            'version_matched' => $versionMatched,
            'source' => $sourceUrl !== '' ? $sourceUrl : $channel,
        ];
    }

    /**
     * @param  array<int, mixed>  $results
     * @return array<int, array<string, mixed>>
     */
    private function collectFromMarkdownFallback(
        array $results,
        string $channel,
        string $brand,
        string $modelName,
        string $version,
        int $year,
    ): array {
        $pages = [];

        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }

            $sourceUrl = (string) ($result['url'] ?? data_get($result, 'metadata.sourceURL') ?? '');
            $markdown = trim((string) ($result['markdown'] ?? $result['content'] ?? $result['description'] ?? ''));

            if ($markdown === '' || ! $this->isAllowedMexicanUrl($sourceUrl)) {
                continue;
            }

            $pageTitle = (string) ($result['title'] ?? '');

            if (! $this->isLibroAzulSource($sourceUrl, $pageTitle, false)) {
                continue;
            }

            $pages[] = [
                'url' => $sourceUrl,
                'title' => $pageTitle,
                'content' => $markdown,
            ];
        }

        if ($pages === []) {
            return [];
        }

        $aiItems = $this->extractWithOpenAi($pages, $channel, $brand, $modelName, $version, $year);

        if ($aiItems !== []) {
            return $aiItems;
        }

        $strictItems = [];

        foreach ($pages as $page) {
            $isLibroAzul = $this->isLibroAzulSource($page['url'], $page['title'], false);
            $fullContext = trim($page['title']."\n".$page['url']."\n".$page['content']);

            foreach ($this->pricesFromMarkdownStrict($fullContext, $modelName, $year) as $price) {
                $strictItems[] = [
                    'buy' => null,
                    'sell' => null,
                    'suggested' => $price,
                    'min' => $price,
                    'max' => $price,
                    'record_type' => $isLibroAzul ? 'libro_azul' : 'seminuevo_venta',
                    'version_matched' => $version !== '' && $this->matchesVersion($page['title'].' '.$page['content'], $version),
                    'source' => $page['url'] !== '' ? $page['url'] : $channel,
                ];
            }
        }

        return $strictItems;
    }

    /**
     * @param  array<int, array{url: string, title: string, content: string}>  $pages
     * @return array<int, array<string, mixed>>
     */
    private function extractWithOpenAi(
        array $pages,
        string $channel,
        string $brand,
        string $modelName,
        string $version,
        int $year,
    ): array {
        $apiKey = (string) config('services.openai.key');

        if ($apiKey === '') {
            return [];
        }

        $combined = '';
        $maxChars = 22_000;

        foreach ($pages as $page) {
            $chunk = "\n\n=== FUENTE: {$page['url']} ===\n"
                .($page['title'] !== '' ? "Título: {$page['title']}\n" : '')
                .mb_substr($page['content'], 0, 7_000);

            if (mb_strlen($combined.$chunk) > $maxChars) {
                break;
            }

            $combined .= $chunk;
        }

        if (trim($combined) === '') {
            return [];
        }

        $carLabel = trim(implode(' ', array_filter([$brand, $modelName, $version, (string) $year])));

        try {
            $response = Http::withToken($apiKey)
                ->connectTimeout(6)
                ->timeout(25)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'temperature' => 0.1,
                    'max_tokens' => 900,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => [
                            'name' => 'mx_car_valuations',
                            'strict' => true,
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'valuaciones' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'source_url' => ['type' => 'string'],
                                                'marca' => ['type' => ['string', 'null']],
                                                'modelo' => ['type' => ['string', 'null']],
                                                'anio' => ['type' => ['integer', 'null']],
                                                'version' => ['type' => ['string', 'null']],
                                                'moneda' => ['type' => 'string', 'enum' => ['MXN', 'USD', 'OTRA']],
                                                'tipo_registro' => ['type' => 'string', 'enum' => ['libro_azul', 'guia_precios', 'seminuevo_venta', 'auto_nuevo', 'financiamiento']],
                                                'precio_compra' => ['type' => ['number', 'null']],
                                                'precio_venta' => ['type' => ['number', 'null']],
                                                'precio_sugerido' => ['type' => ['number', 'null']],
                                            ],
                                            'required' => ['source_url', 'marca', 'modelo', 'anio', 'version', 'moneda', 'tipo_registro', 'precio_compra', 'precio_venta', 'precio_sugerido'],
                                            'additionalProperties' => false,
                                        ],
                                    ],
                                ],
                                'required' => ['valuaciones'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => implode(' ', [
                                "Eres un valuador automotriz experto en México. Extrae referencias reales en PESOS MEXICANOS (MXN) para el auto USADO: {$carLabel}.",
                                'Rechaza o marca como USD/OTRA cualquier monto en dólares, COP, CLP o ARS.',
                                'Rechaza como financiamiento cualquier enganche o mensualidad, y como auto_nuevo los precios 0 km.',
                                'Si es Libro Azul / Guía EBC, separa precio_compra y precio_venta.',
                                'No inventes datos. Si no hay coincidencias claras del modelo y año, devuelve valuaciones: [].',
                            ]),
                        ],
                        [
                            'role' => 'user',
                            'content' => $combined,
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                return [];
            }

            $content = (string) $response->json('choices.0.message.content', '');
            $decoded = json_decode($content, true);
            $rawItems = is_array($decoded['valuaciones'] ?? null) ? $decoded['valuaciones'] : [];
            $items = [];

            foreach ($rawItems as $raw) {
                if (! is_array($raw)) {
                    continue;
                }

                $url = (string) ($raw['source_url'] ?? $pages[0]['url']);
                $normalized = $this->normalizeValuation($raw, $url, $channel, $brand, $modelName, $version, $year);

                if ($normalized !== null) {
                    $items[] = $normalized;
                }
            }

            return $items;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $primaryItems
     * @param  array<int, array<string, mixed>>  $secondaryItems
     * @return array<string, mixed>
     */
    private function summarize(array $primaryItems, array $secondaryItems, string $sourceType, string $version, int $year, ?int $anchor = null): array
    {
        $versionMatched = array_values(array_filter($primaryItems, fn (array $item) => (bool) ($item['version_matched'] ?? false)));
        $selected = $versionMatched !== [] ? $versionMatched : $primaryItems;
        $matchLevel = $version !== '' && $versionMatched !== [] ? 'version' : 'model';

        if ($anchor !== null) {
            $anchored = array_values(array_filter(
                $selected,
                fn (array $item): bool => isset($item['suggested'])
                    && $item['suggested'] >= ($anchor * 0.45)
                    && $item['suggested'] <= ($anchor * 1.85),
            ));

            if ($anchored === []) {
                return $this->empty('La referencia obtenida de Libro Azul no coincide con el mercado actual en México.');
            }

            $selected = $anchored;
        }

        $suggestedValues = array_values(array_filter(array_map(fn (array $item) => $item['suggested'], $selected)));
        $suggestedValues = $this->removeOutliers($suggestedValues, $year, $anchor);

        if ($suggestedValues === []) {
            return $this->empty('Sin coincidencias de precio en MXN para este vehículo');
        }

        sort($suggestedValues);
        $median = $this->median($suggestedValues);
        $minFloor = $this->minSanePriceForYear($year);

        $allValues = [];

        foreach ($selected as $item) {
            foreach ([$item['min'], $item['suggested'], $item['max']] as $price) {
                if (
                    $price !== null
                    && $price >= $minFloor
                    && $price <= self::MAX_SANE_PRICE
                    && $price >= ($median * 0.55)
                    && $price <= ($median * 1.75)
                ) {
                    $allValues[] = $price;
                }
            }
        }

        $allValues = $this->removeOutliers($allValues, $year, $anchor);

        if ($allValues === []) {
            $allValues = $suggestedValues;
        }

        sort($allValues);

        $p25 = $this->percentile(count($suggestedValues) >= 3 ? $suggestedValues : $allValues, 25);
        $p75 = $this->percentile(count($suggestedValues) >= 3 ? $suggestedValues : $allValues, 75);
        $spread = $median > 0 ? ($p75 - $p25) / $median : 1;

        $buyPrices = $this->removeOutliers(array_values(array_filter(array_map(fn (array $item) => $item['buy'], $selected))), $year, $anchor);
        $sellPrices = $this->removeOutliers(array_values(array_filter(array_map(fn (array $item) => $item['sell'], $selected))), $year, $anchor);

        $buyPrice = $buyPrices !== [] ? (int) round($this->median($buyPrices)) : null;
        $sellPrice = $sellPrices !== [] ? (int) round($this->median($sellPrices)) : null;

        if ($buyPrice !== null && $sellPrice !== null && $buyPrice > $sellPrice) {
            $buyPrice = null;
        }

        $uniqueSources = array_values(array_unique(array_filter(array_map(fn (array $item) => $this->domainFromUrl((string) $item['source']), $selected))));
        $sourceCount = max(1, count($uniqueSources));

        return [
            'samples' => count($suggestedValues),
            'source_count' => $sourceCount,
            'currency' => 'MXN',
            'min' => (int) round($allValues[0]),
            'p25' => (int) round($p25),
            'suggested' => (int) round($median),
            'p75' => (int) round($p75),
            'max' => (int) round($allValues[count($allValues) - 1]),
            'buy_price' => $buyPrice,
            'sell_price' => $sellPrice,
            'confidence' => $this->confidence($sourceCount, count($suggestedValues), $spread, $sourceType, $matchLevel),
            'source' => $selected[0]['source'] ?? null,
            'source_type' => $sourceType,
            'source_label' => $sourceType === 'libro_azul' ? 'Libro Azul (Guía EBC)' : 'Guía de mercado México (MXN)',
            'match_level' => $matchLevel,
            'sources' => $uniqueSources,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function applyMileageAdjustment(array $result, ?int $km, int $year): array
    {
        if (($result['suggested'] ?? null) === null) {
            return $result;
        }

        $expectedKm = max(1, (int) date('Y') - $year) * self::EXPECTED_KM_PER_YEAR;

        if ($km === null || $km < 0) {
            return [
                ...$result,
                'km' => $km,
                'expected_km' => $expectedKm,
                'km_adjusted' => false,
            ];
        }

        $differenceInTenThousands = ($expectedKm - $km) / 10_000;
        $factor = 1 + max(-0.18, min(0.15, $differenceInTenThousands * 0.02));
        $minFloor = $this->minSanePriceForYear($year);

        $adjust = fn (?int $value): ?int => $value !== null
            ? max($minFloor, min(self::MAX_SANE_PRICE, (int) (round(($value * $factor) / 100) * 100)))
            : null;

        return [
            ...$result,
            'min' => $adjust($result['min'] ?? null),
            'p25' => $adjust($result['p25'] ?? null),
            'suggested' => $adjust($result['suggested'] ?? null),
            'p75' => $adjust($result['p75'] ?? null),
            'max' => $adjust($result['max'] ?? null),
            'buy_price' => $adjust($result['buy_price'] ?? null),
            'sell_price' => $adjust($result['sell_price'] ?? null),
            'km' => $km,
            'expected_km' => $expectedKm,
            'km_adjusted' => abs($factor - 1) >= 0.005,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function ttlFor(array $result): \DateTimeInterface
    {
        if (($result['samples'] ?? 0) > 0) {
            return now()->addHours(self::SUCCESS_TTL_HOURS);
        }

        return isset($result['error']) && ! str_starts_with((string) $result['error'], 'Sin coincidencias')
            ? now()->addMinutes(self::ERROR_TTL_MINUTES)
            : now()->addMinutes(self::EMPTY_TTL_MINUTES);
    }

    /**
     * @return array<string, mixed>
     */
    private function empty(string $error): array
    {
        return [
            'samples' => 0,
            'source_count' => 0,
            'currency' => 'MXN',
            'min' => null,
            'p25' => null,
            'suggested' => null,
            'p75' => null,
            'max' => null,
            'buy_price' => null,
            'sell_price' => null,
            'confidence' => 'none',
            'source' => null,
            'source_type' => 'none',
            'source_label' => 'Sin referencia disponible',
            'match_level' => 'none',
            'sources' => [],
            'km_adjusted' => false,
            'error' => $error,
        ];
    }

    private function cleanVersion(?string $versionName): string
    {
        $v = trim((string) $versionName);

        if ($v === '' || Str::isUuid($v)) {
            return '';
        }

        return $v;
    }

    private function cacheKey(CarModel $model, int $year, string $versionName): string
    {
        $model->loadMissing('brand');

        $key = implode('|', [
            Str::lower(Str::ascii((string) ($model->brand?->name ?? ''))),
            Str::lower(Str::ascii((string) $model->name)),
            Str::lower(Str::ascii($versionName)),
            $year,
        ]);

        return 'market-price:v5:'.md5($key);
    }

    /**
     * Piso mínimo dinámico según la antigüedad del vehículo para descartar enganches y mensualidades.
     */
    private function minSanePriceForYear(int $year): int
    {
        $age = max(0, (int) date('Y') - $year);

        return match (true) {
            $age <= 3 => 120_000,
            $age <= 7 => 80_000,
            $age <= 12 => 55_000,
            default => self::MIN_SANE_PRICE,
        };
    }

    private function sanePrice(mixed $value, ?int $year = null): ?int
    {
        $price = $this->priceOrNull($value);
        $minFloor = $year !== null ? $this->minSanePriceForYear($year) : self::MIN_SANE_PRICE;

        if ($price === null || $price < $minFloor || $price > self::MAX_SANE_PRICE) {
            return null;
        }

        return $price;
    }

    private function priceOrNull(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } elseif (is_string($value)) {
            $normalized = mb_strtolower(trim($value));

            if ($normalized === '') {
                return null;
            }

            if (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*(?:millones?|mdp|m)\b/u', $normalized, $matches)) {
                $number = (float) str_replace(',', '.', $matches[1]) * 1_000_000;
            } elseif (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*(?:mil|k)\b/u', $normalized, $matches)) {
                $number = (float) str_replace(',', '.', $matches[1]) * 1_000;
            } elseif (preg_match('/\$\s*(\d[\d.,]*)/', $normalized, $token) || preg_match('/\d[\d.,]*/', $normalized, $token)) {
                $cleaned = rtrim($token[1] ?? $token[0], '.,');

                if (preg_match('/^([0-9.,]+)[.,](\d{1,2})$/', $cleaned, $parts)) {
                    $integerPart = preg_replace('/\D+/', '', $parts[1]);
                    $number = $integerPart !== '' ? (float) ($integerPart.'.'.$parts[2]) : 0.0;
                } else {
                    $digits = preg_replace('/\D+/', '', $cleaned);
                    $number = $digits !== '' ? (float) $digits : 0.0;
                }
            } else {
                return null;
            }
        } else {
            return null;
        }

        return $number > 0 ? (int) round($number) : null;
    }

    /**
     * Extrae precios en MXN desde Markdown eliminando primero cláusulas de enganche, mensualidades y divisas extranjeras.
     *
     * @return array<int, int>
     */
    private function pricesFromMarkdownStrict(string $markdown, string $modelName, int $year): array
    {
        if ($markdown === '') {
            return [];
        }

        $normalizedDoc = Str::lower(Str::ascii($markdown));
        $docCompact = preg_replace('/[^a-z0-9]/', '', $normalizedDoc) ?? '';
        $modelCompact = preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($modelName))) ?? '';

        if (! str_contains($normalizedDoc, (string) $year) || ($modelCompact !== '' && ! str_contains($docCompact, $modelCompact))) {
            return [];
        }

        $lines = preg_split('/\R+/', $markdown) ?: [];
        $contextualPrices = [];
        $generalPrices = [];

        foreach ($lines as $line) {
            $asciiLine = Str::lower(Str::ascii($line));

            // Descartar líneas de autos 0 km, precios de lista, seguros o montos de crédito.
            if (preg_match('/\b(0\s*km|cero\s*kilometros|nuevo\s*de\s*agencia|precio\s*de\s*lista|desde\s*agencia|suma\s*asegurada|responsabilidad\s*civil|cobertura|monto\s*maximo|prestamo|linea\s*de\s*credito)\b/', $asciiLine)) {
                continue;
            }

            // Limpiar fragmentos de divisas extranjeras y financiamiento antes de buscar precios en MXN.
            $sanitizedLine = (string) preg_replace([
                '/(?:usd|us\$|dolar(?:es)?|cop|clp|ars|eur)\s*[:$]?\s*\$?\s*\d[\d.,]*/i',
                '/\$\s*\d[\d.,]*\s*(?:usd|us\$|dolar(?:es)?|cop|clp|ars|eur)\b/i',
                '/(?:enganche|pago\s*inicial|mensualidad(?:es)?|mensual(?:es)?|quincenal(?:es)?|semanal(?:es)?|bono(?:\s*de\s*descuento)?|descuento|ahorro|comision|seguro)\s*(?:de|desde|aprox\.?|hasta|:)?\s*\$\s*\d[\d.,]*/i',
                '/\$\s*\d[\d.,]*\s*(?:al\s*mes|mensual(?:es)?|quincenal(?:es)?|semanal(?:es)?|de\s*enganche|de\s*bono)\b/i',
            ], ' ', $line);

            $lowerSanitized = Str::lower(Str::ascii($sanitizedLine));

            // Si la línea sigue teniendo indicador de moneda extranjera sin mencionar MXN/pesos, la omitimos.
            if (
                preg_match('/\b(usd|us\$|dolar|dolares|cop|clp|ars)\b/', $lowerSanitized)
                && ! preg_match('/\b(mxn|pesos)\b/', $lowerSanitized)
            ) {
                continue;
            }

            if (! preg_match_all('/(?:\$\s*|mxn\s*)(\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?|\d{5,8}(?:[.,]\d{1,2})?)/i', $sanitizedLine, $matches)) {
                continue;
            }

            $isContextual = (bool) preg_match('/\b(compra|venta|precio|valuacion|guia|libro\s*azul|contado|sugerido|promedio|valor)\b/', $asciiLine)
                || ($modelCompact !== '' && str_contains(preg_replace('/[^a-z0-9]/', '', $asciiLine) ?? '', $modelCompact))
                || str_contains($asciiLine, (string) $year);

            foreach ($matches[1] as $raw) {
                $price = $this->sanePrice($raw, $year);

                if ($price !== null) {
                    if ($isContextual) {
                        $contextualPrices[] = $price;
                    } else {
                        $generalPrices[] = $price;
                    }
                }
            }
        }

        return $contextualPrices !== [] ? $contextualPrices : $generalPrices;
    }

    private function isLibroAzulSource(string $url, string $title, bool $flaggedByExtractor): bool
    {
        $haystack = Str::lower(Str::ascii($url.' '.$title));

        if (str_contains($haystack, 'libroazul') || str_contains($haystack, 'libro azul') || str_contains($haystack, 'guiaebc') || str_contains($haystack, 'guia ebc')) {
            return true;
        }

        return $flaggedByExtractor;
    }

    private function isAllowedMexicanUrl(string $url): bool
    {
        if ($url === '') {
            return true;
        }

        $lower = Str::lower($url);
        $host = parse_url($lower, PHP_URL_HOST) ?: '';

        if ($host !== '' && preg_match('/\.(co|cl|ar|pe|br|ec|uy|ve|es|cr|pa|gt|do)$/', $host)) {
            return false;
        }

        if (str_contains($host, 'kavak.com')) {
            return ! preg_match('#kavak\.com/(co|ar|cl|br|pe|tr|ae|om|kw|sa|qa|bh)(/|$)#', $lower);
        }

        if (str_contains($host, 'mercadolibre.com') && ! str_contains($host, 'mercadolibre.com.mx')) {
            return false;
        }

        return true;
    }

    private function matchesBrand(string $extractedBrand, string $targetBrand): bool
    {
        $haystack = Str::lower(Str::ascii(trim($extractedBrand)));
        $target = Str::lower(Str::ascii(trim($targetBrand)));

        if ($target === '' || $haystack === '') {
            return true;
        }

        $haystackCompact = preg_replace('/[^a-z0-9]/', '', $haystack) ?? '';
        $targetCompact = preg_replace('/[^a-z0-9]/', '', $target) ?? '';

        if ($haystackCompact === '' || $targetCompact === '') {
            return true;
        }

        return str_contains($haystackCompact, $targetCompact) || str_contains($targetCompact, $haystackCompact);
    }

    /**
     * Obtiene una mediana de referencia real desde autos publicados y listados externos en BD
     * para detectar y descartar valuaciones externas infladas (2x–3x).
     */
    private function marketAnchor(CarModel $model, int $year): ?int
    {
        $minFloor = $this->minSanePriceForYear($year);

        $localPrices = Car::query()
            ->published()
            ->where('model_id', $model->getKey())
            ->whereBetween('year', [$year - 1, $year + 1])
            ->whereBetween('price', [$minFloor, self::MAX_SANE_PRICE])
            ->pluck('price')
            ->map(fn ($price) => (int) round((float) $price))
            ->all();

        $brandName = trim((string) ($model->brand?->name ?? ''));
        $brandSlug = trim((string) ($model->brand?->slug ?? ''));
        $modelName = trim((string) $model->name);

        $externalPrices = [];

        if ($modelName !== '') {
            $externalPrices = ExternalListing::query()
                ->whereBetween('year', [$year - 1, $year + 1])
                ->whereBetween('price', [$minFloor, self::MAX_SANE_PRICE])
                ->where(function ($query) use ($modelName) {
                    $query->whereLike('model', '%'.$modelName.'%')
                        ->orWhereLike('title', '%'.$modelName.'%');
                })
                ->when($brandName !== '' || $brandSlug !== '', function ($query) use ($brandName, $brandSlug) {
                    $query->where(function ($sub) use ($brandName, $brandSlug) {
                        if ($brandName !== '') {
                            $sub->whereLike('make', '%'.$brandName.'%')
                                ->orWhereLike('title', '%'.$brandName.'%');
                        }

                        if ($brandSlug !== '') {
                            $sub->orWhereLike('make', '%'.$brandSlug.'%');
                        }
                    });
                })
                ->limit(40)
                ->pluck('price')
                ->map(fn ($price) => (int) round((float) $price))
                ->all();
        }

        $pool = array_values(array_filter(
            [...$localPrices, ...$externalPrices],
            fn (int $price): bool => $price >= $minFloor && $price <= self::MAX_SANE_PRICE,
        ));

        if (count($pool) < 3) {
            return null;
        }

        $cleaned = $this->removeOutliers($pool, $year);

        if (count($cleaned) < 3) {
            return null;
        }

        sort($cleaned);

        return (int) round($this->median($cleaned));
    }

    private function matchesModel(string $extractedModel, string $brand, string $targetModel): bool
    {
        $haystack = $this->normalizeVehicleName($extractedModel);
        $target = $this->normalizeVehicleName($targetModel);
        $brandLower = $this->normalizeVehicleName($brand);

        if ($target === '') {
            return true;
        }

        $haystackWithoutBrand = str_replace($brandLower, '', $haystack);
        $haystackCompact = preg_replace('/[^a-z0-9]/', '', $haystackWithoutBrand) ?? '';
        $targetCompact = preg_replace('/[^a-z0-9]/', '', $target) ?? '';

        if ($targetCompact === '' || $haystackCompact === '') {
            return str_contains($haystack, $target) || str_contains($target, $haystack);
        }

        return str_contains($haystackCompact, $targetCompact) || str_contains($targetCompact, $haystackCompact);
    }

    private function normalizeVehicleName(string $value): string
    {
        $normalized = Str::lower(Str::ascii(trim($value)));
        $normalized = (string) preg_replace('/\bclase\s*([a-z])\b/u', 'class $1', $normalized);
        $normalized = (string) preg_replace('/\b([a-z])\s*[- ]\s*class\b/u', 'class $1', $normalized);
        $normalized = str_replace(['-', '_'], ' ', $normalized);

        return trim((string) preg_replace('/\s+/', ' ', $normalized));
    }

    private function matchesVersion(string $candidate, string $targetVersion): bool
    {
        $candidateTrimTokens = $this->versionTokens($candidate);
        $targetTrimTokens = $this->versionTokens($targetVersion);

        if ($targetTrimTokens !== [] && $candidateTrimTokens !== []) {
            $matches = count(array_intersect($targetTrimTokens, $candidateTrimTokens));

            return $matches >= count($targetTrimTokens);
        }

        $candidateTokens = $this->tokens($candidate);
        $targetTokens = $this->tokens($targetVersion);

        if ($targetTokens === [] || $candidateTokens === []) {
            return false;
        }

        $matches = count(array_intersect($targetTokens, $candidateTokens));

        return $matches >= max(1, (int) ceil(count($targetTokens) / 2));
    }

    /**
     * @return array<int, string>
     */
    private function versionTokens(string $value): array
    {
        $noise = [
            'de', 'con', 'la', 'el', 'y', 'en', 'para', 'auto', 'sedan', 'hatchback', 'suv',
            'cvt', 'aut', 'automatica', 'automatico', 'std', 'manual', 'ta', 'tm', 'at', 'mt',
            '4p', '5p', '2p', 'l4', 'v6', 'v8', '2wd', '4wd', 'awd', 'fwd', 'rwd',
        ];

        return array_values(array_filter(
            $this->tokens($value),
            fn (string $part) => ! in_array($part, $noise, true),
        ));
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $value): array
    {
        $ascii = Str::lower(Str::ascii($value));
        $parts = preg_split('/[^a-z0-9]+/', $ascii) ?: [];
        $ignored = ['de', 'con', 'la', 'el', 'y', 'en', 'para', 'auto', 'sedan', 'hatchback', 'suv'];

        return array_values(array_filter(
            $parts,
            fn (string $part) => $part !== '' && ! in_array($part, $ignored, true),
        ));
    }

    private function domainFromUrl(string $url): string
    {
        if (! str_contains($url, '://')) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? preg_replace('/^www\./', '', $host) : $url;
    }

    /**
     * Filtra precios fuera de rango por año, aplica IQR (>= 4 muestras) y consistencia contra mediana (>= 2 muestras).
     *
     * @param  array<int, int|float>  $values
     * @return array<int, int|float>
     */
    private function removeOutliers(array $values, ?int $year = null, ?int $anchor = null): array
    {
        $minFloor = $year !== null ? $this->minSanePriceForYear($year) : self::MIN_SANE_PRICE;
        $values = array_values(array_filter($values, fn ($price) => $price >= $minFloor && $price <= self::MAX_SANE_PRICE));
        sort($values);

        if (count($values) >= 4) {
            $q1 = $this->percentile($values, 25);
            $q3 = $this->percentile($values, 75);
            $iqr = $q3 - $q1;
            $iqrFiltered = array_values(array_filter($values, fn ($price) => $price >= $q1 - (1.5 * $iqr) && $price <= $q3 + (1.5 * $iqr)));

            if ($iqrFiltered !== []) {
                $values = $iqrFiltered;
            }
        }

        if (count($values) >= 3) {
            $median = $this->median($values);
            $medianFiltered = array_values(array_filter(
                $values,
                fn ($price) => $price >= ($median * 0.55) && $price <= ($median * 1.75),
            ));

            if ($medianFiltered !== []) {
                return $medianFiltered;
            }
        }

        if (count($values) === 2 && $values[0] > 0 && ($values[1] / $values[0]) > 2.0) {
            if ($anchor !== null && $anchor > 0) {
                $distLow = abs(log($values[0] / $anchor));
                $distHigh = abs(log($values[1] / $anchor));

                return [$distLow <= $distHigh ? $values[0] : $values[1]];
            }

            return [$values[0]];
        }

        return $values;
    }

    /**
     * @param  array<int, int|float>  $sorted
     */
    private function percentile(array $sorted, float $percentile): float
    {
        $count = count($sorted);

        if ($count === 0) {
            return 0;
        }

        if ($count === 1) {
            return (float) $sorted[0];
        }

        $index = ($percentile / 100) * ($count - 1);
        $low = (int) floor($index);
        $high = (int) ceil($index);

        return $low === $high
            ? (float) $sorted[$low]
            : (float) ($sorted[$low] + (($sorted[$high] - $sorted[$low]) * ($index - $low)));
    }

    /**
     * @param  array<int, int|float>  $sorted
     */
    private function median(array $sorted): float
    {
        $count = count($sorted);

        if ($count === 0) {
            return 0;
        }

        $middle = intdiv($count, 2);

        return $count % 2 === 0
            ? (float) (($sorted[$middle - 1] + $sorted[$middle]) / 2)
            : (float) $sorted[$middle];
    }

    private function confidence(
        int $sourceCount,
        int $sampleCount,
        float $spread,
        string $sourceType,
        string $matchLevel,
    ): string {
        if ($sourceType === 'libro_azul' && $matchLevel === 'version' && $spread <= 0.35) {
            return 'high';
        }

        if ($sourceCount >= 3 && $sampleCount >= 3 && $spread <= 0.35) {
            return 'high';
        }

        if (($sourceCount >= 2 || $sourceType === 'libro_azul') && $spread <= 0.6) {
            return 'medium';
        }

        return 'low';
    }
}
