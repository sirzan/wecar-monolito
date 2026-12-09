<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        return Inertia::render('Admin/Users', [
            'users' => $users->through(fn (User $user) => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->pluck('name')->values(),
                'has_active_membership' => $memberships->active($user) !== null,
                'created_at' => $user->created_at?->toIso8601String(),
            ]),
            'filters' => $filters,
            'roles' => self::ADMIN_ROLES,
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        abort_if($request->user()->is($user), 403, 'No puedes eliminar tu propio usuario.');

        if ($user->hasRole('superadmin') && User::query()->role('superadmin')->count() <= 1) {
            throw ValidationException::withMessages([
                'user' => 'Debe existir al menos un superadmin.',
            ]);
        }

        $hasActiveMembership = app(MembershipService::class)->active($user) !== null;

        if ($hasActiveMembership && ! $request->boolean('confirm_membership')) {
            throw ValidationException::withMessages([
                'membership' => 'Este usuario tiene una membresía activa. Confirma la eliminación para continuar.',
            ]);
        }

        DB::transaction(function () use ($user): void {
            $user->cars()->withTrashed()->get()->each(fn ($car) => $car->forceDelete());
            $user->syncRoles([]);
            $user->delete();
        });

        return back()->with('success', 'Usuario eliminado.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        abort_if($request->user()->is($user), 403, 'No puedes modificar tu propio usuario.');

        $validated = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*' => ['in:'.implode(',', self::ADMIN_ROLES)],
            'is_active' => ['required', 'boolean'],
        ]);

        $currentAdminRoles = $user->getRoleNames()->intersect(self::ADMIN_ROLES);

        if ($currentAdminRoles->contains('superadmin') && ! in_array('superadmin', $validated['roles'], true)) {
            $superadmins = User::query()->role('superadmin')->count();

            if ($superadmins <= 1) {
                throw ValidationException::withMessages([
                    'roles' => 'Debe existir al menos un superadmin.',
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
        });

        return back()->with('success', 'Usuario actualizado.');
    }
}
