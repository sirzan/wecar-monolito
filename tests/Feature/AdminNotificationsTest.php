<?php

use App\Mail\AdminNewCarCreated;
use App\Mail\AdminNewUserRegistered;
use App\Mail\AdminNotificationTest;
use App\Mail\AdminPlanPurchased;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarVersion;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

function superAdmin(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('superadmin');

    return $user;
}

it('saves and validates admin notification email settings', function () {
    $this->seed();
    $admin = superAdmin();

    $this->actingAs($admin)
        ->patch('/admin/configuracion', [
            'key' => 'notifications',
            'value' => [
                'recipients' => ['Admin@WeCar.mx', 'ventas@wecar.mx', 'admin@wecar.mx'],
                'notify_user_registered' => true,
                'user_registered_emails' => ['altas@wecar.mx'],
                'notify_car_created' => true,
                'car_created_emails' => [],
                'notify_plan_purchased' => true,
                'plan_purchased_emails' => ['pagos@wecar.mx'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $stored = SiteSetting::get('notifications');

    expect($stored['recipients'])->toBe(['admin@wecar.mx', 'ventas@wecar.mx'])
        ->and($stored['notify_user_registered'])->toBeTrue()
        ->and($stored['user_registered_emails'])->toBe(['altas@wecar.mx'])
        ->and($stored['notify_car_created'])->toBeTrue()
        ->and($stored['car_created_emails'])->toBe([])
        ->and($stored['notify_plan_purchased'])->toBeTrue()
        ->and($stored['plan_purchased_emails'])->toBe(['pagos@wecar.mx']);

    $this->actingAs($admin)
        ->get('/admin/configuracion')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings')
            ->where('settings.notifications.recipients', ['admin@wecar.mx', 'ventas@wecar.mx'])
            ->where('settings.notifications.notify_user_registered', true)
            ->has('mailStatus.mailer')
        );

    $this->actingAs($admin)
        ->patch('/admin/configuracion', [
            'key' => 'notifications',
            'value' => [
                'recipients' => ['correo-invalido'],
                'notify_user_registered' => true,
                'user_registered_emails' => [],
                'notify_car_created' => false,
                'car_created_emails' => [],
                'notify_plan_purchased' => false,
                'plan_purchased_emails' => [],
            ],
        ])
        ->assertSessionHasErrors('value.recipients');
});

it('queues admin email when a new user registers via form or Google and skips existing Google users', function () {
    $this->seed();
    Mail::fake();

    SiteSetting::put('notifications', [
        'recipients' => ['admin@wecar.mx'],
        'notify_user_registered' => true,
        'user_registered_emails' => ['altas@wecar.mx'],
        'notify_car_created' => false,
        'car_created_emails' => [],
        'notify_plan_purchased' => false,
        'plan_purchased_emails' => [],
    ]);

    $this->post('/register', [
        'name' => 'Carlos Pérez',
        'email' => 'carlos@example.com',
        'phone' => '8112345678',
        'account_type' => 'agency',
        'agency_name' => 'Seminuevos Norte',
        'agency_phone' => '8187654321',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'terms' => true,
    ])->assertRedirect();

    Mail::assertQueued(AdminNewUserRegistered::class, function (AdminNewUserRegistered $mail) {
        return $mail->hasTo('altas@wecar.mx')
            && $mail->user->email === 'carlos@example.com'
            && $mail->source === 'register'
            && $mail->agency?->name === 'Seminuevos Norte';
    });

    config()->set('services.google.client_id', 'google-client-id');
    config()->set('services.google.client_secret', 'google-client-secret');
    config()->set('services.google.redirect', 'http://localhost/auth/google/callback');

    Socialite::fake('google', SocialiteUser::fake([
        'id' => 'google-999',
        'name' => 'Ana Google',
        'email' => 'ana.google@example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/panel');

    Mail::assertQueued(AdminNewUserRegistered::class, function (AdminNewUserRegistered $mail) {
        return $mail->hasTo('altas@wecar.mx')
            && $mail->user->email === 'ana.google@example.com'
            && $mail->source === 'google';
    });

    // Segundo login del mismo usuario con Google no debe disparar otro correo de registro.
    Socialite::fake('google', SocialiteUser::fake([
        'id' => 'google-999',
        'name' => 'Ana Google',
        'email' => 'ana.google@example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/panel');

    Mail::assertQueued(AdminNewUserRegistered::class, 2);
});

it('queues admin emails when a new car is created and when a free or paid plan is acquired', function () {
    $this->seed();
    Storage::fake('public');
    Mail::fake();

    SiteSetting::put('notifications', [
        'recipients' => ['admin@wecar.mx', 'ops@wecar.mx'],
        'notify_user_registered' => false,
        'user_registered_emails' => [],
        'notify_car_created' => true,
        'car_created_emails' => [],
        'notify_plan_purchased' => true,
        'plan_purchased_emails' => ['pagos@wecar.mx'],
    ]);

    $brand = CarBrand::query()->firstOrCreate(['slug' => 'toyota'], ['name' => 'Toyota']);
    $model = CarModel::query()->firstOrCreate(['brand_id' => $brand->getKey(), 'slug' => 'corolla'], ['name' => 'Corolla']);
    $version = CarVersion::query()->create([
        'model_id' => $model->getKey(),
        'slug' => 'se-2023',
        'name' => 'SE',
        'year' => 2023,
    ]);

    $sellerFree = User::factory()->create(['email_verified_at' => now()]);
    $sellerFree->assignRole('seller');

    $this->actingAs($sellerFree)
        ->post('/vende', [
            'brand_id' => $brand->getKey(),
            'model_id' => $model->getKey(),
            'version_id' => $version->getKey(),
            'year' => 2023,
            'km' => 25000,
            'price' => 360000,
            'description' => 'Toyota Corolla SE 2023 en excelentes condiciones, único dueño.',
            'city' => 'Monterrey',
            'contact_whatsapp' => '8112345678',
            'plan_key' => 'basico',
            'images' => [UploadedFile::fake()->image('front.jpg')],
        ])
        ->assertRedirect();

    Mail::assertQueued(AdminNewCarCreated::class, function (AdminNewCarCreated $mail) use ($sellerFree) {
        return $mail->hasTo('admin@wecar.mx')
            && $mail->hasTo('ops@wecar.mx')
            && $mail->car->owner_id === $sellerFree->getKey();
    });

    Mail::assertQueued(AdminPlanPurchased::class, function (AdminPlanPurchased $mail) use ($sellerFree) {
        return $mail->hasTo('pagos@wecar.mx')
            && $mail->subscription->user_id === $sellerFree->getKey()
            && $mail->payment === null;
    });

    // Ahora un plan de pago: crear el auto no dispara AdminPlanPurchased hasta que se confirme el pago.
    Mail::fake();
    $sellerPaid = User::factory()->create(['email_verified_at' => now()]);
    $sellerPaid->assignRole('seller');

    $this->actingAs($sellerPaid)
        ->post('/vende', [
            'brand_id' => $brand->getKey(),
            'model_id' => $model->getKey(),
            'version_id' => $version->getKey(),
            'year' => 2023,
            'km' => 18000,
            'price' => 390000,
            'description' => 'Toyota Corolla SE 2023 con servicios de agencia al día.',
            'city' => 'Guadalajara',
            'contact_whatsapp' => '3312345678',
            'plan_key' => 'destacado',
            'images' => [UploadedFile::fake()->image('front2.jpg')],
        ])
        ->assertRedirect();

    Mail::assertQueued(AdminNewCarCreated::class, 1);
    Mail::assertNotQueued(AdminPlanPurchased::class);

    $subscription = Subscription::query()
        ->where('user_id', $sellerPaid->getKey())
        ->latest()
        ->firstOrFail();

    $paymentService = app(PaymentService::class);
    $payment = $paymentService->createPayment($subscription, 'mercadopago', 499.0, 'mp-ref-123');
    $paymentService->markPaid($payment);

    Mail::assertQueued(AdminPlanPurchased::class, function (AdminPlanPurchased $mail) use ($sellerPaid) {
        return $mail->hasTo('pagos@wecar.mx')
            && $mail->subscription->user_id === $sellerPaid->getKey()
            && $mail->payment?->provider === 'mercadopago'
            && (float) $mail->payment?->amount === 499.0;
    });
});

it('sends a test notification email from admin settings', function () {
    $this->seed();
    Mail::fake();

    $admin = superAdmin();

    // Sin destinatarios configurados ni email explícito devuelve error amigable.
    $this->actingAs($admin)
        ->post('/admin/configuracion/notificaciones/prueba')
        ->assertRedirect()
        ->assertSessionHas('error');

    Mail::assertNothingSent();

    SiteSetting::put('notifications', [
        'recipients' => ['equipo@wecar.mx'],
        'notify_user_registered' => true,
        'user_registered_emails' => [],
        'notify_car_created' => false,
        'car_created_emails' => [],
        'notify_plan_purchased' => false,
        'plan_purchased_emails' => [],
    ]);

    $this->actingAs($admin)
        ->post('/admin/configuracion/notificaciones/prueba')
        ->assertRedirect()
        ->assertSessionHas('success');

    Mail::assertSent(AdminNotificationTest::class, function (AdminNotificationTest $mail) {
        return $mail->hasTo('equipo@wecar.mx');
    });

    // Con correo explícito envía solo al correo indicado.
    Mail::fake();
    $this->actingAs($admin)
        ->post('/admin/configuracion/notificaciones/prueba', [
            'email' => 'prueba-unica@wecar.mx',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    Mail::assertSent(AdminNotificationTest::class, function (AdminNotificationTest $mail) {
        return $mail->hasTo('prueba-unica@wecar.mx') && ! $mail->hasTo('equipo@wecar.mx');
    });
});

it('sends no admin emails when notification toggles are disabled', function () {
    $this->seed();
    Mail::fake();

    $plan = Plan::query()->where('key_name', 'membresia_ext_499')->firstOrFail();
    $user = User::factory()->create(['email_verified_at' => now()]);

    $subscription = Subscription::query()->create([
        'user_id' => $user->getKey(),
        'kind' => 'membership',
        'plan_id' => $plan->getKey(),
        'status' => 'pending',
        'billing_cycle' => 'monthly',
        'amount' => 499,
    ]);

    $paymentService = app(PaymentService::class);
    $payment = $paymentService->createPayment($subscription, 'stripe', 499.0, 'cs_test_disabled');
    $paymentService->markPaid($payment);

    Mail::assertNotQueued(AdminPlanPurchased::class);
});
