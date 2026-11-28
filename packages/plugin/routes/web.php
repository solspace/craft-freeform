<?php

use Illuminate\Support\Facades\Route;
use Solspace\Freeform\Native\SubmitForm;

Route::get('freeform/forms/{handle}', [SubmitForm::class, 'show'])->name('freeform.native.form');
Route::post('freeform/forms/{handle}', [SubmitForm::class, 'submit'])->middleware('throttle:30,1');
