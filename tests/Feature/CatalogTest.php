<?php

use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarStatus;
use App\Models\CarVersion;
use App\Models\ExternalListing;
use App\Models\Financiera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function makeCar(): Car
{
    $brand = CarBrand::query()->firstOrCreate(['slug' => 'toyota'], ['name' => 'Toyota']);
    $model = CarModel::query()->firstOrCreate(
        ['brand_id' => $brand->getKey(), 'slug' => 'corolla'],
        ['name' => 'Corolla'],
    );
    $status = CarStatus::query()->firstOrCreate(['name' => 'en_venta'], ['label' => 'En Venta']);

    return Car::query()->create([
        'owner_id' => null,
        'brand_id' => $brand->getKey(),
        'model_id' => $model->getKey(),
        'status_id' => $status->getKey(),
        'slug' => 'toyota-corolla-2022-abc123',
        'year' => 2022,
        'km' => 45000,
        'price' => 320000,
        'city' => 'Monterrey, NL',
        'contact_whatsapp' => '8112345678',
        'description' => 'Toyota Corolla 2022 en excelente estado.',
        'is_published' => true,
        'published_at' => now(),
    ]);
}

it('renders the catalog with paginated options', function () {
    $this->seed();
    makeCar();

    $this->get('/comprar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comprar')
            ->has('cars.data', 1)
            ->has('options.brands')
        );
});

it('filters the catalog by brand', function () {
    $this->seed();
    makeCar();

    $this->get('/comprar?brand=toyota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comprar')
            ->has('cars.data', 1)
            ->where('filters.brand', 'toyota')
        );
});

it('exposes catalog brands models and versions without published cars for external search filters', function () {
    $brand = CarBrand::query()->create(['slug' => 'mazda-prueba', 'name' => 'Mazda Prueba']);
    $model = CarModel::query()->create([
        'brand_id' => $brand->getKey(),
        'slug' => 'cx-5-prueba',
        'name' => 'CX-5 Prueba',
    ]);
    $modelWithoutVersions = CarModel::query()->create([
        'brand_id' => $brand->getKey(),
        'slug' => 'mazda-2-prueba',
        'name' => 'Mazda 2 Prueba',
    ]);
    CarVersion::query()->create([
        'model_id' => $model->getKey(),
        'name' => 'Signature Prueba',
        'year' => '2024',
    ]);

    $this->get('/comprar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comprar')
            ->where('cars.meta.total', 0)
            ->where('options.brands', fn ($brands) => collect($brands)->contains(
                fn ($item) => $item['slug'] === 'mazda-prueba' && (int) $item['count'] === 0,
            ))
            ->where('options.models', fn ($models) => collect($models)->contains(
                fn ($item) => $item['id'] === $model->getKey(),
            ) && collect($models)->contains(
                fn ($item) => $item['id'] === $modelWithoutVersions->getKey(),
            ))
            ->where('options.versions', fn ($versions) => collect($versions)->contains(
                fn ($item) => $item['name'] === 'Signature Prueba',
            ))
        );
});

it('renders a car detail page with slug and seo', function () {
    $this->seed();
    $car = makeCar();

    $this->get('/auto/'.$car->slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/AutoDetalle')
            ->where('car.slug', $car->slug)
            ->has('seo.title')
            ->where('financing.min_rate', fn ($rate) => (float) $rate > 0)
            ->where('financing.max_term', fn ($term) => (int) $term >= 12)
        );
});

it('redirects an old uuid car url to the slug url', function () {
    $this->seed();
    $car = makeCar();

    $this->get('/auto/'.$car->getKey())
        ->assertRedirect('/auto/'.$car->slug);
});

it('requires authentication to publish a car', function () {
    $this->seed();

    $this->post('/vende', [])->assertRedirect('/login');
});

it('publishes a car with images for a verified user', function () {
    $this->seed();
    Storage::fake('public');

    $user = User::factory()->create(['email_verified_at' => now()]);
    $brand = CarBrand::query()->firstOrCreate(['slug' => 'toyota'], ['name' => 'Toyota']);
    $model = CarModel::query()->firstOrCreate(
        ['brand_id' => $brand->getKey(), 'slug' => 'corolla'],
        ['name' => 'Corolla'],
    );

    $version = CarVersion::query()->create([
        'model_id' => $model->getKey(),
        'name' => 'LE',
        'year' => '2023',
    ]);

    $response = $this->actingAs($user)->post('/vende', [
        'brand_id' => $brand->getKey(),
        'model_id' => $model->getKey(),
        'version_id' => $version->getKey(),
        'year' => 2023,
        'km' => 12000,
        'price' => 350000,
        'description' => 'Auto en perfectas condiciones con servicio al día.',
        'transmission' => 'Automática',
        'fuel' => 'Gasolina',
        'body' => 'Sedán',
        'color' => 'Blanco',
        'city' => 'Monterrey, NL',
        'contact_whatsapp' => '8112345678',
        'plan_key' => 'basico',
        'images' => [UploadedFile::fake()->image('carro.jpg')],
    ]);

    $car = Car::query()->where('owner_id', $user->getKey())->first();

    expect($car)->not->toBeNull();
    expect($car->gallery)->toHaveCount(1);
    expect($car->version_id)->toBe($version->getKey());

    $response->assertRedirect('/auto/'.$car->slug);
});

