<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\CarStatus;
use App\Models\CarVersion;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\AdminNotificationService;
use App\Services\CarCatalog\CarVersionService;
use App\Services\PaymentCheckoutService;
use App\Services\PaymentMethodsService;
use App\Services\PublicationPlanService;
use App\Support\AgencyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class VendeController extends Controller
{
    public function store(
        Request $request,
        CarVersionService $carVersions,
        PublicationPlanService $publicationPlans,
        PaymentMethodsService $paymentMethods,
        PaymentCheckoutService $checkout,
        AdminNotificationService $adminNotifications,
    ): SymfonyResponse|RedirectResponse {
        $validated = $request->validate([
            ...$this->carRules(),
            'images' => ['required', 'array', 'min:1', 'max:12'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $validated['contact_whatsapp'] = preg_replace('/\D/', '', (string) $validated['contact_whatsapp']);

        $isAdmin = $request->user()->hasAdminPrivileges();

        $agency = app(AgencyContext::class)->current($request);
        $agency = $agency && $request->user()->belongsToAgency($agency) ? $agency : null;

        $plan = null;
        $requiresPayment = false;
        $activeSubscription = null;

        if (! $isAdmin && $agency) {
            if (! $agency->is_active || ($agency->plan_expires_at && $agency->plan_expires_at->isPast())) {
                throw ValidationException::withMessages([
                    'plan_key' => 'El plan de la agencia venció. Renueva el plan para publicar autos.',
                ]);
            }

            $plan = $publicationPlans->planForAgency($agency);

            if (! $plan || ! $plan->is_active) {
                throw ValidationException::withMessages([
                    'plan_key' => 'La agencia no tiene un plan de publicación activo.',
                ]);
            }

            if ($publicationPlans->activeAgencyCarsCount($agency) >= max((int) $agency->max_cars, 1)) {
                throw ValidationException::withMessages([
                    'plan_key' => 'La agencia alcanzó su límite de autos. Actualiza el plan para publicar más.',
                ]);
            }
        } elseif (! $isAdmin) {
            $activeSubscription = $publicationPlans->activeForUser($request->user());

            if ($activeSubscription) {
                $plan = $publicationPlans->planFor($activeSubscription);

                if (! $plan) {
                    throw ValidationException::withMessages([
                        'plan_key' => 'Tu plan activo ya no está disponible. Contacta a soporte.',
                    ]);
                }

                if ($publicationPlans->activeCarsCount($request->user()) >= $publicationPlans->maxCars($activeSubscription)) {
                    throw ValidationException::withMessages([
                        'plan_key' => 'Alcanzaste el límite de autos de tu plan. Renueva o cambia de plan para publicar más.',
                    ]);
                }
            } else {
                if (! isset($validated['plan_key'])) {
                    throw ValidationException::withMessages([
                        'plan_key' => 'Selecciona un plan para publicar un auto.',
                    ]);
                }

                $plan = Plan::query()
                    ->where('key_name', $validated['plan_key'])
                    ->where('type', 'publication')
                    ->where('is_active', true)
                    ->whereIn('audience', ['user', 'both'])
                    ->first();

                if (! $plan) {
                    throw ValidationException::withMessages([
                        'plan_key' => 'El plan seleccionado no está disponible para publicar un auto.',
                    ]);
                }

                $requiresPayment = (float) $plan->price > 0;

                if ($requiresPayment && filled($validated['payment_method'] ?? null) && ! $paymentMethods->isAvailable($validated['payment_method'])) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'El método de pago seleccionado no está disponible o configurado.',
                    ]);
                }
            }
        } else {
            $plan = isset($validated['plan_key'])
                ? Plan::query()->where('key_name', $validated['plan_key'])->where('type', 'publication')->first()
                : null;
        }

        $status = CarStatus::query()->where('name', $requiresPayment ? 'pendiente' : 'en_venta')->first();

        $brand = CarBrand::query()->find($validated['brand_id']);
        $model = CarModel::query()->find($validated['model_id']);

        if (! $model || $model->brand_id !== $brand?->getKey()) {
            throw ValidationException::withMessages([
                'model_id' => 'El modelo no pertenece a la marca seleccionada.',
            ]);
        }

        $version = $carVersions->validateForModel($model, $validated['version_id'], (int) $validated['year']);

        if (! $version) {
            throw ValidationException::withMessages([
                'version_id' => 'La versión no pertenece al modelo o año seleccionado.',
            ]);
        }

        $baseSlug = Str::slug(implode('-', array_filter([
            $validated['year'],
            $brand?->name,
            $model?->name,
        ])));

        $car = Car::query()->create([
            ...collect($validated)->except(['images', 'plan_key', 'version_id'])->all(),
            'version_id' => $version->getKey(),
            'owner_id' => $request->user()->getKey(),
            'agency_id' => $agency?->getKey(),
            'seller_id' => $agency ? $request->user()->getKey() : null,
            'status_id' => $status?->getKey(),
            'plan' => $plan?->key_name,
            'slug' => $baseSlug.'-'.Str::lower(Str::random(6)),
            'is_published' => true,
            'published_at' => now(),
        ]);

        $gallery = [];
        foreach ($request->file('images', []) as $index => $image) {
            $path = $image->store("cars/{$car->getKey()}", 'public');
            $url = Storage::disk('public')->url($path);
            $gallery[] = $url;

            if ($index === 0) {
                $car->image = $url;
            }
        }

        $car->gallery = $gallery;
        $car->save();

        $subscription = null;

        if ($plan && ! $isAdmin && ! $agency && ! $activeSubscription) {
            $subscription = Subscription::query()->create([
                'user_id' => $request->user()->getKey(),
                'kind' => 'publication',
                'plan_id' => $plan->getKey(),
                'car_id' => $car->getKey(),
                'status' => $requiresPayment ? 'pending' : 'active',
                'billing_cycle' => 'total',
                'amount' => (float) $plan->price,
                'starts_at' => $requiresPayment ? null : now(),
                'ends_at' => $requiresPayment ? null : now()->addWeeks((int) $plan->duration_weeks),
                'metadata' => $publicationPlans->snapshot($plan),
            ]);
        }

        $adminNotifications->notifyCarCreated($car, $request->user());

        if ($subscription && ! $requiresPayment) {
            $adminNotifications->notifyPlanPurchased($subscription);
        }

        if ($request->routeIs('admin.cars.store')) {
            return redirect()
                ->route('admin.cars')
                ->with('success', 'Auto publicado correctamente desde el panel administrativo.');
        }

        if ($requiresPayment && $subscription) {
            if (filled($validated['payment_method'] ?? null)) {
                try {
                    return $checkout->start($subscription, $request->user(), $validated['payment_method']);
                } catch (\Throwable $exception) {
                    report($exception);

                    return redirect()
                        ->route('checkout.show', $subscription)
                        ->with('error', 'Tu auto fue guardado, pero no pudimos iniciar la pasarela seleccionada. Intenta nuevamente o elige otro método.');
                }
            }

            return redirect()
                ->route('checkout.show', $subscription)
                ->with('success', 'Tu auto fue creado. Completa el pago para publicarlo.');
        }

        return redirect()
            ->route('autos.show', $car->slug)
            ->with('success', 'Tu auto se publicó correctamente.');
    }

    public function update(
        Request $request,
        Car $car,
        CarVersionService $carVersions,
    ): RedirectResponse {
        $this->authorize('update', $car);

        $validated = $request->validate([
            ...$this->carRules(),
            'images' => ['nullable', 'array', 'max:12'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'existing_images' => ['nullable', 'array', 'max:12'],
            'existing_images.*' => ['string', 'max:2048'],
            'removed_images' => ['nullable', 'array', 'max:12'],
            'removed_images.*' => ['string', 'max:2048'],
            'primary_image' => ['nullable', 'string', 'max:2048'],
        ]);

        $validated['contact_whatsapp'] = preg_replace('/\D/', '', (string) $validated['contact_whatsapp']);

        $version = $this->validateCarRelations($carVersions, $validated);

        $currentGallery = collect($car->gallery ?? [])
            ->filter(fn ($image) => is_string($image))
            ->values();

        $existingImages = collect($validated['existing_images'] ?? [])
            ->filter(fn ($image) => is_string($image) && $currentGallery->contains($image))
            ->unique()
            ->values();

        $gallery = $existingImages->all();

        foreach ($request->file('images', []) as $image) {
            $path = $image->store("cars/{$car->getKey()}", 'public');
            $gallery[] = Storage::disk('public')->url($path);
        }

        $primaryImage = $validated['primary_image'] ?? null;

        if (is_string($primaryImage) && str_starts_with($primaryImage, 'new:')) {
            $primaryImage = $gallery[(int) Str::after($primaryImage, 'new:')] ?? null;
        }

        if (! is_string($primaryImage) || ! in_array($primaryImage, $gallery, true)) {
            $primaryImage = $gallery[0] ?? null;
        }

        $car->update([
            ...collect($validated)->except([
                'images',
                'existing_images',
                'removed_images',
                'primary_image',
                'plan_key',
                'payment_method',
            ])->all(),
            'version_id' => $version->getKey(),
            'gallery' => array_values($gallery),
            'image' => $primaryImage,
        ]);

        return redirect()
            ->route('panel.publications')
            ->with('success', 'Publicación actualizada correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    private function carRules(): array
    {
        return [
            'brand_id' => ['required', 'uuid', 'exists:car_brands,id'],
            'model_id' => ['required', 'uuid', 'exists:car_models,id'],
            'version_id' => ['required', 'uuid', 'exists:car_versions,id'],
            'year' => ['required', 'integer', 'min:1990', 'max:'.(date('Y') + 1)],
            'km' => ['required', 'integer', 'min:0', 'max:2000000'],
            'price' => ['required', 'numeric', 'min:1000', 'max:100000000'],
            'description' => ['required', 'string', 'min:20', 'max:2000'],
            'transmission' => ['nullable', Rule::in(['Automática', 'Manual', 'CVT'])],
            'fuel' => ['nullable', Rule::in(['Gasolina', 'Diésel', 'Híbrido', 'Eléctrico'])],
            'body' => ['nullable', Rule::in(['Sedán', 'SUV', 'Hatchback', 'Pickup', 'Coupé', 'Van'])],
            'color' => ['nullable', 'string', 'max:40'],
            'interior_color' => ['nullable', 'string', 'max:40'],
            'invoice_type' => ['nullable', Rule::in([
                'Factura original',
                'Factura de agencia',
                'Factura de particular',
                'Factura de seguro',
                'Factura de seminuevo',
                'Sin factura',
            ])],
            'owners_count' => ['nullable', 'integer', 'min:0', 'max:20'],
            'insurance_status' => ['nullable', Rule::in([
                'Con seguro',
                'Sin seguro',
                'Vigente',
                'Vencido',
            ])],
            'city' => ['required', 'string', 'max:80'],
            'contact_whatsapp' => ['required', 'string', 'min:10', 'max:20', 'regex:/^[0-9+()\-\s]+$/'],
            'state' => ['nullable', 'string', 'max:80'],
            'accepts_trade' => ['boolean'],
            'trade_preference' => ['nullable', 'string', 'max:160'],
            'vin' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{17}$/'],
            'serial_number' => ['nullable', 'string', 'max:40'],
            'plates' => ['nullable', 'string', 'max:20'],
            'plan_key' => ['nullable', 'string', 'exists:plans,key_name'],
            'payment_method' => ['nullable', 'string', Rule::in(app(PaymentMethodsService::class)->allKeys())],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function validateCarRelations(CarVersionService $carVersions, array $validated): CarVersion
    {
        $brand = CarBrand::query()->find($validated['brand_id']);
        $model = CarModel::query()->find($validated['model_id']);

        if (! $model || $model->brand_id !== $brand?->getKey()) {
            throw ValidationException::withMessages([
                'model_id' => 'El modelo no pertenece a la marca seleccionada.',
            ]);
        }

        $version = $carVersions->validateForModel($model, $validated['version_id'], (int) $validated['year']);

        if (! $version) {
            throw ValidationException::withMessages([
                'version_id' => 'La versión no pertenece al modelo o año seleccionado.',
            ]);
        }

        return $version;
    }
}
