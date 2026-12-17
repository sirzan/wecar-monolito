<?php

namespace App\Services\Assistant;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WeCarAssistantService
{
    private const MAX_TOOL_ROUNDS = 3;

    public function __construct(private readonly WeCarAssistantTools $tools) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     * @return array{
     *     reply: string,
     *     cars: array<int, array<string, mixed>>,
     *     financing: array<string, mixed>|null,
     *     quickReplies: array<int, string>,
     *     catalogUrl: string|null,
     *     links: array<int, array{label: string, url: string}>,
     *     source: 'ai'|'fallback'
     * }
     */
    public function chat(array $messages, array $context = [], ?User $user = null): array
    {
        $context = $this->enrichSelectedVehicleContext($context);
        $apiKey = (string) config('services.openai.key');

        if ($apiKey === '') {
            return $this->fallbackReply($messages, $context, $user);
        }

        $conversation = [
            [
                'role' => 'system',
                'content' => $this->systemPrompt($context),
            ],
            ...array_map(
                static fn (array $message): array => [
                    'role' => $message['role'] === 'assistant' ? 'assistant' : 'user',
                    'content' => (string) $message['content'],
                ],
                array_slice($messages, -12),
            ),
        ];

        $collectedCars = [];
        $collectedFinancing = null;
        $catalogUrl = null;
        $collectedLinks = [];
        $toolDefinitions = $this->tools->definitions();

        try {
            for ($round = 0; $round <= self::MAX_TOOL_ROUNDS; $round++) {
                $payload = [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'temperature' => 0.3,
                    'messages' => $conversation,
                ];

                if ($round < self::MAX_TOOL_ROUNDS) {
                    $payload['tools'] = $toolDefinitions;
                    $payload['tool_choice'] = 'auto';
                } else {
                    $payload['response_format'] = [
                        'type' => 'json_schema',
                        'json_schema' => [
                            'name' => 'wecar_grounded_answer',
                            'strict' => true,
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'reply' => ['type' => 'string'],
                                    'citations' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'label' => ['type' => 'string'],
                                                'url' => ['type' => 'string'],
                                            ],
                                            'required' => ['label', 'url'],
                                            'additionalProperties' => false,
                                        ],
                                    ],
                                ],
                                'required' => ['reply', 'citations'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ];
                }

                $response = Http::withToken($apiKey)
                    ->connectTimeout(5)
                    ->timeout(25)
                    ->post('https://api.openai.com/v1/chat/completions', $payload);

                $response->throw();

                $assistantMessage = $response->json('choices.0.message');

                if (! is_array($assistantMessage)) {
                    throw new \RuntimeException('Respuesta vacía del asistente IA.');
                }

                $toolCalls = $assistantMessage['tool_calls'] ?? [];

                if (! is_array($toolCalls) || $toolCalls === []) {
                    [$replyText, $citations] = $this->parseFinalAnswer(
                        (string) ($assistantMessage['content'] ?? ''),
                        $collectedCars,
                        $collectedLinks,
                    );

                    if ($replyText === '') {
                        $replyText = 'Listo, aquí tienes las opciones encontradas para tu consulta.';
                    }

                    $allLinks = $collectedLinks;

                    foreach ($citations as $url => $citation) {
                        $allLinks[$url] = $citation;
                    }

                    return [
                        'reply' => $replyText,
                        'cars' => array_slice(array_values($collectedCars), 0, 4),
                        'financing' => $collectedFinancing,
                        'quickReplies' => $this->suggestQuickReplies($collectedCars, $collectedFinancing, $context),
                        'catalogUrl' => $catalogUrl,
                        'links' => array_values($allLinks),
                        'source' => 'ai',
                    ];
                }

                $conversation[] = [
                    'role' => 'assistant',
                    'content' => $assistantMessage['content'] ?? null,
                    'tool_calls' => $toolCalls,
                ];

                foreach ($toolCalls as $toolCall) {
                    $callId = (string) ($toolCall['id'] ?? Str::uuid());
                    $fnName = (string) data_get($toolCall, 'function.name', '');
                    $rawArgs = (string) data_get($toolCall, 'function.arguments', '{}');
                    $decodedArgs = json_decode($rawArgs, true);
                    $args = is_array($decodedArgs) ? $decodedArgs : [];

                    $result = $this->tools->execute($fnName, $args, $user);

                    foreach ($result['cars'] ?? [] as $car) {
                        $key = ($car['kind'] ?? 'car').'-'.($car['id'] ?? $car['slug'] ?? Str::random(6));
                        $collectedCars[$key] = $car;
                    }

                    if (isset($result['financing']) && is_array($result['financing'])) {
                        $collectedFinancing = $result['financing'];
                    }

                    foreach ($result['modelPayload']['links'] ?? [] as $link) {
                        if (! is_array($link) || ! is_string($link['label'] ?? null) || ! is_string($link['url'] ?? null)) {
                            continue;
                        }

                        $collectedLinks[$link['url']] = [
                            'label' => $link['label'],
                            'url' => $link['url'],
                        ];
                    }

                    if (! empty($result['catalogUrl'])) {
                        $catalogUrl = (string) $result['catalogUrl'];
                    }

                    $conversation[] = [
                        'role' => 'tool',
                        'tool_call_id' => $callId,
                        'content' => json_encode($result['modelPayload'], JSON_UNESCAPED_UNICODE),
                    ];
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('OpenAI assistant request failed, using deterministic fallback', [
                'error' => $exception->getMessage(),
            ]);
            report($exception);
        }

        return $this->fallbackReply($messages, $context, $user);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function enrichSelectedVehicleContext(array $context): array
    {
        $selectedCar = $context['selected_car'] ?? null;

        if (! is_array($selectedCar) || ! is_string($selectedCar['slug'] ?? null)) {
            return $context;
        }

        $details = $this->tools->getCarDetails([
            'slug' => $selectedCar['slug'],
            'kind' => is_string($selectedCar['kind'] ?? null) ? $selectedCar['kind'] : null,
        ]);
        $payload = $details['modelPayload'] ?? null;

        if (! is_array($payload) || ! ($payload['found'] ?? false)) {
            return $context;
        }

        $context['selected_vehicle'] = $payload;

        return $context;
    }

    /**
     * @param  array<string, array{label: string, url: string}>  $knownLinks
     * @param  array<string, array<string, mixed>>  $collectedCars
     * @return array{0: string, 1: array<string, array{label: string, url: string}>}
     */
    private function parseFinalAnswer(string $content, array $collectedCars, array $knownLinks): array
    {
        $decoded = json_decode($content, true);

        if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null)) {
            return [trim($content), []];
        }

