<?php

use App\Http\Resources\CarResource;
use App\Models\Car;
use App\Models\Profile;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function feedbackCar(User $owner): Car
{
    return Car::create([
        'owner_id' => $owner->getKey(),
        'year' => 2022,
        'km' => 30000,
        'price' => 320000,
        'city' => 'Monterrey, NL',
        'state' => 'Nuevo León',
        'description' => 'Auto de prueba en excelentes condiciones.',
        'slug' => 'auto-'.Str::random(8),
        'is_published' => true,
        'published_at' => now(),
    ]);
}

it('keeps the panel open but blocks publishing after the 7-day email grace', function () {
    $fresh = User::factory()->unverified()->create(['created_at' => now()->subDays(3)]);

    $this->actingAs($fresh)
        ->post('/vende', [])
        ->assertSessionHasErrors();

    expect(session('error'))->toBeNull();

    $expired = User::factory()->unverified()->create(['created_at' => now()->subDays(8)]);

    $this->actingAs($expired)
        ->post('/vende', [])
        ->assertSessionHas('error');

    $this->actingAs($expired)->get('/panel')->assertOk();
});

it('shares the seller whatsapp from the profile and lets the listing override it', function () {
    $owner = User::factory()->create(['phone' => '8111111111']);
    Profile::create(['user_id' => $owner->getKey(), 'full_name' => $owner->name, 'phone' => '8122222222']);
    $car = feedbackCar($owner);

    $resolved = (new CarResource($car->fresh()->load('owner.profile')))->resolve(request());

    expect($resolved['whatsapp'])->toBe('8122222222');

    $car->update(['contact_whatsapp' => '8133333333']);

    $resolved = (new CarResource($car->fresh()->load('owner.profile')))->resolve(request());

    expect($resolved['whatsapp'])->toBe('8133333333');
});

it('requires extra confirmation to delete a user with an active membership', function () {
    $this->seed();

    $admin = User::factory()->create();
    $admin->assignRole('superadmin');

    $target = User::factory()->create();
    $car = feedbackCar($target);

    Subscription::create([
        'user_id' => $target->getKey(),
        'kind' => 'membership',
        'status' => 'active',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addMonth(),
        'amount' => 499,
    ]);

    $url = route('admin.users.destroy', $target);

    $this->actingAs($admin)->delete($url)->assertSessionHasErrors('membership');
    expect(User::query()->find($target->getKey()))->not->toBeNull();

    $this->actingAs($admin)->delete($url, ['confirm_membership' => true])->assertRedirect();

    expect(User::query()->find($target->getKey()))->toBeNull();
    expect(Car::withTrashed()->find($car->getKey()))->toBeNull();
});
