<?php

use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\Activity\ActivityController;
use Webkul\Admin\Http\Controllers\NotificationInboxController;

Route::controller(ActivityController::class)->prefix('activities')->group(function () {
    Route::get('', 'index')->name('admin.activities.index');

    Route::get('get', 'get')->name('admin.activities.get');

    Route::post('create', 'store')->name('admin.activities.store');

    Route::get('edit/{id}', 'edit')->name('admin.activities.edit');

    Route::put('edit/{id}', 'update')->name('admin.activities.update');

    Route::get('download/{id}', 'download')->name('admin.activities.file_download');

    Route::delete('{id}', 'destroy')->name('admin.activities.delete');

    Route::post('mass-update', 'massUpdate')->name('admin.activities.mass_update');

    Route::post('mass-destroy', 'massDestroy')->name('admin.activities.mass_delete');
});

Route::controller(NotificationInboxController::class)->group(function () {
    Route::get('notifications', 'index')->name('admin.notifications.index');
    Route::get('notifications/activities', 'activities')->name('admin.notifications.activities');
    Route::patch('notifications/read-all', 'readAll')->name('admin.notifications.read_all');
    Route::patch('notifications/{id}/read', 'read')->name('admin.notifications.read');
    Route::get('activities/notifications', 'preview')->name('admin.activities.notifications');
    Route::put('activities/notifications/done-all', 'readAll')->name('admin.activities.notifications.done_all');
    Route::put('activities/notifications/{id}/done', 'read')->name('admin.activities.notifications.done');
});
