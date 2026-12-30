<?php

declare(strict_types=1);

use App\Modules\Reviews\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

Route::post('/reviews', [ReviewController::class, 'store'])->middleware('auth:sanctum');
Route::get('/reviews/provider/{userId}', [ReviewController::class, 'providerReviews']);
