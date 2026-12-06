<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Support\SafePath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Serves the video of a lesson from the video disk, on a temporary signed URL (the route has the
 * `signed:relative` middleware). The file comes from the index of the source, never from the
 * request, and its path is confined to the disk: no `..`, no absolute path.
 */
class VideoController
{
    protected const TYPES = [
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        'webm' => 'video/webm',
        'ogv' => 'video/ogg',
        'mov' => 'video/quicktime',
    ];

    public function __invoke(Request $request, string $path): Response
    {
        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
        $source = $plugin->getSource();

        abort_unless($source instanceof InspectableSource, 404);

        $lesson = $source->lesson($path);
        $poster = $request->boolean('poster');
        $video = $poster ? $lesson?->posterPath() : ($lesson?->video === null ? null : SafePath::clean($lesson->video));
        $type = $poster ? 'image/jpeg' : (self::TYPES[strtolower(pathinfo($video ?? '', PATHINFO_EXTENSION))] ?? null);

        abort_if($video === null || $type === null, 404);

        $disk = Storage::disk($plugin->getVideoDisk());

        abort_unless($disk->exists($video), 404);

        // A disk that can sign its own URLs (S3, a CDN) does the work.
        if (method_exists($disk, 'providesTemporaryUrls') && $disk->providesTemporaryUrls()) {
            return redirect()->away($disk->temporaryUrl($video, now()->addMinutes(5)));
        }

        $headers = [
            'Content-Type' => $type,
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ];

        // A local disk: BinaryFileResponse answers the Range header (206).
        try {
            return response()->file($disk->path($video), $headers);
        } catch (Throwable) {
            // Another driver: pass the stream through (no ranges).
        }

        $stream = $disk->readStream($video);

        abort_if($stream === null, 404);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers + ['Content-Length' => (string) $disk->size($video)]);
    }
}
