<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Sites\SiteAssets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SiteAssetController extends Controller
{
    public function store(Request $request, Site $site, SiteAssets $assets): JsonResponse
    {
        $this->authorize('update', $site);

        $request->validate([
            'file' => [
                'required', 'file', 'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'max:'.config('sites.max_upload_kb', 5120),
            ],
            'prefix' => ['nullable', 'string', 'max:40'],
        ]);

        $limit = (int) config('sites.upload_quota_bytes');

        if ($assets->bytesFor($site) + $request->file('file')->getSize() > $limit) {
            throw ValidationException::withMessages([
                'file' => 'This website has reached its image storage limit. Delete unused images to upload more.',
            ]);
        }

        $url = $assets->store($site, $request->file('file'), $request->input('prefix', 'img'));

        return response()->json(['url' => $url]);
    }
}
