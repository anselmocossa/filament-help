<?php

namespace Filament\Help\Commands;

use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Filament\Panel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;
use ZipArchive;

/**
 * Brings the help of each panel from the help site (`->syncFrom()`): downloads a zip of the `.md` files
 * and their images and swaps the folder of the LocalSource in one move, so the panel never reads a
 * half-written folder. The index of the source rebuilds by itself on the next request.
 */
class SyncCommand extends Command
{
    /** What may come in the zip: articles, folder order and images. */
    public const EXTENSIONS = ['md', 'json', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];

    protected $signature = 'help:sync {--panel= : Only this panel}';

    protected $description = 'Download the help files of each panel from its help site';

    public function handle(): int
    {
        $panels = collect(filament()->getPanels())
            ->filter(fn (Panel $panel): bool => $panel->hasPlugin(FilamentHelpPlugin::ID))
            ->when($this->option('panel'), fn ($panels, string $id) => $panels->filter(fn (Panel $panel): bool => $panel->getId() === $id));

        $failed = 0;
        $synced = 0;

        foreach ($panels as $panel) {
            /** @var FilamentHelpPlugin $plugin */
            $plugin = $panel->getPlugin(FilamentHelpPlugin::ID);

            // The panel's help, and the API's own help when it has one (`apiSource()` + `apiSyncFrom()`).
            $targets = [
                "Panel {$panel->getId()}" => [$plugin->getSyncUrl(), $plugin->getSyncToken(), $plugin->getSource()],
                "Panel {$panel->getId()} (API)" => [$plugin->getApiSyncUrl(), $plugin->getApiSyncToken(), $plugin->getApiSource()],
            ];

            foreach ($targets as $label => [$url, $token, $source]) {
                if ($url === null || ! $source instanceof LocalSource) {
                    continue;
                }

                try {
                    $count = $this->sync($url, $token, $source->getPath());
                    $this->components->twoColumnDetail($label, "{$count} files");
                    $synced++;
                } catch (Throwable $e) {
                    $this->components->error("{$label}: {$e->getMessage()}");
                    $failed++;
                }
            }
        }

        if ($synced === 0 && $failed === 0) {
            $this->components->warn('No panel with syncFrom() (or apiSyncFrom()) and a LocalSource.');
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    protected function sync(string $url, ?string $token, string $path): int
    {
        $request = Http::timeout(60)->accept('application/zip');

        if ($token !== null) {
            $request = $request->withToken($token);
        }

        $response = $request->get($url)->throw();

        $parent = dirname($path);
        File::ensureDirectoryExists($parent);

        $zipFile = tempnam($parent, 'help-zip-');
        file_put_contents($zipFile, $response->body());

        $fresh = $path.'.new';
        $old = $path.'.old';
        File::deleteDirectory($fresh);
        File::deleteDirectory($old);

        try {
            $count = $this->unpack($zipFile, $fresh);
        } catch (Throwable $e) {
            File::deleteDirectory($fresh);

            throw $e;
        } finally {
            @unlink($zipFile);
        }

        if ($count === 0) {
            File::deleteDirectory($fresh);

            throw new \RuntimeException('The help site sent no articles; the current folder is kept.');
        }

        if (is_dir($path)) {
            rename($path, $old);
        }

        rename($fresh, $path);
        File::deleteDirectory($old);

        return $count;
    }

    /**
     * Unpacks only safe paths (no `..`, no absolute paths) with the allowed extensions.
     */
    protected function unpack(string $zipFile, string $target): int
    {
        $zip = new ZipArchive;

        if ($zip->open($zipFile) !== true) {
            throw new \RuntimeException('The help site did not send a valid zip.');
        }

        $count = 0;

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));

                if (str_ends_with($name, '/') || ! self::safe($name)) {
                    continue;
                }

                $stream = $zip->getStream($name);

                if ($stream === false) {
                    continue;
                }

                $destination = $target.'/'.$name;
                File::ensureDirectoryExists(dirname($destination));
                file_put_contents($destination, $stream);
                fclose($stream);
                $count++;
            }
        } finally {
            $zip->close();
        }

        return $count;
    }

    public static function safe(string $name): bool
    {
        if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.?(/|$)#', $name) === 1 || str_contains($name, ':')) {
            return false;
        }

        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }
}