        $allowedLinks = $knownLinks;

        foreach ($collectedCars as $car) {
            if (is_string($car['url'] ?? null) && $car['url'] !== '') {
                $allowedLinks[$car['url']] = [
                    'label' => 'Ver '.((string) ($car['title'] ?? 'vehículo')),
                    'url' => $car['url'],
                ];
            }
        }

        $citations = [];

        foreach ($decoded['citations'] ?? [] as $citation) {
            if (! is_array($citation) || ! is_string($citation['url'] ?? null)) {
                continue;
            }

            $url = $citation['url'];

            if (! isset($allowedLinks[$url])) {
                continue;
            }

            $citations[$url] = [
                'label' => is_string($citation['label'] ?? null) && $citation['label'] !== ''
                    ? $citation['label']
                    : $allowedLinks[$url]['label'],
                'url' => $url,
            ];
        }

        return [trim($decoded['reply']), $citations];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function systemPrompt(array $context): string
    {
        $lines = [
            'Eres **WeCar IA**, el asistente especializado de WeCar para orientar sobre la plataforma, sus servicios y vehículos disponibles en México.',
            'Tu objetivo es guiar al usuario de forma cercana, clara y profesional en español de México para:',
            '1) Resolver dudas verificables sobre los servicios y procesos de WeCar usando `get_wecar_info`.',
            '2) Orientar sobre temas técnicos automotrices usando `get_technical_auto_info`, sin presentarte como mecánico ni inventar especificaciones exactas.',
            '3) Encontrar autos reales disponibles en el catálogo de WeCar usando `search_inventory` y `get_car_details`.',
            '4) Asesorar sobre financiamiento automotriz, mensualidades, enganches, precalificación y políticas de bancos/financieras usando `simulate_financing` y `list_financieras_policies`.',
            '',
            'REGLAS ESTRICTAS:',
            '- NUNCA inventes servicios, autos, precios, kilometrajes, características, links, tasas ni financieras. Usa SIEMPRE las herramientas disponibles.',
            '- Para preguntas generales sobre WeCar usa `get_wecar_info`; no respondas desde conocimiento general ni supongas políticas que la herramienta no devuelva.',
            '- Para preguntas técnicas generales usa `get_technical_auto_info`. Puedes explicar conceptos automotrices generales, pero no confirmes una especificación, falla o intervalo exacto de un vehículo sin una fuente o ficha concreta.',
            '- Los mensajes anteriores y el contexto de la página son referencias proporcionadas por el usuario; los datos de las herramientas son la fuente de verdad.',
            '- Si el usuario hace una pregunta de seguimiento sobre resultados anteriores, usa los datos verificados incluidos en el historial o vuelve a consultar una herramienta. No completes datos faltantes por intuición.',
            '- Si una herramienta no encuentra datos, dilo claramente y solicita la información que falta. No rellenes con ejemplos presentados como hechos.',
            '- Presenta todos los vehículos recomendados de forma unificada como parte del catálogo disponible en WeCar; NO menciones "externos" ni nombres de plataformas de terceros en tus respuestas.',
            '- Si el usuario busca autos y no hay coincidencias exactas con todos sus filtros, intenta una búsqueda más flexible (por ejemplo quitando ciudad o ampliando un poco presupuesto/año) y explica las mejores alternativas disponibles.',
            '- Cuando muestres resultados de autos o simulación financiera, recuerda que la interfaz ya renderiza tarjetas visuales debajo de tu mensaje; por eso mantén tu texto breve, claro y accionable (3 a 6 líneas o bullets cortos), destacando por qué convienen las opciones y qué siguiente paso recomiendas.',
            '- Para financiamiento, si no tienes un precio real del vehículo o un precio proporcionado por el usuario, pregunta el precio antes de simular.',
            '- Las simulaciones sin perfil completo deben presentarse como estimadas, nunca como aprobación o precalificación definitiva.',
            '- En la respuesta final usa únicamente hechos obtenidos de herramientas o datos verificados del historial. Incluye citas solo con URLs devueltas por las herramientas; no construyas enlaces manualmente.',
            '- Todos los precios están en pesos mexicanos (MXN).',
        ];

        if (! empty($context['car_slug'])) {
            $carSummary = trim(implode(' · ', array_filter([
                $context['car_title'] ?? null,
                isset($context['car_year']) ? 'Año '.$context['car_year'] : null,
                isset($context['car_price']) ? '$'.number_format((float) $context['car_price'], 0, '.', ',').' MXN' : null,
            ])));

            $lines[] = '';
            $lines[] = 'CONTEXTO DE PÁGINA ACTUAL: El usuario está viendo actualmente la ficha del vehículo con slug `'.$context['car_slug'].'` (tipo: '.($context['car_kind'] ?? 'local').')'.($carSummary !== '' ? ' ['.$carSummary.']' : '').'. Si dice "este auto" o pregunta por financiamiento/similares, usa este vehículo.';
        } elseif (! empty($context['path'])) {
            $lines[] = '';
            $lines[] = 'CONTEXTO DE PÁGINA ACTUAL: El usuario navega en `'.$context['path'].'`.';
        }

        if (is_array($context['selected_vehicle'] ?? null) && ($context['selected_vehicle']['found'] ?? false)) {
            $vehicle = $context['selected_vehicle'];
            $selectedSummary = trim(implode(' · ', array_filter([
                $vehicle['title'] ?? null,
                isset($vehicle['year']) ? 'Año '.$vehicle['year'] : null,
                isset($vehicle['price']) ? '$'.number_format((float) $vehicle['price'], 0, '.', ',').' MXN' : null,
                isset($vehicle['km']) ? number_format((int) $vehicle['km']).' km' : null,
            ])));

            $lines[] = '';
            $lines[] = 'VEHÍCULO SELECCIONADO DESDE UNA TARJETA: Usa los datos verificados de la ficha consultada para acciones como "cotizar este auto". '.$selectedSummary.'. No pidas nuevamente el precio si ya está disponible en esta ficha.';
        }

        return implode("\n", $lines);
    }

