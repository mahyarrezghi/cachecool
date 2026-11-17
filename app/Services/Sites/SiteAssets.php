<?php

namespace App\Services\Sites;

use App\Models\Site;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SiteAssets
{
    public function store(Site $site, UploadedFile $file, string $prefix = 'img'): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if (! in_array($extension, $allowed, true)) {
            $extension = 'jpg';
        }

        $name = Str::slug($prefix).'-'.Str::lower(Str::random(16)).'.'.$extension;
        $path = $file->storeAs('sites/'.$site->id, $name, 'public');

        return Storage::disk('public')->url($path);
    }

    public function deleteAll(Site $site): void
    {
        Storage::disk('public')->deleteDirectory('sites/'.$site->id);
    }
}
