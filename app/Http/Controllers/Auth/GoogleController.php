<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use App\Services\AdminNotificationService;
use App\Support\LoginRedirector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    public function __construct(private readonly LoginRedirector $redirector) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()->route('login')->with('error', 'El inicio de sesión con Google no está configurado.');
        }

        $this->redirector->storeIntended($request, $request->query('redirect'));

        try {
            return Socialite::driver('google')->redirect();
        } catch (\Throwable $exception) {
            Log::error('Google OAuth redirect failed', [
                'message' => $exception->getMessage(),
            ]);

            return redirect()->route('login')->with('error', 'No pudimos conectar con Google. Intenta de nuevo.');
        }
    }

    public function callback(): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()->route('login')->with('error', 'El inicio de sesión con Google no está configurado.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $exception) {
            Log::error('Google OAuth callback failed', [
                'message' => $exception->getMessage(),
            ]);

            return redirect()->route('login')->with('error', 'No pudimos iniciar sesión con Google. Intenta de nuevo.');
        }

        $email = $googleUser->getEmail();

        if (! is_string($email) || $email === '') {
            return redirect()->route('login')->with('error', 'Google no proporcionó un correo electrónico válido.');
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $isNewUser = ! $user->exists;

        if ($user->exists && ! $user->is_active) {
            return redirect()->route('login')->with('error', 'Esta cuenta está desactivada.');
        }

        if ($isNewUser) {
            $user->name = $googleUser->getName() ?: $googleUser->getNickname() ?: 'Usuario Wecar';
            $user->password = Hash::make(Str::random(32));
            $user->email_verified_at = now();
            $user->is_active = true;
            $user->save();
        }

        Profile::query()->firstOrCreate(
            ['user_id' => $user->getKey()],
            ['full_name' => $user->name],
        );

        if ($user->getRoleNames()->isEmpty()) {
            $user->assignRole('seller');
        }

        if ($isNewUser) {
            app(AdminNotificationService::class)->notifyUserRegistered($user, 'google');
        }

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return redirect()->to($this->redirector->path(request()));
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }
}
