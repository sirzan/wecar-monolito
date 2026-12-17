<?php

namespace App\Services;

use App\Models\CarBrand;
use App\Models\CarModel;
use Illuminate\Support\Str;

class VehicleSearchQueryParser
{
    /** @var array<string, string> */
    private const BRAND_ALIASES = [
        'vw' => 'volkswagen',
        'chevy' => 'chevrolet',
        'mb' => 'mercedes-benz',
        'mercedes benz' => 'mercedes-benz',
    ];

    /** @var array<string, string> */
    private const CITIES = [
        'cdmx' => 'CDMX',
        'ciudad de mexico' => 'Ciudad de México',
        'monterrey' => 'Monterrey',
        'guadalajara' => 'Guadalajara',
        'queretaro' => 'Querétaro',
        'puebla' => 'Puebla',
        'tijuana' => 'Tijuana',
        'merida' => 'Mérida',
        'cancun' => 'Cancún',
        'toluca' => 'Toluca',
        'chihuahua' => 'Chihuahua',
        'saltillo' => 'Saltillo',
    ];

    /** @var array<int, string> */
    private const STOP_WORDS = [
        'a', 'al', 'auto', 'autos', 'busco', 'carro', 'carros', 'coche', 'coches',
        'con', 'de', 'del', 'disponible', 'disponibles', 'el', 'en', 'encontrar',
        'hay', 'la', 'las', 'los', 'me', 'muestra', 'mostrar', 'necesito', 'opcion',
        'opciones', 'para', 'por', 'que', 'quiero', 'test', 'tienes', 'un', 'una',
        'vehiculo', 'vehiculos', 'venta', 'ver', 'y',
    ];

    /**
     * @return array<string, mixed>
     */
    public function parse(string $text): array
    {
        $working = $this->normalize($text);
        $filters = [];

        if ($working === '') {
            return $filters;
        }

        $this->extractPriceFilters($working, $filters);
        $this->extractYearFilters($working, $filters);
        $this->extractMileageFilter($working, $filters);

        $brand = $this->resolveBrand($working);
        $brandId = $brand?->getKey();

        if ($brand !== null) {
            $filters['brand'] = $brand->slug;
            $working = $this->removePhrase($working, $brand->name);

            foreach (self::BRAND_ALIASES as $alias => $slug) {
                if ($slug === $brand->slug) {
                    $working = $this->removePhrase($working, $alias);
                }
            }
        }

        $model = $this->resolveModel($working, $brandId);

        if ($model !== null) {
            $filters['model'] = $model->getKey();
            $working = $this->removePhrase($working, $model->name);
        }

        foreach (self::CITIES as $needle => $label) {
            if (preg_match('/\b(?:en\s+)?'.preg_quote($needle, '/').'\b/u', $working) === 1) {
                $filters['city'] = $label;
                $working = $this->removePhrase($working, $needle);
                break;
            }
        }

        foreach ([
            'automatic' => 'Automática',
            'automatica' => 'Automática',
            'cvt' => 'CVT',
            'estandar' => 'Manual',
            'manual' => 'Manual',
            'mecanico' => 'Manual',
            'mecanica' => 'Manual',
        ] as $needle => $value) {
            if (str_contains($working, $needle)) {
                $filters['transmission'] = $value;
                $working = str_replace($needle, ' ', $working);
                break;
            }
        }

        foreach ([
            'suv' => 'SUV',
            'sedan' => 'Sedán',
            'pickup' => 'Pickup',
            'hatchback' => 'Hatchback',
            'coupe' => 'Coupé',
            'van' => 'Van',
        ] as $needle => $value) {
            if (str_contains($working, $needle)) {
                $filters['body'] = $value;
                $working = str_replace($needle, ' ', $working);
                break;
            }
        }

        foreach ([
            'hibrido' => 'Híbrido',
            'hybrid' => 'Híbrido',
            'electrico' => 'Eléctrico',
            'electric' => 'Eléctrico',
            'diesel' => 'Diésel',
        ] as $needle => $value) {
            if (str_contains($working, $needle)) {
                $filters['fuel'] = $value;
                $working = str_replace($needle, ' ', $working);
                break;
            }
        }

        $tokens = array_values(array_filter(
            preg_split('/\s+/', $working) ?: [],
            fn (string $token): bool => mb_strlen($token) >= 2
                && ! in_array($token, self::STOP_WORDS, true)
                && ! preg_match('/^(19|20)\d{2}$/', $token)
                && ! is_numeric($token),
        ));

        if ($tokens !== []) {
            $filters['q'] = implode(' ', $tokens);
        }

        return $filters;
    }