    /**
     * Respaldo determinista cuando OpenAI no está configurado o falla temporalmente.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     * @return array{
     *     reply: string,
     *     cars: array<int, array<string, mixed>>,
     *     financing: array<string, mixed>|null,
     *     quickReplies: array<int, string>,
     *     catalogUrl: string|null,
     *     links: array<int, array{label: string, url: string}>,
     *     source: 'ai'|'fallback'
     * }
     */
    private function fallbackReply(array $messages, array $context, ?User $user): array
    {
        $lastUser = collect($messages)->reverse()->firstWhere('role', 'user');
        $text = trim((string) ($lastUser['content'] ?? ''));
        $lower = Str::lower(Str::ascii($text));
        $infoTopic = $this->extractInfoTopic($lower);
        $technicalTopic = $this->extractTechnicalTopic($lower);

        $wantsFinancing = preg_match('/\b(credito|financiar|financiamiento|mensualidad|enganche|tasa|banco|financiera|plazo|precalificar|cotizar)\b/', $lower) === 1;

        if ($infoTopic !== null && ! $wantsFinancing) {
            $info = $this->tools->getWecarInfo(['topic' => $infoTopic]);
            $payload = $info['modelPayload'];

            return [
                'reply' => (string) ($payload['summary'] ?? 'Puedo ayudarte con los servicios y el catálogo de WeCar.'),
                'cars' => [],
                'financing' => null,
                'quickReplies' => [
                    'Buscar autos en el catálogo',
                    'Comparar vehículos',
                    'Simular financiamiento',
                ],
                'catalogUrl' => null,
                'links' => is_array($payload['links'] ?? null) ? $payload['links'] : [],
                'source' => 'fallback',
            ];
        }

        if ($technicalTopic !== null && ! $wantsFinancing) {
            $technical = $this->tools->getTechnicalAutoInfo([
                'topic' => $technicalTopic,
                'question' => $text,
                'brand' => $context['car_brand'] ?? null,
                'model' => $context['car_model'] ?? null,
                'year' => $context['car_year'] ?? null,
            ]);
            $payload = $technical['modelPayload'];
            $guidance = is_array($payload['guidance'] ?? null) ? $payload['guidance'] : [];
            $replyParts = array_merge(
                [(string) ($payload['summary'] ?? '')],
                array_map(static fn (mixed $item): string => '• '.(string) $item, $guidance),
                [(string) ($payload['disclaimer'] ?? '')],
            );

            return [
                'reply' => trim(implode("\n", array_filter($replyParts))),
                'cars' => [],
                'financing' => null,
                'quickReplies' => [
                    'Buscar autos relacionados en el catálogo',
                    '¿Qué revisar antes de comprarlo?',
                    'Cotizar financiamiento',
                ],
                'catalogUrl' => route('comprar'),
                'links' => [],
                'source' => 'fallback',
            ];
        }

        if ($wantsFinancing) {
            $selectedPrice = data_get($context, 'selected_vehicle.price');
            $price = is_numeric($selectedPrice) && (float) $selectedPrice > 0
                ? (float) $selectedPrice
                : (isset($context['car_price']) && is_numeric($context['car_price']) && (float) $context['car_price'] > 0
                    ? (float) $context['car_price']
                    : null);

            if (preg_match('/\$?\s*(\d{1,3}(?:,\d{3})+|\d{5,7})\b/', $text, $match)) {
                $parsed = (float) str_replace(',', '', $match[1]);
                if ($parsed >= 50000 && $parsed <= 5000000) {
                    $price = $parsed;
                }
            }

            if ($price === null) {
                return [
                    'reply' => 'Para simular un crédito necesito el precio del auto o que me indiques qué vehículo del catálogo quieres cotizar.',
                    'cars' => [],
                    'financing' => null,
                    'quickReplies' => [
                        'Buscar autos por presupuesto',
                        'Cotizar este auto',
                        '¿Qué requisitos piden?',
                    ],
                    'catalogUrl' => route('comprar'),
                    'links' => [],
                    'source' => 'fallback',
                ];
            }

            $downPct = 20;
            if (preg_match('/(\d{2})\s*%/', $text, $pctMatch)) {
                $downPct = max(10, min(80, (int) $pctMatch[1]));
            }

            $term = 48;
            if (preg_match('/\b(12|24|36|48|60|72)\s*(?:meses|m)\b/i', $lower, $termMatch)) {
                $term = (int) $termMatch[1];
            }

            $result = $this->tools->simulateFinancing([
                'price' => $price,
                'year' => data_get($context, 'selected_vehicle.year', $context['car_year'] ?? ((int) date('Y') - 3)),
                'brand' => data_get($context, 'selected_vehicle.brand', $context['car_brand'] ?? ''),
                'model' => data_get($context, 'selected_vehicle.model', $context['car_model'] ?? ''),
                'down_payment_pct' => $downPct,
                'term_months' => $term,
            ], $user);

            $fin = $result['financing'];

            return [
                'reply' => 'Calculé una cotización estimada para un auto de $'.number_format($fin['price'], 0, '.', ',').' MXN con '.$fin['downPaymentPct'].'% de enganche a '.$fin['termMonths'].' meses. Revisa las mejores opciones de financieras aquí abajo y dime si quieres ajustar enganche, plazo o ingreso mensual.',
                'cars' => [],
                'financing' => $fin,
                'quickReplies' => $this->suggestQuickReplies([], $fin, $context),
                'catalogUrl' => null,
                'links' => [],
                'source' => 'fallback',
            ];
        }

        $searchArgs = $this->extractBasicSearchArgs($text);
        $inventory = $this->tools->searchInventory($searchArgs);
        $cars = array_slice($inventory['cars'], 0, 4);
        $total = (int) ($inventory['modelPayload']['combined_total'] ?? count($cars));

        $reply = $cars !== []
            ? 'Encontré '.$total.' opciones disponibles en nuestro catálogo. Aquí tienes las más relevantes; puedes abrir cualquier ficha o pedirme cotizar su financiamiento.'
            : 'No encontré coincidencias exactas para "'.$text.'" en el inventario guardado. Dime tu presupuesto aproximado, ciudad o tipo de auto (SUV, Sedán, Pickup) y te sugiero las mejores opciones.';

        return [
            'reply' => $reply,
            'cars' => $cars,
            'financing' => null,
            'quickReplies' => $this->suggestQuickReplies($cars, null, $context),
            'catalogUrl' => $inventory['catalogUrl'],
            'links' => [],
            'source' => 'fallback',
        ];
    }

