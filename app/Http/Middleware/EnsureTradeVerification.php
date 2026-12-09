<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTradeVerification
{
    /**
     * Publishing and financing require a verified email after the 7-day grace period.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Debes iniciar sesión.'], 401)
                : redirect()->route('login');
        }

        if ($user->hasVerifiedEmail()) {
            return $next($request);
        }

        $graceEndsAt = $user->created_at?->copy()->addDays(7);

        if ($graceEndsAt !== null && now()->lt($graceEndsAt)) {
            return $next($request);
        }

        $message = 'Verifica tu correo electrónico para publicar o solicitar financiamiento.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return back()->with('error', $message);
    }
}
