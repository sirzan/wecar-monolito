<?php

use App\Http\Controllers\DiditController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\Panel\AgencyController;
use App\Http\Controllers\Panel\BillingController;
use App\Http\Controllers\Panel\CreditController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\InvitationController;
use App\Http\Controllers\Panel\MembershipController;
use App\Http\Controllers\Panel\PaymentMethodsController;
use App\Http\Controllers\Panel\ProfileController;
use App\Http\Controllers\Panel\PublicationController;
use App\Http\Controllers\VendeController;
use Illuminate\Support\Facades\Route;

Route::get('/invitaciones/{token}', [InvitationController::class, 'accept'])
    ->name('invitations.accept');

Route::middleware(['auth'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/publicaciones', [PublicationController::class, 'index'])->name('publications');
    Route::get('/publicaciones/{car:id}/editar', [PublicationController::class, 'edit'])->name('publications.edit');
    Route::patch('/publicaciones/{car:id}', [VendeController::class, 'update'])->middleware('trade.verified')->name('publications.update');
    Route::patch('/publicaciones/{car:id}/status', [PublicationController::class, 'updateStatus'])->name('publications.status');
    Route::delete('/publicaciones/{car:id}', [PublicationController::class, 'destroy'])->name('publications.destroy');

    Route::get('/tramites', [CreditController::class, 'index'])->name('credits');
    Route::get('/perfil-crediticio', [ProfileController::class, 'credit'])->name('credit-profile');
    Route::post('/perfil-crediticio', [ProfileController::class, 'updateCredit'])->name('credit-profile.update');

    Route::get('/configuracion', [ProfileController::class, 'edit'])->name('profile');
    Route::post('/configuracion', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/tipo-cuenta', [ProfileController::class, 'updateAccountType'])->name('account-type');
    Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->name('avatar.update');
    Route::delete('/avatar', [ProfileController::class, 'destroyAvatar'])->name('avatar.destroy');

    Route::get('/favoritos', [FavoriteController::class, 'index'])->name('favorites');

    Route::get('/verificacion/retorno', [DiditController::class, 'callback'])->name('identity.callback');

    Route::get('/facturacion', [BillingController::class, 'index'])->name('billing');
    Route::post('/facturacion/renovar', [BillingController::class, 'renew'])->name('billing.renew');

    Route::get('/membresia', [MembershipController::class, 'index'])->name('membership');
    Route::post('/membresia/checkout', [MembershipController::class, 'checkout'])->name('membership.checkout');
    Route::post('/membresia/tokens', [MembershipController::class, 'tokens'])->name('membership.tokens');

    Route::get('/metodos-pago', [PaymentMethodsController::class, 'index'])->name('payment-methods');
    Route::post('/metodos-pago/portal', [PaymentMethodsController::class, 'portal'])->name('payment-methods.portal');
    Route::delete('/metodos-pago/{paymentMethod}', [PaymentMethodsController::class, 'destroy'])->name('payment-methods.destroy');

    Route::prefix('agencia')->name('agency.')->group(function () {
        Route::get('/', [AgencyController::class, 'current'])->name('current');
        Route::post('/switch', [AgencyController::class, 'switch'])->name('switch');
        Route::get('/crear', [AgencyController::class, 'create'])->name('create');
        Route::post('/crear', [AgencyController::class, 'store'])->name('store');

        Route::prefix('/{agency:slug}')->group(function () {
            Route::delete('/', [AgencyController::class, 'destroy'])->name('destroy');
            Route::get('/resumen', [AgencyController::class, 'dashboard'])->name('dashboard');
            Route::get('/inventario', [AgencyController::class, 'inventory'])->name('inventory');
            Route::patch('/inventario/{car:id}', [AgencyController::class, 'updateCar'])->name('inventory.update');
            Route::delete('/inventario/{car:id}', [AgencyController::class, 'destroyCar'])->name('inventory.destroy');
            Route::get('/leads', [AgencyController::class, 'leads'])->name('leads');
            Route::patch('/leads/{lead}', [AgencyController::class, 'updateLead'])->name('leads.update');
            Route::get('/equipo', [AgencyController::class, 'team'])->name('team');
            Route::post('/equipo/invitar', [AgencyController::class, 'invite'])->name('team.invite');
            Route::patch('/equipo/{member}', [AgencyController::class, 'updateMember'])->name('team.update');
            Route::delete('/equipo/{member}', [AgencyController::class, 'removeMember'])->name('team.remove');
            Route::get('/perfil', [AgencyController::class, 'profile'])->name('profile');
            Route::post('/perfil', [AgencyController::class, 'updateProfile'])->name('profile.update');
            Route::get('/facturacion', [AgencyController::class, 'billing'])->name('billing');
            Route::post('/facturacion/renovar', [AgencyController::class, 'renew'])->name('billing.renew');
            Route::get('/configuracion', [AgencyController::class, 'settings'])->name('settings');
        });
    });

    Route::get('/{section}', [DashboardController::class, 'section'])
        ->whereIn('section', ['membresia', 'tramites', 'metodos-pago', 'soporte'])
        ->name('section');
});
