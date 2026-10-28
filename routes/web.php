<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'index'])->name('home');
Route::post('/chat', [ChatController::class, 'send'])->middleware('throttle:30,1')->name('chat.send');
