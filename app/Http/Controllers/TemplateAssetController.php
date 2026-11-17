<?php

namespace App\Http\Controllers;

use App\Services\Templates\TemplateRepository;

class TemplateAssetController extends Controller
{
    private const ALLOWED_EXTENSIONS = [
        'css', 'js', 'mjs', 'map', 'json', 'txt', 'xml',
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'ico', 'avif',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
        'mp4', 'webm', 'mp3', 'ogg', 'pdf',
    ];

    private const CONTENT_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'mjs' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'map' => 'application/json; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
        'xml' => 'application/xml; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'avif' => 'image/avif',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'eot' => 'application/vnd.ms-fontobject',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mp3' => 'audio/mpeg',
        'ogg' => 'audio/ogg',
        'pdf' => 'application/pdf',
    ];

    public function show(string $template, string $path = '')
    {
        $repository = app(TemplateRepository::class);

        abort_unless($repository->exists($template), 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        abort_unless(in_array($extension, self::ALLOWED_EXTENSIONS, true), 404);

        $file = $repository->assetPath($template, $path);

        abort_unless($file, 404);

        return response()->file($file, [
            'Content-Type' => self::CONTENT_TYPES[$extension] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