it('filters the catalog by model, version and color', function () {
    $this->seed();

    $status = CarStatus::query()->firstOrCreate(['name' => 'en_venta'], ['label' => 'En Venta']);

    $toyota = CarBrand::query()->firstOrCreate(['slug' => 'toyota'], ['name' => 'Toyota']);
    $corolla = CarModel::query()->firstOrCreate(['brand_id' => $toyota->getKey(), 'slug' => 'corolla'], ['name' => 'Corolla']);
    $le = CarVersion::query()->create(['model_id' => $corolla->getKey(), 'name' => 'LE', 'year' => '2022']);

    $honda = CarBrand::query()->firstOrCreate(['slug' => 'honda'], ['name' => 'Honda']);
    $civic = CarModel::query()->firstOrCreate(['brand_id' => $honda->getKey(), 'slug' => 'civic'], ['name' => 'Civic']);
    $ex = CarVersion::query()->create(['model_id' => $civic->getKey(), 'name' => 'EX', 'year' => '2022']);

    foreach ([
        [$toyota, $corolla, $le, 'Blanco', 'toyota-corolla-2022'],
        [$honda, $civic, $ex, 'Negro', 'honda-civic-2022'],
    ] as [$brand, $model, $version, $color, $slug]) {
        Car::query()->create([
            'brand_id' => $brand->getKey(),
            'model_id' => $model->getKey(),
            'version_id' => $version->getKey(),
            'status_id' => $status->getKey(),
            'slug' => $slug,
            'year' => 2022,
            'km' => 40000,
            'price' => 300000,
            'city' => 'Monterrey, NL',
            'contact_whatsapp' => '8112345678',
            'description' => 'Auto de prueba en excelente estado.',
            'body' => 'Sedán',
            'color' => $color,
            'is_published' => true,
            'published_at' => now(),
        ]);
    }

    $this->get('/comprar?model='.$corolla->getKey())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cars.data', 1)
            ->where('cars.data.0.slug', 'toyota-corolla-2022')
            ->has('options.models')
            ->has('options.versions')
            ->has('options.colors')
        );

    $this->get('/comprar?version='.$ex->getKey())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cars.data', 1)
            ->where('cars.data.0.slug', 'honda-civic-2022')
        );

    $this->get('/comprar?color=Negro')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cars.data', 1)
            ->where('cars.data.0.slug', 'honda-civic-2022')
        );
});

it('seeds all 39 financieras correctly from FinancieraSeeder', function () {
    $this->seed();

    expect(Financiera::count())->toBe(39);

    $bbva = Financiera::where('slug', 'bbva')->first();
    expect($bbva)->not->toBeNull()
        ->and($bbva->nombre)->toBe('BBVA Auto')
        ->and($bbva->tipo)->toBe('banco')
        ->and($bbva->destacado)->toBeTrue();

    $kavak = Financiera::where('slug', 'kavak')->first();
    expect($kavak)->not->toBeNull()
        ->and($kavak->tipo)->toBe('fintech')
        ->and((int) $kavak->score_min)->toBe(540);
});

