<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Sites\SiteAssets;
use App\Services\Sites\UserStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class SiteLogoController extends Controller
{
    public function update(Request $request, Site $site, SiteAssets $assets, UserStorage $storage): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate([
            'target' => ['nullable', 'string', 'in:header,footer'],
            'file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:2048'],
            'remove' => ['nullable', 'boolean'],
        ]);

        $target = $data['target'] ?? 'header';
        $key = $target === 'footer' ? 'footer_logo' : 'logo';
        $settings = $site->settings ?? [];
        $file = $request->file('file');
        $removing = $request->boolean('remove');

        if (! $file && ! $removing) {
            throw ValidationException::withMessages(['file' => 'Choose an image to upload.']);
        }

        if ($removing) {
            unset($settings[$key]);
        } else {
            $owner = $site->user ?? $request->user();
            $prefix = $target === 'footer' ? 'footer-logo' : 'logo';

            $path = Cache::lock('user-storage:'.$owner->id, 10)->block(5, function () use ($owner, $site, $file, $assets, $storage, $prefix) {
                if (! $storage->canStoreSiteFile($owner, (int) $file->getSize())) {
                    return null;
                }

                return $assets->store($site, $file, $prefix);
            });

            if ($path === null) {
                throw ValidationException::withMessages([
                    'file' => 'This account has reached its website storage limit. Delete unused images to upload more.',
                ]);
            }

            $settings[$key] = $path;
        }

        $site->settings = $settings;
        $site->save();

        $url = $settings[$key] ?? null;

        if ($request->expectsJson()) {
            return response()->json(['url' => $url, 'target' => $target]);
        }

        return back()->with('status', $url ? ucfirst($target).' logo saved.' : ucfirst($target).' logo removed.');
    }
}
