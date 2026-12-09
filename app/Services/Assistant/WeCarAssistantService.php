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
     *     source: 'ai'|'fallback'
     * }
     */
    public function chat(array $messages, array $context = [], ?User $user = null): array
    {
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
                    $replyText = trim((string) ($assistantMessage['content'] ?? ''));

                    if ($replyText === '') {
                        $replyText = 'Listo, aquí tienes las opciones encontradas para tu consulta.';
                    }

                    return [
                        'reply' => $replyText,
                        'cars' => array_slice(array_values($collectedCars), 0, 4),
                        'financing' => $collectedFinancing,
                        'quickReplies' => $this->suggestQuickReplies($collectedCars, $collectedFinancing, $context),
                        'catalogUrl' => $catalogUrl,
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
     */
    private function systemPrompt(array $context): string
    {
        $lines = [
            'Eres **WeCar IA**, el asesor experto en compra y financiamiento automotriz de WeCar en México.',
            'Tu objetivo es guiar al usuario de forma cercana, clara y profesional en español de México para:',
            '1) Encontrar autos reales disponibles en el catálogo de WeCar usando `search_inventory` y `get_car_details`.',
            '2) Asesorar sobre financiamiento automotriz, mensualidades, enganches, precalificación y políticas de bancos/financieras usando `simulate_financing` y `list_financieras_policies`.',
            '',
            'REGLAS ESTRICTAS:',
            '- NUNCA inventes autos, precios, kilometrajes, links, tasas ni financieras. Usa SIEMPRE las herramientas disponibles.',
            '- Presenta todos los vehículos recomendados de forma unificada como parte del catálogo disponible en WeCar; NO menciones "externos" ni nombres de plataformas de terceros en tus respuestas.',
            '- Si el usuario busca autos y no hay coincidencias exactas con todos sus filtros, intenta una búsqueda más flexible (por ejemplo quitando ciudad o ampliando un poco presupuesto/año) y explica las mejores alternativas disponibles.',
            '- Cuando muestres resultados de autos o simulación financiera, recuerda que la interfaz ya renderiza tarjetas visuales debajo de tu mensaje; por eso mantén tu texto breve, claro y accionable (3 a 6 líneas o bullets cortos), destacando por qué convienen las opciones y qué siguiente paso recomiendas.',
            '- Para financiamiento, si el usuario solo te da precio/auto, ejecuta `simulate_financing` como estimado referencial y ofrece personalizar la precalificación preguntando su enganche deseado, plazo o ingreso mensual aproximado.',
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
     *     source: 'ai'|'fallback'
     * }
     */
    private function fallbackReply(array $messages, array $context, ?User $user): array
    {
        $lastUser = collect($messages)->reverse()->firstWhere('role', 'user');
        $text = trim((string) ($lastUser['content'] ?? ''));
        $lower = Str::lower(Str::ascii($text));

        $wantsFinancing = preg_match('/\b(credito|financiar|financiamiento|mensualidad|enganche|tasa|banco|financiera|plazo|precalificar|cotizar)\b/', $lower) === 1;

        if ($wantsFinancing) {
            $price = isset($context['car_price']) && is_numeric($context['car_price']) && (float) $context['car_price'] > 0
                ? (float) $context['car_price']
                : 300000.0;

            if (preg_match('/\$?\s*(\d{1,3}(?:,\d{3})+|\d{5,7})\b/', $text, $match)) {
                $parsed = (float) str_replace(',', '', $match[1]);
                if ($parsed >= 50000 && $parsed <= 5000000) {
                    $price = $parsed;
                }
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
                'year' => $context['car_year'] ?? ((int) date('Y') - 3),
                'brand' => $context['car_brand'] ?? '',
                'model' => $context['car_model'] ?? '',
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
            'source' => 'fallback',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractBasicSearchArgs(string $text): array
    {
        $args = [];
        $lower = Str::lower(Str::ascii($text));

        if (preg_match('/\b(?:hasta|maximo|menos de)\s*\$?\s*(\d{1,3}(?:,\d{3})+|\d+)\s*(mil|k)?\b/', $lower, $match)) {
            $val = (float) str_replace(',', '', $match[1]);
            if (! empty($match[2])) {
                $val *= 1000;
            }
            if ($val >= 25000) {
                $args['max_price'] = $val;
            }
        }

        if (preg_match('/\b(20[0-2]\d)\b/', $lower, $yearMatch)) {
            $args['min_year'] = (int) $yearMatch[1];
        }

        foreach (['suv' => 'SUV', 'sedan' => 'Sedán', 'pickup' => 'Pickup', 'hatchback' => 'Hatchback'] as $needle => $label) {
            if (str_contains($lower, $needle)) {
                $args['body'] = $label;
                break;
            }
        }

        if ($args === [] && $text !== '') {
            $args['q'] = $text;
        }

        return $args;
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
