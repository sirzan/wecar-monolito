<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    private const ADMIN_ROLES = ['superadmin', 'manager', 'viewer'];

    public function index(Request $request, MembershipService $memberships): Response
    {
        $filters = $request->only(['q', 'role']);

        $users = User::query()
            ->with('roles')
            ->withCount(['cars', 'agenciesOwned'])
            ->when($filters['q'] ?? null, function ($query, string $q) {
                $term = '%'.trim($q).'%';
                $query->where(function ($query) use ($term) {
                    $query->whereLike('name', $term)
                        ->orWhereLike('email', $term);
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->role($role))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $activeSuperadminsCount = User::query()
            ->where('is_active', true)
            ->role('superadmin')
            ->count();

        return Inertia::render('Admin/Users', [
            'users' => $users->through(fn (User $user) => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->pluck('name')->values(),
                'cars_count' => (int) ($user->cars_count ?? 0),
                'agencies_owned_count' => (int) ($user->agencies_owned_count ?? 0),
                'has_active_membership' => $memberships->active($user) !== null,
                'created_at' => $user->created_at?->toIso8601String(),
            ]),
            'filters' => $filters,
            'roles' => self::ADMIN_ROLES,
            'activeSuperadminsCount' => $activeSuperadminsCount,
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Solo un superadmin puede eliminar usuarios.');
        abort_if($request->user()->is($user), 403, 'No puedes eliminar tu propio usuario.');

        if ($user->hasRole('superadmin')) {
            if (User::query()->role('superadmin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'Debe existir al menos un superadmin.',
                ]);
            }

            if ($user->is_active && User::query()->where('is_active', true)->role('superadmin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'Debe existir al menos un superadmin activo.',
                ]);
            }
        }

        $hasActiveMembership = app(MembershipService::class)->active($user) !== null;

        if ($hasActiveMembership && ! $request->boolean('confirm_membership')) {
            throw ValidationException::withMessages([
                'membership' => 'Este usuario tiene una membresía activa. Confirma la eliminación para continuar.',
            ]);
        }

        $hasOwnedAgency = $user->agenciesOwned()->exists();

        if ($hasOwnedAgency && ! $request->boolean('confirm_agency')) {
            throw ValidationException::withMessages([
                'agency' => 'Este usuario es propietario de una agencia. Confirma la eliminación para continuar.',
            ]);
        }

        $targetEmail = $user->email;
        $targetId = $user->getKey();

        DB::transaction(function () use ($user): void {
            $this->invalidateUserSessions($user);
            $user->cars()->withTrashed()->get()->each(fn ($car) => $car->forceDelete());
            $user->syncRoles([]);
            $user->delete();
        });

        Log::warning('Admin deleted user', [
            'actor_id' => $request->user()->getKey(),
            'target_user_id' => $targetId,
            'target_email' => $targetEmail,
            'had_active_membership' => $hasActiveMembership,
            'had_owned_agency' => $hasOwnedAgency,
        ]);

        return back()->with('success', 'Usuario eliminado.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Solo un superadmin puede editar usuarios.');
        abort_if($request->user()->is($user), 403, 'No puedes modificar tu propio usuario.');

        $validated = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*' => ['in:'.implode(',', self::ADMIN_ROLES)],
            'is_active' => ['required', 'boolean'],
        ]);

        $currentAdminRoles = $user->getRoleNames()->intersect(self::ADMIN_ROLES);
        $isSuperadmin = $currentAdminRoles->contains('superadmin');
        $removingSuperadmin = $isSuperadmin && ! in_array('superadmin', $validated['roles'], true);
        $deactivatingSuperadmin = $isSuperadmin && $user->is_active && ! $validated['is_active'];

        if ($removingSuperadmin) {
            if (User::query()->role('superadmin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'roles' => 'Debe existir al menos un superadmin.',
                ]);
            }
        }

        if (($removingSuperadmin || $deactivatingSuperadmin) && $user->is_active) {
            $activeSuperadmins = User::query()->where('is_active', true)->role('superadmin')->count();

            if ($activeSuperadmins <= 1) {
                throw ValidationException::withMessages([
                    'roles' => 'Debe existir al menos un superadmin activo.',
                ]);
            }
        }

        DB::transaction(function () use ($user, $validated) {
            foreach (self::ADMIN_ROLES as $role) {
                if (! in_array($role, $validated['roles'], true)) {
                    $user->removeRole($role);
                }
            }

            foreach ($validated['roles'] as $role) {
                $user->assignRole($role);
            }

            $user->update(['is_active' => $validated['is_active']]);

            if (! $validated['is_active']) {
                $this->invalidateUserSessions($user);
            }
        });

        Log::info('Admin updated user', [
            'actor_id' => $request->user()->getKey(),
            'target_user_id' => $user->getKey(),
            'roles' => $validated['roles'],
            'is_active' => $validated['is_active'],
        ]);

        return back()->with('success', 'Usuario actualizado.');
    }

    private function invalidateUserSessions(User $user): void
    {
        $table = (string) config('session.table', 'sessions');

        if (Schema::hasTable($table)) {
            DB::table($table)->where('user_id', $user->getKey())->delete();
        }
    }
}
