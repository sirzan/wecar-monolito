<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'slug', 'nombre', 'tipo', 'logo', 'url', 'color', 'vehicle_condition', 'brand_scope', 'max_vehicle_age',
    'requires_membership', 'tasa_min', 'tasa_max', 'cat_min', 'cat_max', 'enganche_pct', 'plazo_max',
    'score_min', 'destacado', 'aplica_para', 'contacto', 'notas', 'politicas_url', 'politicas_resumen',
    'politicas_synced_at', 'orden', 'activo',
])]
class Financiera extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'destacado' => 'boolean',
            'activo' => 'boolean',
            'brand_scope' => 'array',
            'requires_membership' => 'boolean',
            'max_vehicle_age' => 'integer',
            'tasa_min' => 'decimal:2',
            'tasa_max' => 'decimal:2',
            'cat_min' => 'decimal:2',
            'cat_max' => 'decimal:2',
            'politicas_synced_at' => 'datetime',
        ];
    }

    public function creditApplications(): HasMany
    {
        return $this->hasMany(CreditApplication::class, 'financiera_id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
