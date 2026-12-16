<?php

use App\Models\CarBrand;
use App\Models\CarModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('recognizes full brand, model and year in smart searches', function () {
    config()->set('services.openai.key', null);

    $brand = CarBrand::query()->firstOrCreate(['slug' => 'mercedes-benz'], ['name' => 'Mercedes-Benz']);
    $model = CarModel::query()->firstOrCreate(
        ['brand_id' => $brand->getKey(), 'slug' => 'clase-c'],
        ['name' => 'Clase C'],
    );

    $this->postJson('/api/ai-search', ['q' => 'Mercedes benz clase C 2022'])
        ->assertOk()
        ->assertJsonPath('filters.brand', 'mercedes-benz')
        ->assertJsonPath('filters.model', $model->getKey())
        ->assertJsonPath('filters.min_year', '2022')
        ->assertJsonPath('filters.max_year', '2022');
});

it('keeps deterministic filters when ai returns unnormalized vehicle values', function () {
    config()->set('services.openai.key', 'test-key');

    $brand = CarBrand::query()->firstOrCreate(['slug' => 'mercedes-benz'], ['name' => 'Mercedes-Benz']);
    $model = CarModel::query()->firstOrCreate(
        ['brand_id' => $brand->getKey(), 'slug' => 'clase-c'],
        ['name' => 'Clase C'],
    );

    Http::fake([
        'https://api.openai.com/*' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'brand' => 'Mercedes Benz',
                        'model' => 'Clase C',
                        'q' => 'Benz Clase',
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ]],
        ]),
    ]);

    $this->postJson('/api/ai-search', ['q' => 'Mercedes benz clase C 2022'])
        ->assertOk()
        ->assertJsonPath('filters.brand', 'mercedes-benz')
        ->assertJsonPath('filters.model', $model->getKey())
        ->assertJsonPath('filters.min_year', '2022')
        ->assertJsonPath('filters.max_year', '2022')
        ->assertJsonMissingPath('filters.q');
});

it('keeps the original query when no structured filter is detected', function () {
    config()->set('services.openai.key', null);

    $this->postJson('/api/ai-search', ['q' => 'camioneta automática'])
        ->assertOk()
        ->assertJsonPath('filters.q', 'camioneta automática');
});
