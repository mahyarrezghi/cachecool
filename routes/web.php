<?php

use App\Http\Controllers\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiscountCodeController as AdminDiscountCodeController;
use App\Http\Controllers\Admin\DomainController as AdminDomainController;
use App\Http\Controllers\Admin\DomainOrderController as AdminDomainOrderController;
use App\Http\Controllers\Admin\EmailController as AdminEmailController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\SiteController as AdminSiteController;
use App\Http\Controllers\Admin\TicketController as AdminTicketController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ContactEmailVerificationController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\EditorController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MainSiteController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SiteAssetController;
use App\Http\Controllers\SiteBriefController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteCopyController;
use App\Http\Controllers\SiteDomainController;
use App\Http\Controllers\SiteLogoController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\TemplateAssetController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TemplateSuggestionController;
use App\Http\Controllers\TicketAttachmentController;
use App\Http\Controllers\TicketController;
use App\Models\Site;
use Illuminate\Support\Facades\Route;

Route::get('/template-assets/{template}/{path?}', [TemplateAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('template.asset');

Route::domain(Site::appHost())->group(function () {
    Route::get('/', [MainSiteController::class, 'show'])->name('home');
    Route::get('/health', HealthController::class)->name('health');
    Route::get('/pricing', [BillingController::class, 'pricing'])->name('pricing');
    Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
    Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
    Route::get('/cookies', [LegalController::class, 'cookies'])->name('legal.cookies');
    Route::get('/sites/{site}/contact-email/verify', [ContactEmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('sites.contact-email.verify');

    Route::middleware('auth')->group(function () {
        Route::get('/dashboard', [SiteController::class, 'index'])->name('dashboard');
        Route::get('/sites', [SiteController::class, 'index'])->name('sites.index');

        Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
        Route::get('/billing/details', [BillingController::class, 'editDetails'])->name('billing.details.edit');
        Route::patch('/billing/details', [BillingController::class, 'updateDetails'])->name('billing.details.update');
        Route::get('/billing/checkout/{invoice}', [BillingController::class, 'checkout'])->name('billing.checkout.show');
        Route::get('/billing/checkout/{invoice}/pay/{method}', [BillingController::class, 'gateway'])->name('billing.gateway');
        Route::get('/billing/sandbox/{invoice}', [BillingController::class, 'sandbox'])->name('billing.sandbox.show');
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('/billing/plans/{plan}', [BillingController::class, 'subscribe'])->name('billing.subscribe');
            Route::post('/billing/checkout/{invoice}', [BillingController::class, 'startCheckout'])->name('billing.checkout.start');
            Route::post('/billing/checkout/{invoice}/discount', [BillingController::class, 'applyDiscount'])->name('billing.checkout.discount.apply');
            Route::delete('/billing/checkout/{invoice}/discount', [BillingController::class, 'removeDiscount'])->name('billing.checkout.discount.remove');
            Route::post('/billing/checkout/{invoice}/pay/{method}', [BillingController::class, 'gatewayUrl'])->name('billing.gateway.url');
            Route::post('/billing/sandbox/{invoice}', [BillingController::class, 'sandboxPay'])->name('billing.sandbox.pay');
            Route::post('/billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
            Route::post('/billing/resume', [BillingController::class, 'resume'])->name('billing.resume');
        });
        Route::get('/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoices.show');

        Route::get('/sites/create', [SiteController::class, 'create'])->name('sites.create');
        Route::middleware('throttle:10,1')->post('/sites/templates/suggest', [TemplateSuggestionController::class, 'store'])
            ->name('sites.templates.suggest');
        Route::post('/sites', [SiteController::class, 'store'])->name('sites.store');

        Route::get('/sites/{site}', [SiteController::class, 'show'])->name('sites.show');
        Route::patch('/sites/{site}', [SiteController::class, 'update'])->name('sites.update');
        Route::patch('/sites/{site}/cookie-consent', [SiteController::class, 'updateCookieConsent'])->name('sites.cookie.update');
        Route::patch('/sites/{site}/custom-code', [SiteController::class, 'updateCustomCode'])->name('sites.custom-code.update');
        Route::patch('/sites/{site}/seo', [SiteController::class, 'updateSeo'])->name('sites.seo.update');
        Route::post('/sites/{site}/contact-email/resend', [SiteController::class, 'resendContactEmailVerification'])
            ->middleware('throttle:6,1')
            ->name('sites.contact-email.resend');
        Route::delete('/sites/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');
        Route::middleware('throttle:10,1')->post('/sites/{site}/domain/verify', [SiteDomainController::class, 'verify'])->name('sites.domain.verify');
        Route::middleware('throttle:10,1')->delete('/sites/{site}/domain', [SiteDomainController::class, 'destroy'])->name('sites.domain.destroy');
        Route::middleware('throttle:20,1')->get('/sites/{site}/domains/buy', [SiteDomainController::class, 'buySearch'])->name('sites.domains.buy.search');
        Route::middleware('throttle:10,1')->post('/sites/{site}/domains/buy', [SiteDomainController::class, 'buy'])->name('sites.domains.buy');
        Route::post('/sites/{site}/duplicate', [SiteController::class, 'duplicate'])->name('sites.duplicate');
        Route::get('/sites/{site}/template', [SiteController::class, 'editTemplate'])->name('sites.template.edit');
        Route::post('/sites/{site}/template', [SiteController::class, 'updateTemplate'])->name('sites.template.update');
        Route::patch('/sites/{site}/pages/publish', [SiteController::class, 'publish'])->name('sites.pages.publish');
        Route::patch('/sites/{site}/pages/{page}', [SiteController::class, 'updatePage'])->name('sites.pages.update');
        Route::post('/sites/{site}/pages/{page}/duplicate', [SiteController::class, 'duplicatePage'])->name('sites.pages.duplicate');
        Route::delete('/sites/{site}/pages/{page}', [SiteController::class, 'destroyPage'])->name('sites.pages.destroy');

        Route::get('/sites/{site}/brief', [SiteBriefController::class, 'edit'])->name('sites.brief.edit');
        Route::put('/sites/{site}/brief', [SiteBriefController::class, 'update'])->name('sites.brief.update');
        Route::get('/sites/{site}/copy', [SiteCopyController::class, 'show'])->name('sites.copy.show');
        Route::post('/sites/{site}/copy', [SiteCopyController::class, 'generate'])
            ->middleware('throttle:5,1')
            ->name('sites.copy.generate');
        Route::get('/sites/{site}/copy/status', [SiteCopyController::class, 'status'])->name('sites.copy.status');
        Route::post('/sites/{site}/copy/undo', [SiteCopyController::class, 'undo'])
            ->middleware('throttle:10,1')
            ->name('sites.copy.undo');

        Route::get('/sites/{site}/editor/{page?}', [EditorController::class, 'show'])->name('sites.editor');
        Route::put('/sites/{site}/pages/{page}', [EditorController::class, 'save'])->name('sites.pages.save');
        Route::put('/sites/{site}/pages/{page}/seo', [EditorController::class, 'saveSeo'])->name('sites.pages.seo');

        Route::post('/sites/{site}/assets', [SiteAssetController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('sites.assets.store');

        Route::patch('/sites/{site}/logo', [SiteLogoController::class, 'update'])
            ->middleware('throttle:30,1')
            ->name('sites.logo.update');

        Route::get('/sites/{site}/submissions', [SubmissionController::class, 'index'])->name('sites.submissions.index');
        Route::delete('/sites/{site}/submissions', [SubmissionController::class, 'destroyAll'])->name('sites.submissions.destroy-all');
        Route::patch('/sites/{site}/submissions/{submission}', [SubmissionController::class, 'spam'])->name('sites.submissions.spam');
        Route::delete('/sites/{site}/submissions/{submission}', [SubmissionController::class, 'destroy'])->name('sites.submissions.destroy');

        Route::get('/support', [TicketController::class, 'index'])->name('support.index');
        Route::get('/support/create', [TicketController::class, 'create'])->name('support.create');
        Route::middleware('throttle:10,1')->post('/support', [TicketController::class, 'store'])->name('support.store');
        Route::get('/support/{ticket}', [TicketController::class, 'show'])->name('support.show');
        Route::middleware('throttle:20,1')->post('/support/{ticket}/replies', [TicketController::class, 'reply'])->name('support.reply');
        Route::post('/support/{ticket}/close', [TicketController::class, 'close'])->name('support.close');
        Route::get('/tickets/attachments/{attachment}', [TicketAttachmentController::class, 'show'])->name('tickets.attachments.show');

        Route::get('/templates/{template}/preview', [TemplateController::class, 'preview'])->name('templates.preview');

        Route::get('/preview/{site}/{page}', [PreviewController::class, 'show'])->name('sites.preview');

        Route::get('/terms/accept', [LegalController::class, 'accept'])->name('terms.accept');
        Route::post('/terms/accept', [LegalController::class, 'store'])->name('terms.accept.store');

        Route::get('/profile/export', DataExportController::class)
            ->middleware('throttle:2,1')
            ->name('profile.export');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/sites', [AdminSiteController::class, 'index'])->name('sites.index');
        Route::get('/activity', [AdminActivityController::class, 'index'])->name('activity.index');
        Route::get('/domains', [AdminDomainController::class, 'index'])->name('domains.index');
        Route::get('/domain-orders', [AdminDomainOrderController::class, 'index'])->name('domain-orders.index');
        Route::post('/domain-orders/{order}/complete', [AdminDomainOrderController::class, 'complete'])->name('domain-orders.complete');
        Route::post('/domain-orders/{order}/cancel', [AdminDomainOrderController::class, 'cancel'])->name('domain-orders.cancel');
        Route::post('/domains/{site}/retry', [AdminDomainController::class, 'retry'])->name('domains.retry');
        Route::post('/domains/{site}/alias', [AdminDomainController::class, 'markAlias'])->name('domains.alias');
        Route::post('/domains/{site}/activate', [AdminDomainController::class, 'activate'])->name('domains.activate');
        Route::post('/domains/{site}/remove', [AdminDomainController::class, 'remove'])->name('domains.remove');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role');
        Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/reactivate', [AdminUserController::class, 'reactivate'])->name('users.reactivate');
        Route::post('/users/{user}/reset-password', [AdminUserController::class, 'sendPasswordReset'])
            ->middleware('throttle:10,1')
            ->name('users.password-reset');
        Route::post('/users/{user}/verify-email', [AdminUserController::class, 'resendVerification'])
            ->middleware('throttle:10,1')
            ->name('users.verify-email');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::get('/settings', [AdminSettingsController::class, 'edit'])->name('settings.edit');
        Route::patch('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/cache', [AdminSettingsController::class, 'updateCache'])->name('settings.cache.update');
        Route::post('/settings/cache/rebuild', [AdminSettingsController::class, 'rebuildCacheAll'])->name('settings.cache.rebuild');
        Route::post('/settings/cache/clear', [AdminSettingsController::class, 'clearCacheAll'])->name('settings.cache.clear');
        Route::post('/settings/cache/sites/{site}/rebuild', [AdminSettingsController::class, 'rebuildCacheSite'])->name('settings.cache.sites.rebuild');
        Route::post('/settings/cache/sites/{site}/clear', [AdminSettingsController::class, 'clearCacheSite'])->name('settings.cache.sites.clear');
        Route::post('/settings/cron/{task}/regenerate', [AdminSettingsController::class, 'regenerateCronToken'])->name('settings.cron.regenerate');
        Route::patch('/settings/billing', [AdminSettingsController::class, 'updateBilling'])->name('settings.billing.update');
        Route::patch('/settings/platform', [AdminSettingsController::class, 'updatePlatform'])->name('settings.platform.update');
        Route::patch('/settings/domains', [AdminSettingsController::class, 'updateDomains'])->name('settings.domains.update');
        Route::patch('/settings/payments', [AdminSettingsController::class, 'updatePaymentMethods'])->name('settings.payments.update');
        Route::patch('/settings/branding', [AdminSettingsController::class, 'updateBranding'])->name('settings.branding.update');
        Route::patch('/settings/main-site', [AdminSettingsController::class, 'updateMainSite'])->name('settings.main-site.update');
        Route::patch('/settings/support', [AdminSettingsController::class, 'updateSupport'])->name('settings.support.update');
        Route::patch('/settings/legal', [AdminSettingsController::class, 'updateLegal'])->name('settings.legal.update');
        Route::patch('/settings/ai', [AdminSettingsController::class, 'updateAi'])->name('settings.ai.update');
        Route::get('/plans', [AdminPlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [AdminPlanController::class, 'create'])->name('plans.create');
        Route::post('/plans', [AdminPlanController::class, 'store'])->name('plans.store');
        Route::get('/plans/{plan}/edit', [AdminPlanController::class, 'edit'])->name('plans.edit');
        Route::patch('/plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');
        Route::delete('/plans/{plan}', [AdminPlanController::class, 'destroy'])->name('plans.destroy');
        Route::get('/discounts', [AdminDiscountCodeController::class, 'index'])->name('discounts.index');
        Route::get('/discounts/create', [AdminDiscountCodeController::class, 'create'])->name('discounts.create');
        Route::post('/discounts', [AdminDiscountCodeController::class, 'store'])->name('discounts.store');
        Route::get('/discounts/{discount}/edit', [AdminDiscountCodeController::class, 'edit'])->name('discounts.edit');
        Route::patch('/discounts/{discount}', [AdminDiscountCodeController::class, 'update'])->name('discounts.update');
        Route::delete('/discounts/{discount}', [AdminDiscountCodeController::class, 'destroy'])->name('discounts.destroy');
        Route::get('/billing', [AdminBillingController::class, 'index'])->name('billing.index');
        Route::post('/billing/payments', [AdminBillingController::class, 'recordPayment'])->name('billing.payments.store');
        Route::post('/billing/invoices/{invoice}/paid', [AdminBillingController::class, 'markPaid'])->name('billing.invoices.paid');
        Route::post('/billing/invoices/{invoice}/void', [AdminBillingController::class, 'void'])->name('billing.invoices.void');
        Route::post('/billing/subscriptions/{user}/cancel', [AdminBillingController::class, 'cancel'])->name('billing.subscriptions.cancel');
        Route::post('/billing/subscriptions/{user}/resume', [AdminBillingController::class, 'resume'])->name('billing.subscriptions.resume');
        Route::post('/billing/subscriptions/{user}/downgrade', [AdminBillingController::class, 'downgrade'])->name('billing.subscriptions.downgrade');
        Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/templates/refresh', [TemplateController::class, 'refresh'])->name('templates.refresh');
        Route::post('/templates/{template}/toggle', [TemplateController::class, 'toggle'])->name('templates.toggle');

        Route::get('/emails', [AdminEmailController::class, 'index'])->name('emails.index');
        Route::patch('/emails/{template}', [AdminEmailController::class, 'update'])->name('emails.update');
        Route::post('/emails/{template}/reset', [AdminEmailController::class, 'reset'])->name('emails.reset');
        Route::match(['get', 'post'], '/emails/{template}/preview', [AdminEmailController::class, 'preview'])->name('emails.preview');
        Route::post('/emails/{template}/test', [AdminEmailController::class, 'test'])->name('emails.test');

        Route::get('/tickets', [AdminTicketController::class, 'index'])->name('tickets.index');
        Route::post('/tickets/bulk', [AdminTicketController::class, 'bulk'])->name('tickets.bulk');
        Route::get('/tickets/{ticket}', [AdminTicketController::class, 'show'])->name('tickets.show');
        Route::middleware('throttle:20,1')->post('/tickets/{ticket}/replies', [AdminTicketController::class, 'reply'])->name('tickets.reply');
        Route::patch('/tickets/{ticket}/status', [AdminTicketController::class, 'status'])->name('tickets.status');
        Route::delete('/tickets/{ticket}', [AdminTicketController::class, 'destroy'])->name('tickets.destroy');
    });

    require __DIR__.'/auth.php';
});
