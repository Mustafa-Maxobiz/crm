<?php

use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\JobApplicationController;
use Webkul\Admin\Http\Controllers\JobTeamPerformanceController;
use Webkul\Admin\Http\Controllers\DeveloperJobActivityController;
use Webkul\Admin\Http\Controllers\NotificationInboxController;

Route::prefix('job-applications/team-performance')->controller(JobTeamPerformanceController::class)->group(function () {
    Route::get('', 'index')->name('admin.job_applications.team_performance.index');
    Route::get('{memberId}', 'show')->whereNumber('memberId')->name('admin.job_applications.team_performance.show');
});

Route::prefix('job-applications')->controller(JobApplicationController::class)->group(function () {
    Route::get('dashboard', 'dashboard')->name('admin.job_applications.dashboard');
    Route::get('calendar', 'calendar')->name('admin.job_applications.calendar');
    Route::get('', 'index')->name('admin.job_applications.index');
    Route::get('create', 'create')->name('admin.job_applications.create');
    Route::patch('default-developer', 'updateDefaultDeveloper')->name('admin.job_applications.default_developer.update');
    Route::post('job-sources', 'storeJobSource')->name('admin.job_applications.job_sources.store');
    Route::post('', 'store')->name('admin.job_applications.store');
    Route::get('{id}', 'show')->whereNumber('id')->name('admin.job_applications.show');
    Route::get('{id}/edit', 'edit')->whereNumber('id')->name('admin.job_applications.edit');
    Route::put('{id}', 'update')->whereNumber('id')->name('admin.job_applications.update');
    Route::post('{id}/transition', 'transition')->whereNumber('id')->name('admin.job_applications.transition');
    Route::post('{id}/follow-ups/{followUpId}/complete', 'completeFollowUp')->whereNumber('id')->whereNumber('followUpId')->name('admin.job_applications.follow_ups.complete');
});

Route::prefix('job-applications/{applicationId}/developer-activities')->controller(DeveloperJobActivityController::class)->whereNumber('applicationId')->group(function () {
    Route::post('', 'store')->name('admin.job_applications.developer_activities.store');
    Route::put('{activityId}', 'update')->whereNumber('activityId')->name('admin.job_applications.developer_activities.update');
    Route::delete('{activityId}', 'cancel')->whereNumber('activityId')->name('admin.job_applications.developer_activities.cancel');
});

Route::prefix('developer')->controller(DeveloperJobActivityController::class)->group(function () {
    Route::get('', 'dashboard')->name('admin.developer.dashboard');
    Route::get('activities', 'activities')->name('admin.developer.activities.index');
    Route::get('applications/{id}', 'application')->whereNumber('id')->name('admin.developer.applications.show');
    Route::get('work', 'work')->name('admin.developer.work');
    Route::get('calendar', 'calendar')->name('admin.developer.calendar');
    Route::get('notifications', [NotificationInboxController::class, 'index'])->name('admin.developer.notifications.index');
    Route::patch('notifications/read-all', 'markAllNotificationsRead')->name('admin.developer.notifications.read_all');
    Route::patch('notifications/{id}/read', 'markNotificationRead')->whereNumber('id')->name('admin.developer.notifications.read');
    Route::get('activities/{id}', 'show')->whereNumber('id')->name('admin.developer.activities.show');
    Route::put('activities/{id}/start', 'start')->whereNumber('id')->name('admin.developer.activities.start');
    Route::put('activities/{id}/complete', 'complete')->whereNumber('id')->name('admin.developer.activities.complete');
});