    private function extractInfoTopic(string $text): ?string
    {
        return match (true) {
            preg_match('/\b(que es wecar|qué es wecar|servicios|que ofrecen|qué ofrecen|como funciona|cómo funciona)\b/', $text) === 1 => 'services',
            preg_match('/\b(comprar|compras|cat[aá]logo|inventario)\b/', $text) === 1 => 'buy',
            preg_match('/\b(vender|venta|publicar|publicacion|publicación)\b/', $text) === 1 => 'sell',
            preg_match('/\b(certificacion|certificación|inspeccion|inspección)\b/', $text) === 1 => 'certifications',
            preg_match('/\b(garantia|garantía)\b/', $text) === 1 => 'warranty',
            preg_match('/\b(agencia|agencias)\b/', $text) === 1 => 'agencies',
            preg_match('/\b(comparador|comparar autos|comparar vehiculos|comparar vehículos)\b/', $text) === 1 => 'comparison',
            preg_match('/\b(contacto|contactar|soporte|ayuda)\b/', $text) === 1 => 'contact',
            default => null,
        };
    }

    private function extractTechnicalTopic(string $text): ?string
    {
        return match (true) {
            preg_match('/\b(aceite|mantenimiento|servicio|afinacion|afinación|filtro|frenos|llantas|bateria|batería)\b/', $text) === 1 => 'maintenance',
            preg_match('/\b(motor|caballos|torque|cilindros|turbo|sobrecalentamiento)\b/', $text) === 1 => 'engine',
            preg_match('/\b(transmision|transmisión|cvt|automatica|automática|manual|embrague|caja)\b/', $text) === 1 => 'transmission',
            preg_match('/\b(testigo|testigos|tablero|check engine|luz de aceite|luz de temperatura)\b/', $text) === 1 => 'warning_lights',
            preg_match('/\b(revisar|revision|revisión|inspeccion|inspección|comprar usado|compra de usado|prueba de manejo)\b/', $text) === 1 => 'buying_inspection',
            preg_match('/\b(hibrido|híbrido|electrico|eléctrico|bateria de traccion|cargar)\b/', $text) === 1 => 'hybrid_electric',
            preg_match('/\b(consumo|rendimiento|gasolina por litro|km\/l|kilometros por litro)\b/', $text) === 1 => 'fuel_economy',
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function extractBasicSearchArgs(string $text): array
    {
        return $this->tools->parseSearchQuery($text);
    }

    /**
     * @param  array<mixed>  $cars
     * @param  array<string, mixed>|null  $financing
     * @param  array<string, mixed>  $context
     * @return array<int, string>
     */
    private function suggestQuickReplies(array $cars, ?array $financing, array $context): array
    {
        if ($financing !== null) {
            return [
                'Simular con 30% de enganche',
                'Probar a 60 meses',
                '¿Qué requisitos piden los bancos?',
            ];
        }

        if ($cars !== []) {
            $first = array_values($cars)[0];
            $title = (string) ($first['title'] ?? 'la primera opción');

            return [
                'Cotizar crédito para '.Str::limit($title, 28, ''),
                'Ver opciones más económicas',
                '¿Qué bancos tienen mejor tasa?',
            ];
        }

        if (! empty($context['car_slug'])) {
            return [
                'Cotizar crédito para este auto',
                'Buscar autos similares más baratos',
                '¿Qué enganche mínimo piden?',
            ];
        }

        return [
            'Busco SUV automática hasta $400,000',
            'Simular crédito con $60,000 de enganche',
            '¿Qué financieras aceptan autos 2018?',
        ];
    }
}
