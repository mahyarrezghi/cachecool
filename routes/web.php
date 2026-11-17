<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\SiteController as AdminSiteController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\EditorController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SiteAssetController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteDomainController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\TemplateAssetController;
use App\Http\Controllers\TemplateController;
use App\Models\Site;
use Illuminate\Support\Facades\Route;

Route::get('/template-assets/{template}/{path?}', [TemplateAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('template.asset');

Route::domain(Site::appHost())->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::middleware('auth')->group(function () {
        Route::get('/dashboard', [SiteController::class, 'index'])->name('dashboard');
        Route::get('/sites', [SiteController::class, 'index'])->name('sites.index');

        Route::get('/sites/create', [SiteController::class, 'create'])->name('sites.create');
        Route::post('/sites', [SiteController::class, 'store'])->name('sites.store');

        Route::get('/sites/{site}', [SiteController::class, 'show'])->name('sites.show');
        Route::patch('/sites/{site}', [SiteController::class, 'update'])->name('sites.update');
        Route::delete('/sites/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');
        Route::post('/sites/{site}/domain/verify', [SiteDomainController::class, 'verify'])->name('sites.domain.verify');
        Route::patch('/sites/{site}/pages/publish', [SiteController::class, 'publish'])->name('sites.pages.publish');

        Route::get('/sites/{site}/editor/{page?}', [EditorController::class, 'show'])->name('sites.editor');
        Route::put('/sites/{site}/pages/{page}', [EditorController::class, 'save'])->name('sites.pages.save');
        Route::put('/sites/{site}/pages/{page}/seo', [EditorController::class, 'saveSeo'])->name('sites.pages.seo');

        Route::post('/sites/{site}/assets', [SiteAssetController::class, 'store'])->name('sites.assets.store');

        Route::get('/sites/{site}/submissions', [SubmissionController::class, 'index'])->name('sites.submissions.index');
        Route::delete('/sites/{site}/submissions/{submission}', [SubmissionController::class, 'destroy'])->name('sites.submissions.destroy');

        Route::get('/templates/{template}/preview', [TemplateController::class, 'preview'])->name('templates.preview');

        Route::get('/preview/{site}/{page}', [PreviewController::class, 'show'])->name('sites.preview');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/sites', [AdminSiteController::class, 'index'])->name('sites.index');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role');
        Route::get('/settings', [AdminSettingsController::class, 'edit'])->name('settings.edit');
        Route::patch('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/cache', [AdminSettingsController::class, 'updateCache'])->name('settings.cache.update');
        Route::post('/settings/cache/rebuild', [AdminSettingsController::class, 'rebuildCacheAll'])->name('settings.cache.rebuild');
        Route::post('/settings/cache/clear', [AdminSettingsController::class, 'clearCacheAll'])->name('settings.cache.clear');
        Route::post('/settings/cache/sites/{site}/rebuild', [AdminSettingsController::class, 'rebuildCacheSite'])->name('settings.cache.sites.rebuild');
        Route::post('/settings/cache/sites/{site}/clear', [AdminSettingsController::class, 'clearCacheSite'])->name('settings.cache.sites.clear');
        Route::post('/settings/cron/{task}/regenerate', [AdminSettingsController::class, 'regenerateCronToken'])->name('settings.cron.regenerate');
        Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/templates/refresh', [TemplateController::class, 'refresh'])->name('templates.refresh');
        Route::post('/templates/{template}/toggle', [TemplateController::class, 'toggle'])->name('templates.toggle');
    });

    require __DIR__.'/auth.php';
});
