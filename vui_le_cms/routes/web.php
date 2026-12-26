<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClozeController;


Route::redirect('/', '/cms/login');

Route::redirect('/login', '/cms/login');


Route::get('/cloze/{id}', [ClozeController::class, 'show'])->name('cloze.show');
Route::post('/cloze/{id}/submit', [ClozeController::class, 'submit'])->name('cloze.submit');
