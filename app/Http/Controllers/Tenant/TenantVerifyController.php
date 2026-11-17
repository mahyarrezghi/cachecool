<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Sites\SiteLocator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TenantVerifyController extends Controller
{
    public function show(Request $request, string $token, SiteLocator $locator): Response
    {
        $site = $locator->locate($request);

        if (! $site || ! hash_equals($site->verificationToken(), $token)) {
            abort(404);
        }

        return response($token)->header('Content-Type', 'text/plain');
    }
}
