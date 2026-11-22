<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Sites\SiteAssets;
use App\Services\Sites\UserStorage;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class SiteAssetController extends Controller
{
    public function store(Request $request, Site $site, SiteAssets $assets, UserStorage $storage): JsonResponse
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
        $file = $request->file('file');

        $url = Cache::lock('user-storage:'.$owner->id, 10)->block(5, function () use ($owner, $site, $file, $request, $assets, $storage) {
            if (! $storage->canStoreSiteFile($owner, (int) $file->getSize())) {
                throw ValidationException::withMessages([
                    'file' => 'This account has reached its website storage limit. Delete unused images to upload more.',
                ]);
            }

            return $assets->store($site, $file, $request->input('prefix', 'img'));
        });

        return response()->json(['url' => $url]);
    }
}
