<?php

namespace App\Services;

use App\Models\Financiera;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinancieraPolicyService
{
    private const POLICY_TTL_DAYS = 7;

    private const MISS_TTL_MINUTES = 30;

    private const MAX_SUMMARY_CHARS = 1400;

    public function bumpCatalogVersion(): void
    {
        $current = (int) Cache::get('financieras:version', 1);
        Cache::forever('financieras:version', $current + 1);
    }

    public function catalogVersion(): int
    {
        return (int) Cache::get('financieras:version', 1);
    }

    public function isSafePublicUrl(?string $url): bool
    {
        if (! is_string($url) || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (
            $host === 'localhost'
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.localhost')
        ) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.');
    }

    /**
     * Sincroniza las políticas de una financiera desde su URL oficial o, si está vacía,
     * buscando automáticamente con Firecrawl e IA.
     */
    public function sync(Financiera $financiera, bool $force = false): ?string
    {
        $hasFreshSummary = filled($financiera->politicas_resumen)
            && $financiera->politicas_synced_at !== null
            && $financiera->politicas_synced_at->greaterThan(now()->subDays(self::POLICY_TTL_DAYS));

        if (! $force && $hasFreshSummary) {
            return $financiera->politicas_resumen;
        }

        $missKey = 'financiera-policy-miss:'.$financiera->getKey();

        if (! $force && Cache::has($missKey)) {
            return $financiera->politicas_resumen;
        }

        $url = filled($financiera->politicas_url) ? trim((string) $financiera->politicas_url) : null;

        if ($url !== null && ! $this->isSafePublicUrl($url)) {
            if ($force) {
                throw ValidationException::withMessages([
                    'politicas_url' => 'La URL de políticas debe ser una dirección pública válida (http o https).',
                ]);
            }

            return $financiera->politicas_resumen;
        }

        $discoveredUrl = null;
        $rawText = '';

        if ($url !== null) {
            $rawText = $this->fetchUrlContent($url);
        } else {
            $searchResult = $this->searchPoliciesWithFirecrawl($financiera->nombre);
            $rawText = $searchResult['text'];
            $discoveredUrl = $searchResult['url'];
        }

        $summary = null;

        if ($rawText !== '') {
            $summary = $this->summarizeWithOpenAi($financiera->nombre, $rawText, $url ?? $discoveredUrl)
                ?? $this->compactText($rawText, self::MAX_SUMMARY_CHARS);
        } elseif ($url === null) {
            $summary = $this->discoverPoliciesWithOpenAi($financiera->nombre);
        }

        if (! filled($summary)) {
            Cache::put($missKey, true, now()->addMinutes(self::MISS_TTL_MINUTES));

            return $financiera->politicas_resumen;
        }

        $updates = [
            'politicas_resumen' => $summary,
            'politicas_synced_at' => now(),
        ];

        if ($url === null && $discoveredUrl !== null && $this->isSafePublicUrl($discoveredUrl)) {
            $updates['politicas_url'] = $discoveredUrl;
        }

        if ($financiera->exists) {
            $financiera->update($updates);
        } else {
            $financiera->forceFill($updates);
        }

        Cache::forget($missKey);
        $this->bumpCatalogVersion();

        return $summary;
    }

    /**
     * Enriquecimiento acotado en tiempo de evaluación para financieras principales sin políticas cacheadas.
     *
     * @param  Collection<int, Financiera>  $financieras
     */
    public function ensurePoliciesForEvaluation(Collection $financieras, int $maxLookups = 3): void
    {
        $hasAiOrScraper = filled(config('services.firecrawl.key')) || filled(config('services.openai.key'));

        if (! $hasAiOrScraper) {
            return;
        }

        $lookups = 0;

        foreach ($financieras as $financiera) {
            if ($lookups >= $maxLookups) {
                break;
            }

            $needsSync = blank($financiera->politicas_resumen)
                || $financiera->politicas_synced_at === null
                || $financiera->politicas_synced_at->lessThanOrEqualTo(now()->subDays(self::POLICY_TTL_DAYS));

            if (! $needsSync) {
                continue;
            }

            if (Cache::has('financiera-policy-miss:'.$financiera->getKey())) {
                continue;
            }

            $lookups++;

            try {
                $this->sync($financiera, false);
            } catch (\Throwable $exception) {
                Log::warning('Failed to auto-sync financiera policies', [
                    'financiera' => $financiera->slug,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function fetchUrlContent(string $url): string
    {
        $firecrawlKey = (string) config('services.firecrawl.key');

        if ($firecrawlKey !== '') {
            try {
                $response = Http::withToken($firecrawlKey)
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->post('https://api.firecrawl.dev/v2/scrape', [
                        'url' => $url,
                        'formats' => ['markdown'],
                        'onlyMainContent' => true,
                    ]);

                if ($response->successful()) {
                    $markdown = (string) ($response->json('data.markdown') ?? $response->json('markdown') ?? '');

                    if (trim($markdown) !== '') {
                        return $this->cleanText($markdown);
                    }
                }
            } catch (\Throwable $exception) {
                Log::warning('Firecrawl scrape failed for financiera policy URL', [
                    'url' => $url,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        try {
            $response = Http::connectTimeout(4)
                ->timeout(10)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; WecarBot/1.0)',
                    'Accept' => 'text/html,application/xhtml+xml,text/plain',
                ])
                ->get($url);

            if (! $response->successful()) {
                return '';
            }

            $body = (string) $response->body();
            $body = (string) preg_replace('/<(script|style|noscript|svg|header|footer|nav)\b[^>]*>.*?<\/\1>/is', ' ', $body);

            return $this->cleanText(strip_tags($body));
        } catch (\Throwable $exception) {
            Log::warning('Direct HTTP fetch failed for financiera policy URL', [
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);

            return '';
        }
    }

    /**
     * @return array{text: string, url: ?string}
     */
    private function searchPoliciesWithFirecrawl(string $nombre): array
    {
        $firecrawlKey = (string) config('services.firecrawl.key');

        if ($firecrawlKey === '') {
            return ['text' => '', 'url' => null];
        }

        try {
            $response = Http::withToken($firecrawlKey)
                ->connectTimeout(5)
                ->timeout(16)
                ->post('https://api.firecrawl.dev/v2/search', [
                    'query' => trim($nombre).' crédito automotriz requisitos políticas tasas enganche México',
                    'limit' => 3,
                    'scrapeOptions' => [
                        'onlyMainContent' => true,
                        'formats' => ['markdown'],
                    ],
                ]);

            if (! $response->successful()) {
                return ['text' => '', 'url' => null];
            }

            $json = $response->json();
            $results = $json['data']['web'] ?? $json['web'] ?? $json['data'] ?? [];

            if (! is_array($results)) {
                return ['text' => '', 'url' => null];
            }

            $chunks = [];
            $bestUrl = null;

            foreach ($results as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $entryUrl = is_string($entry['url'] ?? null) ? trim($entry['url']) : null;

                if ($bestUrl === null && $entryUrl !== null && $this->isSafePublicUrl($entryUrl)) {
                    $bestUrl = $entryUrl;
                }

                $content = (string) ($entry['markdown'] ?? $entry['content'] ?? $entry['description'] ?? '');

                if (trim($content) !== '') {
                    $chunks[] = $this->cleanText($content);
                }
            }

            return [
                'text' => trim(implode("\n\n", $chunks)),
                'url' => $bestUrl,
            ];
        } catch (\Throwable $exception) {
            Log::warning('Firecrawl search failed for financiera policies', [
                'financiera' => $nombre,
                'error' => $exception->getMessage(),
            ]);

            return ['text' => '', 'url' => null];
        }
    }

    private function summarizeWithOpenAi(string $nombre, string $rawText, ?string $sourceUrl): ?string
    {
        $apiKey = (string) config('services.openai.key');

        if ($apiKey === '') {
            return null;
        }

        $excerpt = Str::limit($rawText, 6000, '');

        try {
            $response = Http::withToken($apiKey)
                ->connectTimeout(5)
                ->timeout(18)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'temperature' => 0.1,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Eres un analista de crédito automotriz en México. Extrae y resume de forma clara y concisa (máximo 1200 caracteres, en español) las políticas reales de crédito automotriz encontradas en el texto: requisitos del solicitante (edad, ingresos, antigüedad, buró), condiciones del vehículo (nuevos/seminuevos, antigüedad máxima, marcas), enganche, plazos, comisiones y documentos solicitados. No inventes datos que no estén en el texto.',
                        ],
                        [
                            'role' => 'user',
                            'content' => "Institución: {$nombre}\nURL fuente: ".($sourceUrl ?? 'Búsqueda web')."\n\nTexto extraído:\n{$excerpt}",
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $content = trim((string) $response->json('choices.0.message.content', ''));

            return $content !== '' ? Str::limit($content, self::MAX_SUMMARY_CHARS, '…') : null;
        } catch (\Throwable $exception) {
            Log::warning('OpenAI policy summarization failed', [
                'financiera' => $nombre,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function discoverPoliciesWithOpenAi(string $nombre): ?string
    {
        $apiKey = (string) config('services.openai.key');

        if ($apiKey === '') {
            return null;
        }

        try {
            $response = Http::withToken($apiKey)
                ->connectTimeout(5)
                ->timeout(18)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'temperature' => 0.2,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Eres un asesor experto en crédito automotriz en México. Resume en español (máximo 1000 caracteres) las políticas y requisitos públicos habituales del crédito automotriz de la institución indicada (edad, comprobación de ingresos, historial crediticio, antigüedad típica de vehículos seminuevos, documentación y seguros). Aclara al final que es información referencial sujeta a confirmación vigente de la institución.',
                        ],
                        [
                            'role' => 'user',
                            'content' => "Resume las políticas habituales de crédito automotriz en México de: {$nombre}",
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $content = trim((string) $response->json('choices.0.message.content', ''));

            return $content !== '' ? Str::limit($content, self::MAX_SUMMARY_CHARS, '…') : null;
        } catch (\Throwable $exception) {
            Log::warning('OpenAI policy discovery failed', [
                'financiera' => $nombre,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function cleanText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);
        $text = (string) preg_replace('/[ \t]+/u', ' ', $text);
        $text = (string) preg_replace('/\R{3,}/u', "\n\n", $text);

        return trim($text);
    }

    private function compactText(string $text, int $maxChars): string
    {
        $cleaned = $this->cleanText($text);

        return $cleaned !== '' ? Str::limit($cleaned, $maxChars, '…') : '';
    }
}
