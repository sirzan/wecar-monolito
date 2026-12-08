<?php

namespace App\Http\Middleware;

use App\Models\ExternalListing;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\PaymentMethodsService;
use App\Support\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $agencyContext = app(AgencyContext::class);
        $currentAgency = $user ? $agencyContext->current($request) : null;
        $agencies = $user ? $agencyContext->allFor($request) : collect();
        $paymentMethods = app(PaymentMethodsService::class);

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'url' => config('app.url'),
                'locale' => app()->getLocale(),
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar_url' => $this->existingAvatarUrl($user),
                    'didit_status' => $user->profile?->didit_status,
                    'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                    'email_verification_grace_ends_at' => $user->email_verified_at === null
                        ? $user->created_at?->copy()->addDays(7)?->toIso8601String()
                        : null,
                    'roles' => $user->getRoleNames(),
                    'permissions' => $user->getAllPermissions()->pluck('name'),
                    'two_factor_enabled' => ! is_null($user->two_factor_confirmed_at),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
            'currentAgency' => $currentAgency ? [
                'id' => $currentAgency->getKey(),
                'slug' => $currentAgency->slug,
                'name' => $currentAgency->name,
                'logo' => $currentAgency->logo,
                'plan' => $currentAgency->plan,
                'max_cars' => $currentAgency->max_cars,
                'role' => $user?->agencyRole($currentAgency),
            ] : null,
            'agencies' => $agencies->map(fn ($agency) => [
                'id' => $agency->getKey(),
                'slug' => $agency->slug,
                'name' => $agency->name,
            ])->values(),
            'site' => [
                'contact' => SiteSetting::get('contact_info', []),
                'footer' => SiteSetting::get('footer_config', []),
            ],
            'externalSearch' => [
                'enabled' => (bool) config('external_search.enabled', true)
                    && (filled(config('services.firecrawl.key')) || (bool) config('services.apify.facebook_enabled')),
            ],
            'favoriteIds' => $user ? fn () => $user->favorites()->whereNotNull('car_id')->pluck('car_id') : [],
            'externalFavoriteIds' => $user ? fn () => ExternalListing::query()
                ->whereIn('id', $user->favorites()->whereNotNull('external_listing_id')->pluck('external_listing_id'))
                ->pluck('external_id') : [],
            'push' => [
                'publicKey' => config('services.webpush.public_key'),
            ],
            'paymentMethods' => $paymentMethods->frontendMap(),
            'paymentMethodOptions' => $paymentMethods->options(),
        ];
    }

    private function existingAvatarUrl(User $user): ?string
    {
        $url = $user->avatar_url ?? $user->profile?->avatar_url;

        if (! $url) {
            return null;
        }

        $publicUrl = rtrim((string) config('filesystems.disks.public.url'), '/').'/';

        if (str_starts_with($url, $publicUrl)) {
            $path = Str::after($url, $publicUrl);

            return Storage::disk('public')->exists($path) ? $url : null;
        }

        $parsedPath = parse_url($url, PHP_URL_PATH);

        if (is_string($parsedPath) && str_starts_with($parsedPath, '/storage/')) {
            $path = ltrim(Str::after($parsedPath, '/storage/'), '/');

            return Storage::disk('public')->exists($path)
                ? Storage::disk('public')->url($path)
                : null;
        }

        return $url;
    }
}
