<?php

use App\Models\CreditApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('generates a financing quote pdf from a simulation', function () {
    $response = $this->post(route('credit.quote.simulate'), [
        'financiera' => 'BBVA Auto',
        'price' => 345000,
        'down_payment' => 69000,
        'down_payment_percent' => 20,
        'term_months' => 48,
        'monthly_payment' => 7590,
        'rate' => 14.5,
        'cat' => 18.2,
        'service_fee' => 8625,
        'total_to_pay' => 433320,
        'profile' => [
            'ingreso_mensual' => 35000,
            'antiguedad' => 2,
            'bureau' => 'excelente',
        ],
        'car' => [
            'brand' => 'Mazda',
            'model' => 'Mazda 3',
            'version' => 'i Grand Touring Sedan',
            'year' => 2022,
        ],
        'applicant' => [
            'full_name' => 'Roberto Garza Martínez',
            'email' => 'roberto@example.com',
            'phone' => '8135544194',
            'address' => 'San Pedro Garza García, N.L.',
        ],
    ]);

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('cotizacion-financiamiento-CR-');
});

it('lets the owner download the quote of a credit application', function () {
    $user = User::factory()->create();
    $application = CreditApplication::factory()->for($user)->create();

    $response = $this->actingAs($user)->get(route('credit.quote.pdf', $application));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))->toContain($application->folio);
});

it('forbids other users from downloading a credit application quote', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $application = CreditApplication::factory()->for($owner)->create();

    $this->actingAs($intruder)
        ->get(route('credit.quote.pdf', $application))
        ->assertForbidden();
});
