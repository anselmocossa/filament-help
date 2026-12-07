<?php

namespace Filament\Help\Commands;

use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Support\Manifest;
use Filament\Help\Support\Screens;
use Filament\Panel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CheckCommand extends Command
{
    protected $signature = 'help:check {--panel= : Only this panel}';

    protected $description = 'Check the help files against the screens and components of the panel';

    public function handle(): int
    {
        $panels = collect(filament()->getPanels())
            ->filter(fn (Panel $panel): bool => $panel->hasPlugin(FilamentHelpPlugin::ID))
            ->when($this->option('panel'), fn ($panels, string $id) => $panels->filter(fn (Panel $panel): bool => $panel->getId() === $id));

        if ($panels->isEmpty()) {
            $this->components->error('No panel with FilamentHelpPlugin'.($this->option('panel') ? " named [{$this->option('panel')}]." : '.'));

            return self::FAILURE;
        }

        $errors = 0;

        foreach ($panels as $panel) {
            $errors += $this->checkPanel($panel);
        }

        $errors === 0
            ? $this->components->info('Help is consistent with the application.')
            : $this->components->error("{$errors} error(s) found.");

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    protected function checkPanel(Panel $panel): int
    {
        /** @var FilamentHelpPlugin $plugin */
        $plugin = $panel->getPlugin(FilamentHelpPlugin::ID);
        $source = $plugin->getSource();

        $this->components->twoColumnDetail("<fg=cyan>Panel {$panel->getId()}</>", $plugin->getProduct());

        if (! $source instanceof InspectableSource) {
            $this->components->warn('The source of this panel cannot be inspected; skipped.');

            return 0;
        }

        $screens = Screens::all($panel, $plugin->getProduct());
        $manifest = app(Manifest::class)->read();
        $tags = array_keys($manifest['tags']);
        // The topbar items are tagged in the browser, so they never reach the manifest.
        $known = [...$tags, ...Screens::topbarTags($plugin->getProduct())];
        // `*` (help for every screen) is a screen like any other here.
        $valid = [...$screens, Screens::EVERY];
        $errors = [];
        $warnings = [];

        foreach ($source->errors() as $error) {
            $errors[] = "{$error['file']}: {$error['message']}";
        }

        foreach ($source->articles() as $article) {
            foreach ($article->screens as $screen) {
                if (! in_array($screen, $valid, true)) {
                    $errors[] = "{$article->path}: the screen [{$screen}] does not exist.";
                }
            }
        }

        foreach ($source->tours() as $tour) {
            if (! in_array($tour->screen, $valid, true)) {
                $errors[] = "{$tour->path}: the screen [{$tour->screen}] does not exist.";
            }
        }

        $disk = Storage::disk($plugin->getVideoDisk());

        foreach ($source->lessons() as $lesson) {
            foreach ($lesson->screens as $screen) {
                if (! in_array($screen, $screens, true)) {
                    $errors[] = "{$lesson->path}: the screen [{$screen}] does not exist.";
                }
            }

            try {
                $exists = $disk->exists((string) $lesson->video);
            } catch (Throwable $e) {
                $exists = false;
            }

            if (! $exists) {
                $warnings[] = "{$lesson->path}: the video [{$lesson->video}] is missing on the disk [{$plugin->getVideoDisk()}].";
            }
        }

        foreach ($source->duplicates() as $tag => $files) {
            $errors[] = "The tag [{$tag}] has text in more than one file: ".implode(', ', $files).'.';
        }

        if ($tags === []) {
            $warnings[] = 'There is no manifest of components yet: open the pages of the panel so the tags are recorded, then run again.';
        } else {
            foreach ($source->articles() as $article) {
                foreach (array_keys($article->hotspots) as $tag) {
                    if (! in_array($tag, $known, true)) {
                        $warnings[] = "{$article->path}: the hotspot [{$tag}] is not in the manifest.";
                    }
                }
            }

            foreach ($source->tours() as $tour) {
                foreach ($tour->steps as $step) {
                    if (! in_array($step['target'], $known, true)) {
                        $warnings[] = "{$tour->path}: the target [{$step['target']}] is not in the manifest.";
                    }
                }
            }
        }

        $covered = [];

        foreach ($source->articles() as $article) {
            array_push($covered, ...$article->screens);
        }

        foreach ($source->tours() as $tour) {
            $covered[] = $tour->screen;
        }

        foreach ($source->lessons() as $lesson) {
            array_push($covered, ...$lesson->screens);
        }

        // An article for every screen leaves no screen without help.
        foreach (in_array(Screens::EVERY, $covered, true) ? [] : $screens as $screen) {
            if (! in_array($screen, $covered, true)) {
                $warnings[] = "The screen [{$screen}] has no help.";
            }
        }

        foreach ($errors as $message) {
            $this->components->error($message);
        }

        foreach ($warnings as $message) {
            $this->components->warn($message);
        }

        $this->line(sprintf('  %d screen(s), %d article(s), %d lesson(s), %d tour(s), %d error(s), %d warning(s).', count($screens), $source->articles()->count(), $source->lessons()->count(), $source->tours()->count(), count($errors), count($warnings)));

        return count($errors);
    }
}