it('applies filters, search and sorting to both local cars and stored external listings on comprar', function () {
    $this->seed();
    $localCar = makeCar();

    $toyota = CarBrand::query()->where('slug', 'toyota')->firstOrFail();
    $corolla = CarModel::query()->where('brand_id', $toyota->getKey())->where('slug', 'corolla')->firstOrFail();

    ExternalListing::query()->create([
        'external_id' => 'ext-corolla-mty-2022',
        'source' => 'kavak',
        'source_url' => 'https://www.kavak.com/mx/usado/toyota-corolla-18_le_cvt-sedan-2022',
        'slug' => '2022-toyota-corolla-le-ext-corolla-mty-2022',
        'title' => 'Toyota Corolla LE 2022 CVT',
        'make' => 'toyota',
        'model' => 'corolla-le-cvt',
        'year' => 2022,
        'price' => 310000,
        'mileage' => 38000,
        'location' => 'Monterrey, Nuevo León',
        'images' => ['https://cdn.kavak.services/corolla-mty.jpg'],
        'last_seen_at' => now(),
    ]);

    ExternalListing::query()->create([
        'external_id' => 'ext-civic-cdmx-2023',
        'source' => 'seminuevos',
        'source_url' => 'https://www.seminuevos.com/vehicle/autos-honda-civic-cdmx-2023/4899999',
        'slug' => '2023-honda-civic-ext-civic-cdmx-2023',
        'title' => 'Honda Civic Touring 2023',
        'make' => 'honda',
        'model' => 'civic-touring',
        'year' => 2023,
        'price' => 480000,
        'mileage' => 15000,
        'location' => 'Ciudad de México',
        'images' => ['https://images.latamautos.com/thumbs/civic-cdmx.jpg'],
        'last_seen_at' => now(),
    ]);

    // Filtro combinado (marca + modelo + ciudad + precio + año) aplica a ambos (local y externo)
    $this->get('/comprar?brand=toyota&model='.$corolla->getKey().'&city=Monterrey&max_price=350000&min_year=2022&max_year=2022')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comprar')
            ->has('cars.data', 1)
            ->where('cars.data.0.slug', $localCar->slug)
            ->has('externalCars', 1)
            ->where('externalTotal', 1)
            ->where('externalCars.0.id', 'ext-corolla-mty-2022')
        );

    // Búsqueda por texto libre "Honda Civic 2023" encuentra el auto externo guardado aunque no haya local
    $this->get('/comprar?q=Honda+Civic+2023')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cars.data', 0)
            ->has('externalCars', 1)
            ->where('externalTotal', 1)
            ->where('externalCars.0.id', 'ext-civic-cdmx-2023')
        );

    // Ordenamiento por precio ascendente sobre externos
    $this->get('/comprar?sort=price-asc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('externalCars', 2)
            ->where('externalCars.0.id', 'ext-corolla-mty-2022')
            ->where('externalCars.1.id', 'ext-civic-cdmx-2023')
        );
});

it('parses natural language smart search into filters that work on both local and external listings without openai', function () {
    $this->seed();
    config()->set('services.openai.key', null);

    $toyota = CarBrand::query()->firstOrCreate(['slug' => 'toyota'], ['name' => 'Toyota']);
    $corolla = CarModel::query()->firstOrCreate(
        ['brand_id' => $toyota->getKey(), 'slug' => 'corolla'],
        ['name' => 'Corolla'],
    );

    $response = $this->postJson('/api/ai-search', [
        'q' => 'Toyota Corolla 2022, hasta $350,000, en Monterrey',
    ])->assertOk();

    $response->assertJsonPath('filters.brand', 'toyota')
        ->assertJsonPath('filters.model', $corolla->getKey())
        ->assertJsonPath('filters.min_year', '2022')
        ->assertJsonPath('filters.max_year', '2022')
        ->assertJsonPath('filters.max_price', '350000')
        ->assertJsonPath('filters.city', 'Monterrey');
});

it('paginates unified internal and stored external cars across pages on comprar', function () {
    $this->seed();
    makeCar();

    for ($i = 1; $i <= 30; $i++) {
        ExternalListing::query()->create([
            'external_id' => sprintf('ext-paginated-%02d', $i),
            'source' => 'kavak',
            'source_url' => 'https://www.kavak.com/mx/usado/toyota-corolla-paginado-'.$i,
            'slug' => '2022-toyota-corolla-paginado-'.$i,
            'title' => 'Toyota Corolla Paginado '.$i,
            'make' => 'toyota',
            'model' => 'corolla',
            'year' => 2022,
            'price' => 250000 + ($i * 1000),
            'mileage' => 20000 + ($i * 500),
            'location' => 'Monterrey',
            'images' => ['https://cdn.kavak.services/corolla-'.$i.'.jpg'],
            'last_seen_at' => now()->subMinutes(40 - $i),
        ]);
    }

    // Página 1: 1 auto local + 23 externos = 24 por página, 31 totales => 2 páginas
    $this->get('/comprar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comprar')
            ->has('cars.data', 1)
            ->has('externalCars', 23)
            ->where('externalTotal', 30)
            ->where('cars.meta.total', 1)
            ->where('cars.meta.current_page', 1)
            ->where('cars.meta.last_page', 2)
            ->where('pagination.current_page', 1)
            ->where('pagination.last_page', 2)
            ->where('pagination.total', 31)
            ->where('externalCars.0.id', 'ext-paginated-30')
        );

    // Página 2: 0 locales + los 7 externos restantes (offset 23)
    $this->get('/comprar?page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comprar')
            ->has('cars.data', 0)
            ->has('externalCars', 7)
            ->where('externalTotal', 30)
            ->where('pagination.current_page', 2)
            ->where('pagination.last_page', 2)
            ->where('pagination.total', 31)
            ->where('externalCars.0.id', 'ext-paginated-07')
        );
});
