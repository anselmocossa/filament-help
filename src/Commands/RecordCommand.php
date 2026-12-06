<?php

namespace Filament\Help\Commands;

use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Frontmatter;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Recorder;
use Filament\Help\Support\RecordPlan;
use Filament\Panel;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records the video of lessons from the `record:` steps in their .md: a headless browser signs in,
 * plays the steps on the running app and the screen is saved to the video disk. The `duration` of
 * the lesson is written back to its .md.
 */
class RecordCommand extends Command
{
    protected $signature = 'help:record
        {lessons?* : Lesson paths, like lessons/customers/create-customer.md}
        {--all : Every lesson that has a record: list}
        {--panel= : The panel, when more than one uses the plugin}
        {--user= : Email or id of the account that records (a test account)}
        {--url= : Address of the running app; default APP_URL}
        {--node=node : The node binary}
        {--ffmpeg=ffmpeg : The ffmpeg binary}
        {--chromium= : A Chromium to use instead of the one Playwright downloads}
        {--voice= : Shell command that says the sentence (the text placeholder) into a sound file (the out placeholder), for the say: sentences; default FILAMENT_HELP_VOICE}';

    protected $description = 'Record lesson videos from the record: steps of their .md files';

    public function handle(Recorder $recorder): int
    {
        if (app()->isProduction()) {
            $this->components->error('help:record does not run in production: record on a local or QA copy of the app.');

            return self::FAILURE;
        }

        $panel = $this->panel();

        if ($panel === null) {
            return self::FAILURE;
        }

        /** @var FilamentHelpPlugin $plugin */
        $plugin = $panel->getPlugin(FilamentHelpPlugin::ID);
        $source = $plugin->getSource();

        if (! $source instanceof LocalSource) {
            $this->components->error('help:record needs a LocalSource: it writes the duration back to the .md files.');

            return self::FAILURE;
        }

        $user = $this->user();

        if ($user === null) {
            return self::FAILURE;
        }

        $lessons = $this->lessons($source);

        if ($lessons->isEmpty()) {
            $this->components->error('No lesson to record. Name the lessons or use --all (lessons with a record: list).');

            return self::FAILURE;
        }

        $recorder->using($this->option('node'), $this->option('ffmpeg'), $this->option('chromium'), $this->option('voice') ?: (getenv('FILAMENT_HELP_VOICE') ?: null));
        $base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $panelUrl = $base.'/'.ltrim($panel->getPath(), '/');
        $failures = 0;

        foreach ($lessons as $lesson) {
            try {
                $file = rtrim($source->getPath(), '/').'/'.$lesson->path;
                $raw = (string) file_get_contents($file);
                [$meta] = Frontmatter::parse($raw);
                $plan = RecordPlan::fromHeader($meta['record'] ?? null);

                if (blank($lesson->video)) {
                    throw new \InvalidArgumentException('The lesson has no `video:` path to save to.');
                }

                $session = $plan->usesLoginForm()
                    ? $this->formLogin()
                    : ['login' => $this->loginUrl($panel, $base, $user)];
                $result = null;

                $this->components->task("Recording {$lesson->path}", function () use ($recorder, $plan, $panelUrl, $session, &$result): void {
                    $result = $recorder->record($session + [
                        'base' => $panelUrl,
                        'steps' => $plan->steps,
                    ]);
                });

                $stream = fopen($result['file'], 'r');
                Storage::disk($plugin->getVideoDisk())->put($lesson->video, $stream);
                is_resource($stream) && fclose($stream);

                $duration = RecordPlan::duration($result['seconds']);
                file_put_contents($file, RecordPlan::writeDuration($raw, $duration));

                $this->components->twoColumnDetail($lesson->video, "{$duration}, on the [{$plugin->getVideoDisk()}] disk");
            } catch (Throwable $error) {
                $failures++;
                $this->components->error("{$lesson->path}: {$error->getMessage()}");
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    protected function panel(): ?Panel
    {
        $panels = collect(filament()->getPanels())
            ->filter(fn (Panel $panel): bool => $panel->hasPlugin(FilamentHelpPlugin::ID))
            ->when($this->option('panel'), fn (Collection $panels, string $id) => $panels->filter(fn (Panel $panel): bool => $panel->getId() === $id))
            ->values();

        if ($panels->count() === 1) {
            return $panels->first();
        }

        $this->components->error($panels->isEmpty()
            ? 'No panel with FilamentHelpPlugin'.($this->option('panel') ? " named [{$this->option('panel')}]." : '.')
            : 'More than one panel uses the plugin: choose one with --panel.');

        return null;
    }

    protected function user(): int|string|null
    {
        $value = (string) $this->option('user');

        if ($value === '') {
            $this->components->error('Choose the account that records with --user=<email or id> (use a test account).');

            return null;
        }

        $provider = auth()->createUserProvider(config('auth.guards.'.config('auth.defaults.guard').'.provider'));
        $account = filter_var($value, FILTER_VALIDATE_EMAIL)
            ? $provider?->retrieveByCredentials(['email' => $value])
            : $provider?->retrieveById($value);

        if ($account === null) {
            $this->components->error("No account [{$value}].");

            return null;
        }

        return $account->getAuthIdentifier();
    }

    /**
     * @return Collection<int, Lesson>
     */
    protected function lessons(LocalSource $source): Collection
    {
        $all = $source->lessons();

        if ($this->option('all')) {
            return $all->filter(function (Lesson $lesson) use ($source): bool {
                try {
                    [$meta] = Frontmatter::parse((string) file_get_contents(rtrim($source->getPath(), '/').'/'.$lesson->path));
                } catch (Throwable) {
                    return false;
                }

                return ! empty($meta['record']);
            })->values();
        }

        $wanted = collect($this->argument('lessons'))->map(fn (string $path): string => Str::finish(ltrim($path, '/'), '.md'));

        $wanted->diff($all->pluck('path'))->each(fn (string $path) => $this->components->warn("No lesson [{$path}]."));

        return $all->filter(fn (Lesson $lesson): bool => $wanted->contains($lesson->path))->values();
    }

    /** @return array{loginUser: string} */
    protected function formLogin(): array
    {
        $email = (string) $this->option('user');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('A recorded login needs --user=<test email>.');
        }

        if (getenv('FILAMENT_HELP_RECORD_PASSWORD') === false || getenv('FILAMENT_HELP_RECORD_PASSWORD') === '') {
            throw new \InvalidArgumentException('A recorded login needs FILAMENT_HELP_RECORD_PASSWORD in the environment.');
        }

        return ['loginUser' => $email];
    }

    /**
     * A one-use signed URL, valid for 10 minutes, that signs the recorder in as the chosen account.
     */
    protected function loginUrl(Panel $panel, string $base, int|string $user): string
    {
        URL::forceRootUrl($base);

        try {
            return URL::temporarySignedRoute(
                $panel->generateRouteName('help-api.record-login'),
                now()->addMinutes(10),
                ['user' => $user, 'nonce' => Str::random(40)],
            );
        } finally {
            URL::forceRootUrl(null);
        }
    }
}
