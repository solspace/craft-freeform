<?php

use Illuminate\Support\Facades\Route;
use Solspace\Freeform\Native\BuilderApi;
use Solspace\Freeform\Native\BuilderScreen;
use Solspace\Freeform\Native\RequireAdministrator;

Route::prefix('freeform')->middleware(RequireAdministrator::class)->group(function (): void {
    Route::get('/', BuilderScreen::class);
    Route::get('forms/{path?}', BuilderScreen::class)->where('path', '.*');

    Route::prefix('api')->controller(BuilderApi::class)->group(function (): void {
        Route::get('forms', 'index');
        Route::get('forms/groups', 'groups');
        Route::get('forms/creation-availability', 'creationAvailability');
        Route::get('forms/modal', 'modal');
        Route::post('forms/modal', 'create');
        Route::get('forms/settings', 'settings');
        Route::get('forms/{id}/builder', 'builder')->whereNumber('id');
        Route::get('forms/{id}', 'show')->whereNumber('id');
        Route::post('forms/{id}', 'save')->whereNumber('id');
        Route::get('fields/types', 'fieldTypes');
        Route::get('fields/favorites', 'fieldFavorites');
        Route::get('fields/forms', 'fieldForms');
        Route::get('fields/types/sections', 'fieldSections');
        Route::get('fields/types/groups', 'fieldGroups');
    });
});
