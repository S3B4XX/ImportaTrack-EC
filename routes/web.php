<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\TariffChapterController;
use App\Http\Controllers\Admin\TariffItemController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Client\ImportController as ClientImportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Operator\ImportController as OperatorImportController;
use App\Http\Controllers\Operator\ImportItemController;
use App\Http\Controllers\Operator\TrackingEventController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\TariffCatalogController;
use App\Http\Controllers\TrackingController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

// Autenticación
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Redirige a cada usuario a su área según el rol
Route::get('/', HomeController::class)->middleware('auth')->name('home');

// ─── Administración ───────────────────────────────────────────────────────────
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'role:'.Role::ADMIN])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::resource('users', UserController::class)->except('show');
        Route::resource('suppliers', SupplierController::class)->except('show');
        Route::resource('tariff-items', TariffItemController::class)->except('show')
            ->parameters(['tariff-items' => 'tariffItem']);

        // Dropdown en cascada: capítulos de una sección del arancel (JSON)
        Route::get('tariff-sections/{section}/chapters', [TariffChapterController::class, 'bySection'])
            ->name('tariff-sections.chapters');

        Route::get('tax-rates', [TaxRateController::class, 'index'])->name('tax-rates.index');
        Route::get('tax-rates/{taxRate}/edit', [TaxRateController::class, 'edit'])->name('tax-rates.edit');
        Route::put('tax-rates/{taxRate}', [TaxRateController::class, 'update'])->name('tax-rates.update');

        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    });

// ─── Operador: tablero, importaciones, productos y eventos (Core) ─────────────
Route::prefix('operador')
    ->name('operator.')
    ->middleware(['auth', 'role:'.Role::OPERATOR])
    ->group(function () {
        Route::get('/', [OperatorImportController::class, 'index'])->name('imports.index');

        // create, store, show, edit, update y destroy con URL en español: /operador/importaciones/...
        Route::resource('importaciones', OperatorImportController::class)
            ->except('index')
            ->parameters(['importaciones' => 'import'])
            ->names('imports');

        Route::post('importaciones/{import}/productos', [ImportItemController::class, 'store'])->name('imports.items.store');
        // scopeBindings: el producto tiene que ser de esa importación; si no, 404.
        Route::delete('importaciones/{import}/productos/{item}', [ImportItemController::class, 'destroy'])
            ->name('imports.items.destroy')
            ->scopeBindings();

        Route::post('importaciones/{import}/eventos', [TrackingEventController::class, 'store'])->name('imports.events.store');
    });

// ─── Cliente: sus importaciones (Core) ────────────────────────────────────────
Route::prefix('cliente')
    ->name('client.')
    ->middleware(['auth', 'role:'.Role::CLIENT])
    ->group(function () {
        Route::get('importaciones', [ClientImportController::class, 'index'])->name('imports.index');
        Route::get('importaciones/{import}', [ClientImportController::class, 'show'])->name('imports.show');
    });

// ─── Rastreo público (sin iniciar sesión) ─────────────────────────────────────
// throttle: máximo 30 consultas por minuto, para que nadie pruebe códigos al azar.
Route::get('rastreo', [TrackingController::class, 'index'])->name('tracking.index');
Route::get('rastreo/consultar', [TrackingController::class, 'show'])->middleware('throttle:30,1')->name('tracking.show');

// ─── Simulador de importación (Cliente y Operador) ───────────────────────────
// Son GET porque simular no cambia nada en la base: el resultado se puede recargar o compartir por URL.
Route::middleware(['auth', 'role:'.Role::CLIENT.','.Role::OPERATOR])->group(function () {
    Route::get('simulador', [SimulatorController::class, 'create'])->name('simulator.create');
    Route::get('simulador/calcular', [SimulatorController::class, 'calculate'])->name('simulator.calculate');
});

// ─── Arancel de solo lectura para los dropdowns en cascada (JSON) ───────────
Route::middleware('auth')->prefix('arancel')->name('tariff.')->group(function () {
    Route::get('secciones/{section}/capitulos', [TariffCatalogController::class, 'chapters'])->name('chapters');
    Route::get('capitulos/{chapter}/partidas', [TariffCatalogController::class, 'items'])->name('items');
});
