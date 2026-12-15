<?php

namespace Database\Seeders;

use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarStatus;
use App\Models\CarVersion;
use App\Models\ExternalListing;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoCarsSeeder extends Seeder
{
    public function run(): void
    {
        $status = CarStatus::query()->firstOrCreate(['name' => 'en_venta'], ['label' => 'En venta']);
        $owner = User::query()->first() ?? User::factory()->create(['name' => 'Vendedor Demo', 'email' => 'demo@wecar.mx']);

        $images = [
            '/images/sentra-2026.jpg',
            '/images/hero-car-sunset.jpg',
            '/images/hero-verano.webp',
            '/images/quote-car.jpg',
            '/images/nosotros-team.jpg',
        ];

        $demo = [
            ['brand' => 'chevrolet', 'model' => 'aveo', 'version' => 'LT', 'year' => 2022, 'km' => 42000, 'price' => 248900, 'city' => 'Monterrey, NL', 'state' => 'Nuevo León', 'transmission' => 'Automática', 'fuel' => 'Gasolina', 'body' => 'Sedán', 'color' => 'Blanco', 'featured' => true],
            ['brand' => 'chevrolet', 'model' => 'tracker', 'version' => 'LT', 'year' => 2023, 'km' => 28500, 'price' => 379900, 'city' => 'Monterrey, NL', 'state' => 'Nuevo León', 'transmission' => 'Automática', 'fuel' => 'Gasolina', 'body' => 'SUV', 'color' => 'Gris', 'featured' => true],
            ['brand' => 'mitsubishi', 'model' => 'mirage', 'version' => 'GLS', 'year' => 2021, 'km' => 51000, 'price' => 215000, 'city' => 'Guadalajara, JAL', 'state' => 'Jalisco', 'transmission' => 'CVT', 'fuel' => 'Gasolina', 'body' => 'Hatchback', 'color' => 'Rojo', 'featured' => false],
            ['brand' => 'dodge', 'model' => 'attitude', 'version' => 'SE', 'year' => 2022, 'km' => 36000, 'price' => 232000, 'city' => 'CDMX', 'state' => 'CDMX', 'transmission' => 'Manual', 'fuel' => 'Gasolina', 'body' => 'Sedán', 'color' => 'Azul', 'featured' => true],
            ['brand' => 'baic', 'model' => 'x35', 'version' => 'Comfort', 'year' => 2023, 'km' => 19800, 'price' => 329000, 'city' => 'Querétaro, QRO', 'state' => 'Querétaro', 'transmission' => 'Automática', 'fuel' => 'Gasolina', 'body' => 'SUV', 'color' => 'Plata', 'featured' => false],
            ['brand' => 'nissan', 'model' => 'sentra', 'version' => 'Sense', 'year' => 2023, 'km' => 22400, 'price' => 398500, 'city' => 'Monterrey, NL', 'state' => 'Nuevo León', 'transmission' => 'CVT', 'fuel' => 'Gasolina', 'body' => 'Sedán', 'color' => 'Negro', 'featured' => true],
            ['brand' => 'volkswagen', 'model' => 'jetta', 'version' => 'Trendline', 'year' => 2022, 'km' => 39000, 'price' => 365000, 'city' => 'Puebla, PUE', 'state' => 'Puebla', 'transmission' => 'Automática', 'fuel' => 'Gasolina', 'body' => 'Sedán', 'color' => 'Blanco', 'featured' => false],
            ['brand' => 'toyota', 'model' => 'corolla', 'version' => 'LE', 'year' => 2022, 'km' => 31000, 'price' => 389900, 'city' => 'CDMX', 'state' => 'CDMX', 'transmission' => 'CVT', 'fuel' => 'Gasolina', 'body' => 'Sedán', 'color' => 'Gris', 'featured' => true],
        ];

        $phones = ['8112345678', '8123456789', '8134567890', '8145678901'];

        foreach ($demo as $index => $data) {
            $brand = CarBrand::query()->where('slug', $data['brand'])->first();

            if (! $brand) {
                $brand = CarBrand::query()->first();
            }

            $modelQuery = CarModel::query()->where('brand_id', $brand?->getKey());
            $model = (clone $modelQuery)->where('slug', $data['model'])->first()
                ?? (clone $modelQuery)->where('name', 'like', '%'.$data['model'].'%')->first()
                ?? (clone $modelQuery)->first()
                ?? CarModel::query()->first();

            $version = null;

            if ($model) {
                $version = CarVersion::query()
                    ->where('model_id', $model->getKey())
                    ->where('year', $data['year'])
                    ->first()
                    ?? CarVersion::query()->where('model_id', $model->getKey())->first();
            }

            if (! $brand || ! $model || ! $version) {
                continue;
            }

            $gallery = [
                $images[$index % count($images)],
                $images[($index + 1) % count($images)],
                $images[($index + 2) % count($images)],
            ];

            Car::query()->updateOrCreate(
                ['slug' => 'demo-'.$brand->slug.'-'.$model->slug.'-'.$data['year']],
                [
                    'owner_id' => $owner->getKey(),
                    'agency_id' => null,
                    'brand_id' => $brand->getKey(),
                    'model_id' => $model->getKey(),
                    'version_id' => $version->getKey(),
                    'status_id' => $status->getKey(),
                    'year' => $data['year'],
                    'km' => $data['km'],
                    'price' => $data['price'],
                    'city' => $data['city'],
                    'state' => $data['state'],
                    'description' => 'Unidad '.$data['year'].' '.$brand->name.' '.$model->name.' en excelentes condiciones, con mantenimiento al día y documentos en regla. Financiamiento disponible.',
                    'image' => $gallery[0],
                    'gallery' => $gallery,
                    'transmission' => $data['transmission'],
                    'fuel' => $data['fuel'],
                    'body' => $data['body'],
                    'color' => $data['color'],
                    'featured' => $data['featured'],
                    'accepts_trade' => $index % 2 === 0,
                    'contact_whatsapp' => $phones[$index % count($phones)],
                    'is_published' => true,
                    'published_at' => now()->subDays($index),
                    'seo_title' => null,
                    'seo_description' => null,
                ],
            );
        }

        // Completar hasta 8 autos con cualquier modelo que tenga versiones disponibles.
        $missing = max(0, 8 - Car::query()->where('slug', 'like', 'demo-%')->count());
        $candidates = CarModel::query()->with(['brand', 'versions'])->whereHas('versions')->inRandomOrder()->take(12)->get();

        foreach ($candidates as $candidate) {
            if ($missing <= 0) {
                break;
            }

            if (! $candidate->brand || Car::query()->where('slug', 'like', 'demo-'.$candidate->brand->slug.'-'.$candidate->slug.'-%')->exists()) {
                continue;
            }

            $version = $candidate->versions->first();
            $data = $demo[8 - $missing];
            $gallery = [$images[$missing % count($images)], $images[($missing + 1) % count($images)]];

            Car::query()->create([
                'slug' => 'demo-'.$candidate->brand->slug.'-'.$candidate->slug.'-'.$version->year,
                'owner_id' => $owner->getKey(),
                'brand_id' => $candidate->brand_id,
                'model_id' => $candidate->getKey(),
                'version_id' => $version->getKey(),
                'status_id' => $status->getKey(),
                'year' => (int) $version->year,
                'km' => $data['km'],
                'price' => $data['price'],
                'city' => $data['city'],
                'state' => $data['state'],
                'description' => 'Unidad '.$version->year.' '.$candidate->brand->name.' '.$candidate->name.' en excelentes condiciones, con mantenimiento al día y documentos en regla.',
                'image' => $gallery[0],
                'gallery' => $gallery,
                'transmission' => $data['transmission'],
                'fuel' => $data['fuel'],
                'body' => $data['body'],
                'color' => $data['color'],
                'featured' => $missing % 2 === 0,
                'contact_whatsapp' => $phones[$missing % count($phones)],
                'is_published' => true,
                'published_at' => now()->subDays($missing),
            ]);

            $missing--;
        }

        // Refrescar anuncios externos existentes para que aparezcan como recientes en el catálogo.
        $externals = ExternalListing::query()->get();

        foreach ($externals as $index => $listing) {
            $current = is_array($listing->images) ? array_values($listing->images) : [];
            $extra = $images[$index % count($images)];

            $listing->update([
                'last_seen_at' => now()->subMinutes($index),
                'images' => array_values(array_unique([...$current, $extra])),
            ]);
        }
    }
}
