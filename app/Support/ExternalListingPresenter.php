<?php

namespace App\Support;

use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\ExternalListing;
use Illuminate\Support\Str;

class ExternalListingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function car(ExternalListing $listing): array
    {
        $images = collect($listing->images ?? [])
            ->filter(fn ($image) => is_string($image) && $image !== '')
            ->unique()
            ->values();

        $raw = $listing->raw_data ?? [];
        $description = trim((string) ($raw['description'] ?? ''));

        if ($description === '') {
            $description = 'Anuncio publicado en '.$listing->source.'. Revisa los detalles y confirma la información directamente con el vendedor antes de cualquier pago.';
        }

        $catalog = self::resolveCatalogIdentity($listing);

        return [
            'id' => $listing->external_id,
            'slug' => $listing->slug,
            'title' => $listing->title,
            'brand' => $catalog['brand'],
            'brand_id' => $catalog['brand_id'],
            'model' => $catalog['model'],
            'model_id' => $catalog['model_id'],
            'version' => $catalog['version'],
            'version_id' => null,
            'year' => (int) ($listing->year ?? 0),
            'km' => $listing->mileage,
            'price' => (float) ($listing->price ?? 0),
            'previous_price' => null,
            'city' => $listing->location,
            'state' => null,
            'description' => $description,
            'image' => $images->first(),
            'gallery' => $images->all(),
            'transmission' => null,
            'fuel' => null,
            'body' => null,
            'color' => null,
            'interior_color' => null,
            'invoice_type' => null,
            'insurance_status' => null,
            'accepts_trade' => false,
            'status' => 'external',
            'status_label' => 'Externo',
            'owner_name' => $listing->source,
            'agency' => null,
            'published_at' => $listing->last_seen_at?->toIso8601String(),
            'url' => route('external.detail', $listing->slug),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function external(ExternalListing $listing): array
    {
        return [
            'sourceName' => $listing->source,
            'sourceUrl' => $listing->source_url,
            'lastSeenAt' => $listing->last_seen_at?->toIso8601String(),
            'stale' => $listing->isStale(),
            'priceAvailable' => $listing->price !== null && (float) $listing->price > 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function card(ExternalListing $listing): array
    {
        $images = collect($listing->images ?? [])
            ->filter(fn ($image) => is_string($image) && $image !== '')
            ->unique()
            ->values();

        $platform = collect(config('external_search.platforms', []))
            ->firstWhere('id', $listing->source);

        return [
            'id' => $listing->external_id,
            'slug' => $listing->slug,
            'url' => route('external.detail', $listing->slug),
            'title' => $listing->title,
            'price' => $listing->price !== null ? (float) $listing->price : null,
            'year' => $listing->year,
            'km' => $listing->mileage,
            'location' => $listing->location,
            'imageUrl' => $images->first(),
            'gallery' => $images->slice(1)->values()->all(),
            'sourceUrl' => $listing->source_url,
            'platformId' => $listing->source,
            'platformName' => (string) ($platform['name'] ?? $listing->source),
            'platformColor' => (string) ($platform['color'] ?? '#0f1729'),
            'platformInitials' => (string) ($platform['initials'] ?? strtoupper(substr($listing->source, 0, 2))),
        ];
    }

    /**
     * @return array{brand: ?string, brand_id: ?string, model: ?string, model_id: ?string, version: ?string}
     */
    private static function resolveCatalogIdentity(ExternalListing $listing): array
    {
        [$rawBrand, $rawModel] = self::resolveMakeAndModel($listing);
        $titleSlug = Str::slug((string) $listing->title);

        $brandRecord = null;

        if ($rawBrand !== null) {
            $brandSlug = Str::slug($rawBrand);
            $brandRecord = CarBrand::query()
                ->where('slug', $brandSlug)
                ->orWhereRaw('lower(name) = ?', [mb_strtolower($rawBrand)])
                ->first(['id', 'name', 'slug']);
        }

        $modelRecord = null;

        if ($brandRecord !== null) {
            $candidates = CarModel::query()
                ->where('brand_id', $brandRecord->getKey())
                ->get(['id', 'name', 'slug']);

            $modelSlug = $rawModel !== null ? Str::slug($rawModel) : '';
            $bestLength = 0;

            foreach ($candidates as $candidate) {
                $candidateSlug = Str::slug($candidate->slug ?: $candidate->name);

                if ($candidateSlug === '') {
                    continue;
                }

                $matchesModel = $modelSlug !== ''
                    && ($modelSlug === $candidateSlug || str_starts_with($modelSlug, $candidateSlug.'-') || str_contains($modelSlug, $candidateSlug));
                $matchesTitle = $titleSlug !== '' && preg_match('/(?:^|-)'.preg_quote($candidateSlug, '/').'(?:-|$)/', $titleSlug) === 1;

                if (($matchesModel || $matchesTitle) && strlen($candidateSlug) > $bestLength) {
                    $modelRecord = $candidate;
                    $bestLength = strlen($candidateSlug);
                }
            }
        }

        $brandName = $brandRecord?->name ?? $rawBrand;
        $modelName = $modelRecord?->name ?? $rawModel;
        $version = self::extractVersionFromTitle((string) $listing->title, $brandName, $modelName);

        return [
            'brand' => $brandName,
            'brand_id' => $brandRecord?->getKey(),
            'model' => $modelName,
            'model_id' => $modelRecord?->getKey(),
            'version' => $version,
        ];
    }

    private static function extractVersionFromTitle(string $title, ?string $brand, ?string $model): ?string
    {
        $clean = trim($title);

        if ($clean === '' || $brand === null || $model === null) {
            return null;
        }

        $clean = (string) preg_replace('/^(?:ver|autos?|seminuevos?)\s+/iu', '', $clean);
        $clean = (string) preg_replace('/\b(19|20)\d{2}\b/u', ' ', $clean);

        foreach ([$brand, $model] as $phrase) {
            $escaped = preg_quote(trim($phrase), '/');

            if ($escaped !== '') {
                $clean = (string) preg_replace('/\b'.$escaped.'\b/iu', ' ', $clean);
            }
        }

        $clean = (string) preg_replace('/\b(?:usado|usados|seminuevo|seminuevos|en venta|color\s+\S+|precio\b.*$)/iu', ' ', $clean);
        $clean = (string) preg_replace('/[()|·•,]+/u', ' ', $clean);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean), " \t\n\r\0\x0B-");

        if ($clean === '' || mb_strlen($clean) < 2 || mb_strlen($clean) > 60) {
            return null;
        }

        return $clean;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolveMakeAndModel(ExternalListing $listing): array
    {
        $brand = filled($listing->make) ? trim((string) $listing->make) : null;
        $model = filled($listing->model) ? trim((string) $listing->model) : null;

        if ($brand !== null && $model !== null) {
            return [$brand, $model];
        }

        $cleanTitle = preg_replace('/\b(19|20)\d{2}\b/u', ' ', (string) $listing->title) ?? '';
        $cleanTitle = preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $cleanTitle) ?? '';
        $tokens = array_values(array_filter(
            preg_split('/\s+/u', trim($cleanTitle)) ?: [],
            static fn (string $token): bool => $token !== '' && ! in_array(mb_strtolower($token), ['en', 'venta', 'usado', 'usados', 'seminuevo', 'seminuevos', 'auto', 'autos'], true),
        ));

        if ($brand === null && isset($tokens[0])) {
            $brand = $tokens[0];
        }

        if ($model === null) {
            $remaining = array_values(array_filter(
                $tokens,
                static fn (string $token): bool => $brand === null || mb_strtolower($token) !== mb_strtolower($brand),
            ));

            if (isset($remaining[0])) {
                $model = $remaining[0];
            }
        }

        return [$brand, $model];
    }
}
