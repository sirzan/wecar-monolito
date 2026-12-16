<?php

use App\Mail\ContactMessage;
use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarStatus;
use App\Models\ExternalListing;
use App\Services\ExternalSearch\ExternalCarNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createCarForComparison(string $slug, int $price): Car
{
    $brand = CarBrand::query()->firstOrCreate(['slug' => 'toyota'], ['name' => 'Toyota']);
    $model = CarModel::query()->firstOrCreate(
        ['brand_id' => $brand->getKey(), 'slug' => 'corolla'],
        ['name' => 'Corolla'],
    );
    $status = CarStatus::query()->firstOrCreate(['name' => 'en_venta'], ['label' => 'En Venta']);

    return Car::query()->create([
        'brand_id' => $brand->getKey(),
        'model_id' => $model->getKey(),
        'status_id' => $status->getKey(),
        'slug' => $slug,
        'year' => 2022,
        'km' => 45000,
        'price' => $price,
        'city' => 'Monterrey, NL',
        'contact_whatsapp' => '8112345678',
        'description' => 'Auto de prueba en excelente estado.',
        'is_published' => true,
        'published_at' => now(),
    ]);
}

it('shows the selected cars on the compare page', function () {
    $this->seed();
    $first = createCarForComparison('toyota-corolla-2022-one', 300000);
    $second = createCarForComparison('toyota-corolla-2023-two', 350000);

    $this->get('/comparar?ids='.$first->getKey().','.$second->getKey())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comparar')
            ->has('cars', 2)
            ->where('cars.0.id', $first->getKey())
            ->where('cars.1.id', $second->getKey())
        );
});

it('shows selected external cars on the compare page even when they are not in recent search cache', function () {
    $this->seed();
    $listing = ExternalListing::query()->create([
        'external_id' => app(ExternalCarNormalizer::class)->externalId('https://www.seminuevos.com/vehicle/autos-toyota-corolla-2022/4850785'),
        'source' => 'seminuevos',
        'source_url' => 'https://www.seminuevos.com/vehicle/autos-toyota-corolla-2022/4850785',
        'slug' => '2022-toyota-corolla-4850785',
        'title' => 'Toyota Corolla 2022',
        'make' => 'toyota',
        'model' => 'corolla',
        'year' => 2022,
        'price' => 300000,
        'mileage' => 45000,
        'location' => 'Monterrey',
        'images' => [
            'https://images.latamautos.com/thumbs/corolla-main.jpg',
            'https://images.latamautos.com/thumbs/corolla-side.jpg',
        ],
        'last_seen_at' => now(),
    ]);

    $this->get('/comparar?ids='.$listing->external_id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Comparar')
            ->has('cars', 1)
            ->where('cars.0.id', $listing->external_id)
            ->where('cars.0.image', 'https://images.latamautos.com/thumbs/corolla-main.jpg')
        );
});

it('sends the contact form email', function () {
    $this->seed();
    Mail::fake();

    $this->post('/contacto', [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'phone' => '8112345678',
        'message' => 'Quiero información sobre un auto.',
    ])->assertRedirect();

    Mail::assertQueued(ContactMessage::class, function (ContactMessage $mail) {
        return $mail->data['email'] === 'ana@example.com';
    });
});

it('validates the contact form', function () {
    $this->post('/contacto', [])->assertSessionHasErrors(['name', 'email', 'message']);
});
