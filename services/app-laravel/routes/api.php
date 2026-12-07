<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/alerts/generate', [App\Http\Controllers\AlertController::class, 'generate'])
    ->middleware('auth:sanctum');
