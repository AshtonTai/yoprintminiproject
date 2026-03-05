<?php

use App\Http\Controllers\FileUploadController;
use Illuminate\Support\Facades\Route;

Route::post('/uploads', [FileUploadController::class, 'upload']);
Route::get('/uploads', [FileUploadController::class, 'index']);
Route::get('/uploads/{id}', [FileUploadController::class, 'show']);
