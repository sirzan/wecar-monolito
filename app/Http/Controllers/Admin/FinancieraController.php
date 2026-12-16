<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreditApplication;
use App\Models\Financiera;
use App\Services\FinancieraPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FinancieraController extends Controller
{
    public function __construct(private readonly FinancieraPolicyService $policies) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Financieras', [
            'financieras' => Financiera::query()
                ->withCount('creditApplications')
                ->orderBy('orden')
                ->orderBy('nombre')
                ->get(),
            'canManage' => (bool) $request->user()?->hasAnyRole(['superadmin', 'manager']),
            'canDelete' => (bool) $request->user()?->hasRole('superadmin'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['superadmin', 'manager']), 403, 'No tienes permisos para crear financieras.');

        $financiera = Financiera::query()->create($this->validated($request));
        $this->policies->bumpCatalogVersion();

        Log::info('Admin created financiera', [
            'actor_id' => $request->user()->getKey(),
            'financiera_id' => $financiera->getKey(),
            'slug' => $financiera->slug,
        ]);

        return back()->with('success', 'Financiera creada.');
    }

    public function update(Request $request, Financiera $financiera): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['superadmin', 'manager']), 403, 'No tienes permisos para editar financieras.');

        $data = $this->validated($request, $financiera);

        if (($data['politicas_url'] ?? null) !== $financiera->politicas_url && blank($data['politicas_resumen'] ?? null)) {
            $data['politicas_synced_at'] = null;
        }

        $financiera->update($data);
        $this->policies->bumpCatalogVersion();

        Log::info('Admin updated financiera', [
            'actor_id' => $request->user()->getKey(),
            'financiera_id' => $financiera->getKey(),
            'slug' => $financiera->slug,
            'activo' => $financiera->activo,
        ]);

        return back()->with('success', 'Financiera actualizada.');
    }

    public function destroy(Request $request, Financiera $financiera): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('superadmin'), 403, 'Solo un superadmin puede eliminar financieras.');

        if (CreditApplication::query()->where('financiera_id', $financiera->getKey())->exists()) {
            throw ValidationException::withMessages([
                'financiera' => 'No se puede eliminar una financiera con solicitudes de crédito asociadas. Desactívala en su lugar.',
            ]);
        }

        $financieraId = $financiera->getKey();
        $financieraSlug = $financiera->slug;

        $financiera->delete();
        $this->policies->bumpCatalogVersion();

        Log::warning('Admin deleted financiera', [
            'actor_id' => $request->user()->getKey(),
            'financiera_id' => $financieraId,
            'slug' => $financieraSlug,
        ]);

        return back()->with('success', 'Financiera eliminada.');
    }

    public function syncPolicies(Request $request, Financiera $financiera): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['superadmin', 'manager']), 403, 'No tienes permisos para sincronizar políticas.');

        $summary = $this->policies->sync($financiera, true);

        if (! filled($summary)) {
            return back()->with('error', 'No se pudieron obtener políticas automáticamente. Verifica la URL o captura un resumen manual.');
        }

        return back()->with('success', 'Políticas de '.$financiera->nombre.' actualizadas para el análisis con IA.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Financiera $financiera = null): array
    {
        $rawSlug = trim((string) $request->input('slug', ''));
        $rawNombre = trim((string) $request->input('nombre', ''));
        $normalizedSlug = Str::slug($rawSlug !== '' ? $rawSlug : $rawNombre);

        $request->merge([
            'slug' => $normalizedSlug !== '' ? $normalizedSlug : null,
            'url' => filled($request->input('url')) ? trim((string) $request->input('url')) : null,
            'politicas_url' => filled($request->input('politicas_url')) ? trim((string) $request->input('politicas_url')) : null,
        ]);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:140', Rule::unique('financieras', 'slug')->ignore($financiera?->getKey())],
            'tipo' => ['required', 'in:banco,financiera_marca,autofinanciamiento,prendaria,fintech'],
            'vehicle_condition' => ['required', 'in:any,new,used'],
            'brand_scope' => ['nullable', 'string', 'max:500'],
            'max_vehicle_age' => ['nullable', 'integer', 'min:0', 'max:50'],
            'requires_membership' => ['boolean'],
            'logo' => ['nullable', 'string', 'max:500'],
            'url' => [
                'nullable',
                'url:http,https',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && ! $this->policies->isSafePublicUrl((string) $value)) {
                        $fail('La URL del sitio debe ser una dirección pública válida (http o https).');
                    }
                },
            ],
            'color' => ['nullable', 'string', 'max:20'],
            'tasa_min' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tasa_max' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cat_min' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cat_max' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'enganche_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'plazo_max' => ['nullable', 'integer', 'min:1', 'max:120'],
            'score_min' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'destacado' => ['boolean'],
            'aplica_para' => ['nullable', 'string', 'max:200'],
            'contacto' => ['nullable', 'string', 'max:200'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'politicas_url' => [
                'nullable',
                'url:http,https',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && ! $this->policies->isSafePublicUrl((string) $value)) {
                        $fail('La URL de políticas debe ser una dirección pública válida (http o https).');
                    }
                },
            ],
            'politicas_resumen' => ['nullable', 'string', 'max:5000'],
            'orden' => ['nullable', 'integer', 'min:0'],
            'activo' => ['boolean'],
        ]);

        $validated['orden'] = $validated['orden'] ?? 0;
        $validated['politicas_resumen'] = filled($validated['politicas_resumen'] ?? null)
            ? trim((string) $validated['politicas_resumen'])
            : null;

        if (filled($validated['tasa_min'] ?? null)
            && filled($validated['tasa_max'] ?? null)
            && $validated['tasa_min'] > $validated['tasa_max']) {
            throw ValidationException::withMessages([
                'tasa_min' => 'La tasa mínima no puede ser mayor que la máxima.',
            ]);
        }

        if (filled($validated['cat_min'] ?? null)
            && filled($validated['cat_max'] ?? null)
            && $validated['cat_min'] > $validated['cat_max']) {
            throw ValidationException::withMessages([
                'cat_min' => 'El CAT mínimo no puede ser mayor que el máximo.',
            ]);
        }

        $validated['brand_scope'] = filled($validated['brand_scope'] ?? null)
            ? collect(explode(',', (string) $validated['brand_scope']))->map(fn (string $brand) => Str::slug(trim($brand)))->filter()->unique()->values()->all()
            : null;

        return $validated;
    }
}
