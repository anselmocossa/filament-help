<?php

namespace Filament\Help\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Records a lesson: runs resources/recorder/record.mjs (Node and Playwright) and turns the .webm it
 * gives into an .mp4 with ffmpeg (H.264, no sound, the start cut, ready to stream).
 */
class Recorder
{
    public function __construct(
        protected string $node = 'node',
        protected string $ffmpeg = 'ffmpeg',
        protected ?string $chromium = null,
    ) {}

    public function using(?string $node = null, ?string $ffmpeg = null, ?string $chromium = null): static
    {
        $this->node = $node ?? $this->node;
        $this->ffmpeg = $ffmpeg ?? $this->ffmpeg;
        $this->chromium = $chromium ?? $this->chromium;

        return $this;
    }

    /**
     * @param  array{base: string, login: string, steps: array<int, array<string, mixed>>}  $plan
     * @return array{file: string, seconds: float}
     *
     * @throws RuntimeException
     */
    public function record(array $plan): array
    {
        $work = sys_get_temp_dir().'/filament-help-record-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($work);
        file_put_contents($work.'/plan.json', json_encode($plan + ['out' => $work, 'width' => 1280, 'height' => 720], JSON_UNESCAPED_SLASHES));

        $browser = new Process(
            [$this->node, realpath(__DIR__.'/../../resources/recorder/record.mjs'), $work.'/plan.json'],
            base_path(),
            array_filter(['FILAMENT_HELP_CHROMIUM' => $this->chromium]),
            null,
            300,
        );
        $browser->run();

        if (! $browser->isSuccessful()) {
            throw new RuntimeException(trim($browser->getErrorOutput()) ?: 'The recorder stopped without a message.');
        }

        $result = json_decode((string) collect(explode("\n", trim($browser->getOutput())))->last(), true);

        if (! is_array($result) || ! is_file($result['video'] ?? '')) {
            throw new RuntimeException('The recorder gave no video.');
        }

        $mp4 = $work.'/lesson.mp4';
        $convert = new Process([
            $this->ffmpeg, '-y', '-v', 'error',
            '-ss', (string) max(0, (float) ($result['start'] ?? 0)),
            '-i', $result['video'],
            '-an', '-c:v', 'libx264', '-preset', 'slow', '-crf', '30', '-pix_fmt', 'yuv420p', '-r', '25',
            '-movflags', '+faststart',
            $mp4,
        ], null, null, null, 300);
        $convert->run();

        if (! $convert->isSuccessful() || ! is_file($mp4)) {
            throw new RuntimeException('ffmpeg could not convert the video: '.trim($convert->getErrorOutput()));
        }

        return ['file' => $mp4, 'seconds' => $this->seconds($mp4)];
    }

    protected function seconds(string $file): float
    {
        $probe = new Process([$this->ffmpeg, '-i', $file], null, null, null, 60);
        $probe->run();

        if (preg_match('/Duration: (\d+):(\d+):(\d+(?:\.\d+)?)/', $probe->getErrorOutput(), $matches)) {
            return (int) $matches[1] * 3600 + (int) $matches[2] * 60 + (float) $matches[3];
        }

        return 0.0;
    }
}
