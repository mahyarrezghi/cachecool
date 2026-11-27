<?php

use App\Http\Controllers\Tenant\TenantFormController;
use App\Http\Controllers\Tenant\TenantSiteController;
use App\Http\Controllers\Tenant\TenantVerifyController;
use Illuminate\Support\Facades\Route;

Route::post('/_cc/forms', [TenantFormController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('tenant.form');

Route::get('/.well-known/cachecool/{token}', [TenantVerifyController::class, 'show'])
    ->name('tenant.verify');

Route::get('/sitemap.xml', [TenantSiteController::class, 'sitemap'])->name('tenant.sitemap');
Route::get('/sitemap-pages.xml', [TenantSiteController::class, 'sitemapPages'])->name('tenant.sitemap.pages');
Route::get('/llms.txt', [TenantSiteController::class, 'llms'])->name('tenant.llms');
Route::get('/robots.txt', [TenantSiteController::class, 'robots'])->name('tenant.robots');

Route::get('/{path?}', [TenantSiteController::class, 'page'])
    ->where('path', '.*')
    ->name('tenant.page');
