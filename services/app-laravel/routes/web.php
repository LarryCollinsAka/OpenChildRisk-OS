<?php

/**
 * Web Routes
 * 
 * Application routing for OpenChildRisk OS.
 * Uses Inertia.js to bridge Laravel backend with React frontend.
 */

use App\Http\Controllers\Admin\ConflictProviderController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AlertDemoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MapDemoController;
use App\Http\Middleware\EnsureAlertDemoEnabled;
use App\Http\Middleware\EnsureConflictProviderAdmin;
use Illuminate\Support\Facades\Route;

// ============================================================================
// DASHBOARD ROUTE
// ============================================================================
// Main operational intelligence dashboard
// Displays real-time risk data, geospatial mapping, and alerts
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

Route::get('/map-demo', MapDemoController::class)->middleware(EnsureAlertDemoEnabled::class)->name('map-demo');

Route::prefix('alert-demo')->name('alert-demo.')->middleware(EnsureAlertDemoEnabled::class.':cameroon')->group(function () {
    Route::get('/{alertId?}', [AlertDemoController::class, 'show'])->whereUuid('alertId')->name('show');
    Route::post('/login', [AlertDemoController::class, 'login'])->middleware('throttle:10,1')->name('login');
    Route::post('/logout', [AlertDemoController::class, 'logout'])->name('logout');
    Route::post('/generate', [AlertController::class, 'generateDemo'])->name('generate');
});


// ============================================================================
// ADMIN ROUTES
// ============================================================================
// Admin panel for managing providers, configurations, and system settings
Route::middleware(EnsureConflictProviderAdmin::class)->prefix('admin')->name('admin.')->group(function () {
    // Conflict Providers
    Route::get('/conflict-providers', [ConflictProviderController::class, 'index'])
         ->name('conflict-providers.index');
    
    Route::get('/conflict-providers/{provider}/configurations', [ConflictProviderController::class, 'configurations'])
         ->name('conflict-providers.configurations');
    
    Route::post('/conflict-providers/{provider}/configurations', [ConflictProviderController::class, 'storeConfiguration'])
         ->name('conflict-providers.configurations.store');
    
    Route::put('/conflict-providers/{provider}/configurations/{configuration}', [ConflictProviderController::class, 'updateConfiguration'])
         ->name('conflict-providers.configurations.update');
    
    Route::delete('/conflict-providers/{provider}/configurations/{configuration}', [ConflictProviderController::class, 'deleteConfiguration'])
         ->name('conflict-providers.configurations.delete');
    
    Route::post('/conflict-providers/{provider}/toggle', [ConflictProviderController::class, 'toggle'])
         ->name('conflict-providers.toggle');
});
