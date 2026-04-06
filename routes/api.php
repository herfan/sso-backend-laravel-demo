<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware('keycloak.jwt')->group(function () {
    Route::get('/shiftloaddump', [\App\Http\Controllers\ShiftLoadDumpController::class, 'index']);
});
