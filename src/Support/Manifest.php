<?php

namespace Filament\Help\Support;

/**
 * The tags the panel draws, written to storage/app/filament-help/manifest.json
 * so help:check can warn about hotspots and tour targets that match nothing.
 * Tags are collected while a page renders and written once, after the response,
 * and only when something new appeared.
 */
class Manifest
{
    /**
     * @var array<string, array{kind: string, screens: array<int, string>}>
     */
    protected array $seen = [];

    protected bool $registered = false;

    public static function path(): string
    {
        return storage_path('app/filament-help/manifest.json');
    }

    public function record(string $tag, string $kind): void
    {
        $this->seen[$tag] ??= ['kind' => $kind, 'screens' => []];

        $this->register();
    }

    public function recordScreen(string $screen): void
    {
        $this->seen['screen:'.$screen] ??= ['kind' => 'screen', 'screens' => []];

        $this->register();
    }

    /**
     * @return array{version: int, tags: array<string, array<string, mixed>>, screens: array<int, string>}
     */
    public function read(): array
    {
        $path = static::path();
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return [
            'version' => 1,
            'tags' => is_array($data['tags'] ?? null) ? $data['tags'] : [],
            'screens' => is_array($data['screens'] ?? null) ? $data['screens'] : [],
        ];
    }

    public function flush(): void
    {
        if ($this->seen === []) {
            return;
        }

        $current = $this->read();
        $next = $current;

        foreach ($this->seen as $tag => $info) {
            if ($info['kind'] === 'screen') {
                $next['screens'][] = substr($tag, 7);

                continue;
            }

            $next['tags'][$tag] ??= ['kind' => $info['kind']];
        }

        $next['screens'] = array_values(array_unique($next['screens']));
        sort($next['screens']);
        ksort($next['tags']);
        $this->seen = [];

        if ($next === $current) {
            return;
        }

        $path = static::path();

        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }

        $temp = $path.'.'.getmypid().'.tmp';
        file_put_contents($temp, json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @rename($temp, $path);
    }

    protected function register(): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;

        app()->terminating(function (): void {
            $this->registered = false;
            $this->flush();
        });
    }
}
