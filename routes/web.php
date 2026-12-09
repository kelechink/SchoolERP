<?php

use App\Http\Controllers\Admin\SchoolController as AdminSchoolController;
use App\Http\Controllers\Admin\SchoolDomainController as AdminSchoolDomainController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Route;

/*
| Figuraid back office: admin.{platform domain}. Registered first so the
| domain-specific routes win over the host-agnostic school routes below.
*/
Route::domain(config('figureedu.admin_subdomain').'.'.config('figureedu.domain'))
    ->middleware(['auth', 'platform'])
    ->name('admin.')
    ->group(function () {
        Route::redirect('/', '/schools')->name('home');
        Route::get('/schools', [AdminSchoolController::class, 'index'])->name('schools.index');
        Route::get('/schools/create', [AdminSchoolController::class, 'create'])->name('schools.create');
        Route::post('/schools', [AdminSchoolController::class, 'store'])->name('schools.store');
        Route::get('/schools/{school}', [AdminSchoolController::class, 'show'])->name('schools.show');
        Route::get('/schools/{school}/edit', [AdminSchoolController::class, 'edit'])->name('schools.edit');
        Route::put('/schools/{school}', [AdminSchoolController::class, 'update'])->name('schools.update');
        Route::post('/schools/{school}/domains', [AdminSchoolDomainController::class, 'store'])->name('schools.domains.store');
        Route::delete('/schools/{school}/domains/{domain}', [AdminSchoolDomainController::class, 'destroy'])
            ->scopeBindings()->name('schools.domains.destroy');
    });

/*
| Public platform site (bare domain) and school home.
*/
Route::get('/', function (CurrentSchool $current) {
    if ($current->check()) {
        return redirect()->route(auth()->check() ? 'dashboard' : 'login');
    }

    if ($current->isPlatform()) {
        return redirect()->route('admin.home');
    }

    return view('welcome');
})->name('home');

/*
| School area: {slug}.{platform domain} or the school's custom domain.
*/
Route::middleware(['tenant', 'auth'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');

    Route::get('/audit-log', AuditLogController::class)->name('audit.index');
});

Route::middleware('apphost')->group(__DIR__.'/auth.php');
