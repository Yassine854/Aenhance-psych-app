<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MobilePaymentController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});


Route::post('/mobile/payments/start', [MobilePaymentController::class, 'start'])
    ->name('mobile.payments.start');

Route::get('/mobile/payments/clictopay/return/{token}', [MobilePaymentController::class, 'successfulReturn'])
    ->where('token', '[A-Fa-f0-9]{64}')
    ->name('mobile.clictopay.return');

Route::get('/mobile/payments/clictopay/fail/{token}', [MobilePaymentController::class, 'failedReturn'])
    ->where('token', '[A-Fa-f0-9]{64}')
    ->name('mobile.clictopay.fail');
