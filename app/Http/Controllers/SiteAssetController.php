<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Sites\UserStorage;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteAssetController extends Controller
{
    public function store(Request $request, Site $site, UserStorage $storage): JsonResponse
    {
        $this->authorize('update', $site);

        $request->validate([
            'file' => [
                'required', 'file', 'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'dimensions:max_width=8000,max_height=8000',
                'max:'.(int) (Settings::get('max_upload_kb') ?? config('sites.max_upload_kb', 5120)),
            ],
            'prefix' => ['nullable', 'string', 'max:40'],
        ]);

        $owner = $site->user ?? $request->user();

        $url = $storage->storeSiteFile($owner, $site, $request->file('file'), $request->input('prefix', 'img'));

        return response()->json(['url' => $url]);
    }
}
