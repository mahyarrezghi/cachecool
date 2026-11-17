<?php

namespace App\Providers;

use App\Models\Site;
use App\Support\Settings;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $appHost = Settings::get('app_host');

        if (! is_string($appHost) || trim($appHost) === '') {
            return;
        }

        $url = Site::urlFor(trim($appHost));

        config([
            'app.url' => $url,
            'filesystems.disks.public.url' => rtrim($url, '/').'/storage',
        ]);

        URL::forceRootUrl($url);
    }
}
