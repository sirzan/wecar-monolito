<?php

use App\Models\Agency;
use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarReport;
use App\Models\CarStatus;
use App\Models\CreditApplication;
use App\Models\Financiera;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function adminUser(string $role = 'superadmin'): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($role);

    return $user;
}

function adminCar(): Car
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
        'slug' => 'admin-test-car',
        'year' => 2022,
        'km' => 45000,
        'price' => 300000,
        'city' => 'Monterrey, NL',
        'contact_whatsapp' => '8112345678',
        'description' => 'Auto de prueba para admin.',
        'is_published' => true,
        'published_at' => now(),
    ]);
}

it('renders the admin dashboard for superadmin', function () {
    $this->seed();
    $admin = adminUser();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard'));
});

it('blocks regular users from admin', function () {
    $this->seed();
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('allows viewers to read but not modify cars', function () {
    $this->seed();
    $viewer = adminUser('viewer');
    $car = adminCar();

    $this->actingAs($viewer)->get('/admin/autos')->assertOk();

    $this->actingAs($viewer)
        ->patch("/admin/autos/{$car->getKey()}", ['featured' => true])
        ->assertForbidden();
});

it('allows managers to moderate cars', function () {
    $this->seed();
    $manager = adminUser('manager');
    $car = adminCar();

    $this->actingAs($manager)
        ->patch("/admin/autos/{$car->getKey()}", ['featured' => true, 'is_published' => false])
        ->assertRedirect();

    expect($car->fresh()->featured)->toBeTrue();
    expect($car->fresh()->is_published)->toBeFalse();
});

it('allows superadmin to update user roles', function () {
    $this->seed();
    $admin = adminUser();
    $target = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($admin)
        ->patch("/admin/usuarios/{$target->getKey()}", [
            'roles' => ['manager'],
            'is_active' => false,
        ])
        ->assertRedirect();

    expect($target->fresh()->hasRole('manager'))->toBeTrue();
    expect($target->fresh()->is_active)->toBeFalse();
});

it('blocks managers from updating user roles', function () {
    $this->seed();
    $manager = adminUser('manager');
    $target = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($manager)
        ->patch("/admin/usuarios/{$target->getKey()}", [
            'roles' => ['manager'],
            'is_active' => true,
        ])
        ->assertForbidden();
});

it('creates catalog entries from admin', function () {
    $this->seed();
    $admin = adminUser();

    $this->actingAs($admin)
        ->post('/admin/catalogos/brands', ['name' => 'Nueva Marca'])
        ->assertRedirect();

    expect(CarBrand::query()->where('slug', 'nueva-marca')->exists())->toBeTrue();
});

it('creates plans from admin', function () {
    $this->seed();
    $admin = adminUser();

    $this->actingAs($admin)
        ->post('/admin/planes', [
            'key_name' => 'plan_test',
            'name' => 'Plan Test',
            'price' => 100,
            'duration' => '30 días',
            'duration_weeks' => 4,
            'max_cars' => 2,
            'highlight' => false,
            'features' => ['Feature 1'],
            'sort_order' => 10,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect(Plan::query()->where('key_name', 'plan_test')->exists())->toBeTrue();
});

it('updates payment toggles from admin settings', function () {
    $this->seed();
    $admin = adminUser();

    config()->set('services.mercadopago.public_key', 'APP_USR-public');
    config()->set('services.mercadopago.access_token', 'APP_USR-token');
    config()->set('services.stripe.secret', null);

    $this->actingAs($admin)
        ->patch('/admin/configuracion', [
            'key' => 'payments',
            'value' => [
                'mercadopago_enabled' => true,
                'stripe_enabled' => true,
                'paypal_enabled' => false,
                'spei_enabled' => true,
                'tokens_enabled' => false,
                'membership_enabled' => false,
            ],
        ])
        ->assertRedirect();

    $payments = SiteSetting::query()->where('key', 'payments')->value('value');

    expect($payments['mercadopago_enabled'])->toBeTrue();
    expect($payments['stripe_enabled'])->toBeTrue();
    expect($payments['spei_enabled'])->toBeTrue();

    $this->actingAs($admin)
        ->get('/admin/configuracion')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('paymentStatus.mercadopago.configured', true)
            ->where('paymentStatus.mercadopago.active', true)
            ->where('paymentStatus.stripe.configured', false)
            ->where('paymentStatus.stripe.active', false));
});

it('lists mercadopago in admin payments providers filter', function () {
    $this->seed();
    $admin = adminUser();

    $this->actingAs($admin)
        ->get('/admin/pagos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers', ['mercadopago', 'stripe', 'paypal', 'spei']));
});

it('updates car reports from admin', function () {
    $this->seed();
    $admin = adminUser();
    $car = adminCar();

    $report = CarReport::query()->create([
        'car_id' => $car->getKey(),
        'reason' => 'Información falsa',
        'status' => 'open',
    ]);

    $this->actingAs($admin)
        ->patch("/admin/reportes/{$report->getKey()}", ['status' => 'resolved'])
        ->assertRedirect();

    expect($report->fresh()->status)->toBe('resolved');
    expect($report->fresh()->resolved_at)->not->toBeNull();
});

it('supports full crud for financieras by uuid including politicas_url validation and sync', function () {
    $this->seed();
    $admin = adminUser();

    // Crear nueva financiera con URL de políticas
    $this->actingAs($admin)
        ->post('/admin/financieras', [
            'nombre' => 'Financiera Prueba MX',
            'slug' => '',
            'tipo' => 'fintech',
            'vehicle_condition' => 'any',
            'brand_scope' => 'toyota, honda',
            'max_vehicle_age' => 10,
            'requires_membership' => false,
            'tasa_min' => 13.5,
            'tasa_max' => 19.5,
            'cat_min' => 16.0,
            'cat_max' => 24.0,
            'enganche_pct' => 15,
            'plazo_max' => 60,
            'score_min' => 580,
            'destacado' => true,
            'politicas_url' => 'https://financieraprueba.mx/politicas-credito-auto',
            'orden' => 5,
            'activo' => true,
        ])
        ->assertRedirect();

    $financiera = Financiera::query()->where('slug', 'financiera-prueba-mx')->first();

    expect($financiera)->not->toBeNull()
        ->and($financiera->politicas_url)->toBe('https://financieraprueba.mx/politicas-credito-auto')
        ->and($financiera->brand_scope)->toBe(['toyota', 'honda']);

    // Rechaza URL privada (SSRF) y slug duplicado con error de validación (no 500 ni 404)
    $this->actingAs($admin)
        ->post('/admin/financieras', [
            'nombre' => 'Financiera Prueba MX',
            'tipo' => 'fintech',
            'vehicle_condition' => 'any',
            'politicas_url' => 'http://127.0.0.1/internal',
        ])
        ->assertSessionHasErrors(['slug', 'politicas_url']);

    // Actualizar por UUID (antes daba 404 por getRouteKeyName = slug)
    $this->actingAs($admin)
        ->patch('/admin/financieras/'.$financiera->getKey(), [
            'nombre' => 'Financiera Prueba MX Editada',
            'slug' => $financiera->slug,
            'tipo' => 'banco',
            'vehicle_condition' => 'used',
            'politicas_url' => '',
            'orden' => 2,
            'activo' => true,
        ])
        ->assertRedirect();

    expect($financiera->fresh()->nombre)->toBe('Financiera Prueba MX Editada')
        ->and($financiera->fresh()->politicas_url)->toBeNull();

    // Sincronizar políticas SIN URL: busca automáticamente con Firecrawl y guarda URL descubierta + resumen
    config()->set('services.firecrawl.key', 'test-firecrawl');
    config()->set('services.openai.key', null);

    Http::fake([
        'api.firecrawl.dev/*' => Http::response([
            'data' => [
                'web' => [[
                    'url' => 'https://financieraprueba.mx/requisitos-auto',
                    'markdown' => 'Requisitos: INE vigente, comprobante de ingresos de 3 meses, autos hasta 10 años de antigüedad y enganche mínimo del 15%.',
                ]],
            ],
        ]),
    ]);

    $this->actingAs($admin)
        ->post('/admin/financieras/'.$financiera->getKey().'/sync-politicas')
        ->assertRedirect()
        ->assertSessionHas('success');

    $fresh = $financiera->fresh();
    expect($fresh->politicas_url)->toBe('https://financieraprueba.mx/requisitos-auto')
        ->and($fresh->politicas_resumen)->toContain('INE vigente')
        ->and($fresh->politicas_synced_at)->not->toBeNull();

    // Eliminar por UUID (antes daba 404)
    $this->actingAs($admin)
        ->delete('/admin/financieras/'.$financiera->getKey())
        ->assertRedirect();

    expect(Financiera::query()->whereKey($financiera->getKey())->exists())->toBeFalse();
});

it('validates and stores financiera website url and enforces role permissions on financieras', function () {
    $this->seed();
    $superadmin = adminUser('superadmin');
    $manager = adminUser('manager');
    $viewer = adminUser('viewer');

    // Viewer no puede crear financieras
    $this->actingAs($viewer)
        ->post('/admin/financieras', [
            'nombre' => 'No Permitido',
            'tipo' => 'banco',
            'vehicle_condition' => 'any',
        ])
        ->assertForbidden();

    // Manager puede crear financiera con URL pública válida
    $this->actingAs($manager)
        ->post('/admin/financieras', [
            'nombre' => 'Banco Seguro MX',
            'tipo' => 'banco',
            'vehicle_condition' => 'any',
            'url' => '  https://www.bancoseguro.mx/auto  ',
            'activo' => true,
        ])
        ->assertRedirect();

    $financiera = Financiera::query()->where('slug', 'banco-seguro-mx')->firstOrFail();
    expect($financiera->url)->toBe('https://www.bancoseguro.mx/auto');

    // Rechaza URL privada (SSRF) e inválida
    $this->actingAs($manager)
        ->patch('/admin/financieras/'.$financiera->getKey(), [
            'nombre' => 'Banco Seguro MX',
            'slug' => $financiera->slug,
            'tipo' => 'banco',
            'vehicle_condition' => 'any',
            'url' => 'http://127.0.0.1/admin',
            'activo' => true,
        ])
        ->assertSessionHasErrors(['url']);

    // Limpia URL a null si llega vacía
    $this->actingAs($manager)
        ->patch('/admin/financieras/'.$financiera->getKey(), [
            'nombre' => 'Banco Seguro MX',
            'slug' => $financiera->slug,
            'tipo' => 'banco',
            'vehicle_condition' => 'any',
            'url' => '   ',
            'activo' => true,
        ])
        ->assertRedirect();

    expect($financiera->fresh()->url)->toBeNull();

    // Manager NO puede eliminar financieras
    $this->actingAs($manager)
        ->delete('/admin/financieras/'.$financiera->getKey())
        ->assertForbidden();

    // Superadmin no puede eliminar si existen solicitudes asociadas
    CreditApplication::query()->create([
        'folio' => 'WC-ADMIN-TEST-01',
        'financiera_id' => $financiera->getKey(),
        'financiera_name' => $financiera->nombre,
        'full_name' => 'Cliente Prueba',
        'email' => 'cliente@example.com',
        'phone' => '8112345678',
        'car_brand' => 'Toyota',
        'car_model' => 'Corolla',
        'car_year' => 2022,
        'car_price' => 300000,
        'down_payment' => 60000,
        'term_months' => 48,
        'status' => 'nueva',
    ]);

    $this->actingAs($superadmin)
        ->delete('/admin/financieras/'.$financiera->getKey())
        ->assertSessionHasErrors(['financiera']);

    expect(Financiera::query()->whereKey($financiera->getKey())->exists())->toBeTrue();
});

it('protects the last active superadmin and requires confirmation when deleting an agency owner', function () {
    $this->seed();
    $superadmin = adminUser('superadmin');
    $inactiveSuperadmin = User::factory()->create(['email_verified_at' => now(), 'is_active' => false]);
    $inactiveSuperadmin->assignRole('superadmin');

    // No puede auto-eliminarse ni auto-editarse
    $this->actingAs($superadmin)
        ->delete('/admin/usuarios/'.$superadmin->getKey())
        ->assertForbidden();

    // Un segundo superadmin activo puede crearse; pero si queda solo un activo, no se puede desactivar
    $secondActive = adminUser('superadmin');
    $this->actingAs($secondActive)
        ->patch('/admin/usuarios/'.$superadmin->getKey(), [
            'roles' => ['superadmin'],
            'is_active' => false,
        ])
        ->assertRedirect();

    expect($superadmin->fresh()->is_active)->toBeFalse();

    // Ahora dejamos solo a $superadmin como único superadmin activo (incluyendo cualquier superadmin del seeder)
    $superadmin->update(['is_active' => true]);
    User::query()->role('superadmin')->whereKeyNot($superadmin->getKey())->update(['is_active' => false]);

    $this->actingAs($secondActive)
        ->patch('/admin/usuarios/'.$superadmin->getKey(), [
            'roles' => ['superadmin'],
            'is_active' => false,
        ])
        ->assertSessionHasErrors(['roles']);

    // Eliminar propietario de agencia exige confirm_agency
    $agencyOwner = User::factory()->create(['email_verified_at' => now()]);
    Agency::query()->create([
        'owner_id' => $agencyOwner->getKey(),
        'slug' => 'agencia-protegida',
        'name' => 'Agencia Protegida',
        'phone' => '8112345678',
        'plan' => 'agencia',
        'max_cars' => 10,
        'is_active' => true,
    ]);

    $this->actingAs($superadmin)
        ->delete('/admin/usuarios/'.$agencyOwner->getKey())
        ->assertSessionHasErrors(['agency']);

    $this->actingAs($superadmin)
        ->delete('/admin/usuarios/'.$agencyOwner->getKey(), ['confirm_agency' => true])
        ->assertRedirect();

    expect(User::query()->whereKey($agencyOwner->getKey())->exists())->toBeFalse();
});