    private function normalize(string $text): string
    {
        $normalized = Str::lower(Str::ascii($text));
        $normalized = str_replace(['_', '-', '/', ','], ' ', $normalized);
        $normalized = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $normalized);
        $normalized = (string) preg_replace('/\bclase\s+([a-z])\b/u', '$1 class', $normalized);

        return trim((string) preg_replace('/\s+/', ' ', $normalized));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function extractPriceFilters(string &$working, array &$filters): void
    {
        if (preg_match('/\b(?:hasta|maximo|max|menos\s+de|tope(?:\s+de)?)\s*\$?\s*(\d{1,3}(?:,\d{3})+|\d+(?:\.\d+)?)\s*(mil|k)?\b/u', $working, $match) === 1) {
            $price = $this->parseAmount($match[1], $match[2] ?? '');

            if ($price !== null) {
                $filters['max_price'] = $price;
                $working = str_replace($match[0], ' ', $working);
            }
        }

        if (preg_match('/\b(?:desde|minimo|min|mas\s+de|arriba\s+de)\s*\$?\s*(\d{1,3}(?:,\d{3})+|\d+(?:\.\d+)?)\s*(mil|k)?\b/u', $working, $match) === 1) {
            $price = $this->parseAmount($match[1], $match[2] ?? '');

            if ($price !== null) {
                $filters['min_price'] = $price;
                $working = str_replace($match[0], ' ', $working);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function extractYearFilters(string &$working, array &$filters): void
    {
        if (preg_match('/\b(19\d{2}|20\d{2})\s*(?:a|-|al|hasta)\s*(19\d{2}|20\d{2})\b/u', $working, $match) === 1) {
            $filters['min_year'] = min((int) $match[1], (int) $match[2]);
            $filters['max_year'] = max((int) $match[1], (int) $match[2]);
            $working = str_replace($match[0], ' ', $working);

            return;
        }

        if (preg_match('/\b(19\d{2}|20\d{2})\b/u', $working, $match) === 1) {
            $filters['min_year'] = (int) $match[1];
            $filters['max_year'] = (int) $match[1];
            $working = str_replace($match[0], ' ', $working);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function extractMileageFilter(string &$working, array &$filters): void
    {
        if (preg_match('/\b(?:hasta|maximo|menos\s+de)\s*(\d{1,3}(?:,\d{3})+|\d+)\s*(mil|k)?\s*km\b/u', $working, $match) !== 1) {
            return;
        }

        $mileage = $this->parseAmount($match[1], $match[2] ?? '');

        if ($mileage !== null) {
            $filters['max_km'] = $mileage;
            $working = str_replace($match[0], ' ', $working);
        }
    }

    private function parseAmount(string $value, string $unit): ?int
    {
        $amount = (float) str_replace(',', '', $value);

        if (in_array($unit, ['mil', 'k'], true)) {
            $amount *= 1000;
        }

        return $amount > 0 ? (int) round($amount) : null;
    }

    private function resolveBrand(string $working): ?CarBrand
    {
        $brands = CarBrand::query()->orderByRaw('length(name) desc')->get(['id', 'name', 'slug']);

        foreach (self::BRAND_ALIASES as $alias => $slug) {
            $brand = $brands->firstWhere('slug', $slug);

            if ($brand !== null && preg_match('/\b'.preg_quote($alias, '/').'\b/u', $working) === 1) {
                return $brand;
            }
        }

        foreach ($brands as $brand) {
            $needle = $this->normalize((string) $brand->name);

            if ($needle !== '' && str_contains(' '.$working.' ', ' '.$needle.' ')) {
                return $brand;
            }
        }

        return null;
    }

    private function resolveModel(string $working, ?string $brandId): ?CarModel
    {
        $models = CarModel::query()
            ->when($brandId !== null, fn ($query) => $query->where('brand_id', $brandId))
            ->orderByRaw('length(name) desc')
            ->get(['id', 'brand_id', 'name', 'slug']);

        foreach ($models as $model) {
            $needle = $this->normalize((string) $model->name);

            if ($needle !== '' && str_contains(' '.$working.' ', ' '.$needle.' ')) {
                return $model;
            }
        }

        return null;
    }

    private function removePhrase(string $working, string $phrase): string
    {
        $normalized = $this->normalize($phrase);

        if ($normalized === '') {
            return $working;
        }

        return trim((string) preg_replace('/\b'.preg_quote($normalized, '/').'\b/u', ' ', $working));
    }
}
