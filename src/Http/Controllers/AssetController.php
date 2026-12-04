<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves an image next to the articles. Only files inside the folder of the
 * source, only images, and never as something a browser would run.
 */
class AssetController
{
    protected const TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
    ];

    public function __invoke(string $path): BinaryFileResponse
    {
        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
        $source = $plugin->getSource();

        abort_unless($source instanceof InspectableSource, 404);

        $file = $source->assetPath($path);
        $type = $file === null ? null : (self::TYPES[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null);

        abort_if($file === null || $type === null, 404);

        return response()->file($file, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
