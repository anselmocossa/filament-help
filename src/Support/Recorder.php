<?php

namespace Filament\Help\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Records a lesson: runs resources/recorder/record.mjs (Node and Playwright) and turns the .webm it
 * gives into an .mp4 with ffmpeg (H.264, the start cut, ready to stream).
 *
 * A step with a sentence (`say:`) is spoken: before the browser starts, the voice command turns each
 * sentence into a sound file, the browser waits on each step for its sentence to end, and ffmpeg lays
 * the sentences on the video at the moment their step began. Without sentences the video has no sound.
 */
class Recorder
{
    public function __construct(
        protected string $node = 'node',
        protected string $ffmpeg = 'ffmpeg',
        protected ?string $chromium = null,
        protected ?string $voice = null,
    ) {}

    /**
     * @param  string|null  $voice  A shell command that writes the sentence {text} to the sound file {out}
     *                              (wav or aiff), for example `say -o {out} {text}` on a Mac.
     */
    public function using(?string $node = null, ?string $ffmpeg = null, ?string $chromium = null, ?string $voice = null): static
    {
        $this->node = $node ?? $this->node;
        $this->ffmpeg = $ffmpeg ?? $this->ffmpeg;
        $this->chromium = $chromium ?? $this->chromium;
        $this->voice = filled($voice) ? $voice : $this->voice;

        return $this;
    }

    /**
     * @param  array{base: string, login?: string, loginUser?: string, steps: array<int, array<string, mixed>>}  $plan
     * @return array{file: string, seconds: float}
     *
     * @throws RuntimeException
     */
    public function record(array $plan): array
    {
        $work = sys_get_temp_dir().'/filament-help-record-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($work);
        $plan['steps'] = $this->speak($plan['steps'], $work);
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
        $start = max(0, (float) ($result['start'] ?? 0));
        $clips = static::clips($plan['steps'], $result['marks'] ?? [], $start);
        $command = [$this->ffmpeg, '-y', '-v', 'error', '-ss', (string) $start, '-i', $result['video']];

        foreach ($clips as $clip) {
            $command = [...$command, '-i', $clip['file']];
        }

        $command = $clips === []
            ? [...$command, '-an']
            : [...$command, '-filter_complex', static::audioFilter($clips), '-map', '0:v', '-map', '[voice]', '-c:a', 'aac', '-b:a', '128k'];

        $convert = new Process([
            ...$command,
            '-c:v', 'libx264', '-preset', 'slow', '-crf', '30', '-pix_fmt', 'yuv420p', '-r', '25',
            '-movflags', '+faststart',
            $mp4,
        ], null, null, null, 300);
        $convert->run();

        if (! $convert->isSuccessful() || ! is_file($mp4)) {
            throw new RuntimeException('ffmpeg could not convert the video: '.trim($convert->getErrorOutput()));
        }

        return ['file' => $mp4, 'seconds' => $this->seconds($mp4)];
    }

    /**
     * Turns the sentence of each step into a sound file and writes its length on the step
     * (`voice` and `narration`), so the browser knows how long to stay on it.
     *
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<int, array<string, mixed>>
     *
     * @throws RuntimeException
     */
    protected function speak(array $steps, string $work): array
    {
        foreach ($steps as $index => $step) {
            if (blank($step['say'] ?? null)) {
                continue;
            }

            if (blank($this->voice)) {
                throw new RuntimeException('The lesson has sentences (say:) but no voice: give help:record --voice="<command with {text} and {out}>".');
            }

            $out = $work.'/say-'.($index + 1).'.wav';
            $process = Process::fromShellCommandline(
                static::voiceCommand($this->voice, (string) $step['say'], $out),
                null,
                ['FILAMENT_HELP_RECORD_PASSWORD' => false],
                null,
                300,
            );
            $process->run();

            if (! $process->isSuccessful() || ! is_file($out)) {
                throw new RuntimeException('The voice command failed on step '.($index + 1).': '.trim($process->getErrorOutput() ?: $process->getOutput()));
            }

            $steps[$index]['voice'] = $out;
            $steps[$index]['narration'] = round($this->seconds($out), 2);
        }

        return $steps;
    }

    /**
     * The voice command with the sentence and the file put in, each quoted for the shell.
     */
    public static function voiceCommand(string $template, string $text, string $out): string
    {
        return strtr($template, ['{text}' => escapeshellarg($text), '{out}' => escapeshellarg($out)]);
    }

    /**
     * The sentences to lay on the video: each one at the moment its step began, counted from the
     * cut start of the video.
     *
     * @param  array<int, array<string, mixed>>  $steps
     * @param  array<int, array{step: int, at: float}>  $marks
     * @return array<int, array{file: string, at: float}>
     */
    public static function clips(array $steps, array $marks, float $start): array
    {
        $clips = [];

        foreach ($marks as $mark) {
            $file = $steps[$mark['step']]['voice'] ?? null;

            if (is_string($file) && is_file($file)) {
                $clips[] = ['file' => $file, 'at' => max(0.0, round((float) $mark['at'] - $start, 3))];
            }
        }

        return $clips;
    }

    /**
     * The ffmpeg filter that delays each sentence to its moment and mixes them in one track, [voice].
     * Input 0 is the video; the sentences are inputs 1, 2...
     *
     * @param  array<int, array{file: string, at: float}>  $clips
     */
    public static function audioFilter(array $clips): string
    {
        $parts = [];
        $labels = '';

        foreach (array_values($clips) as $index => $clip) {
            $delay = (int) round($clip['at'] * 1000);
            $parts[] = '['.($index + 1).':a]aresample=48000,adelay='.$delay.':all=1[a'.$index.']';
            $labels .= '[a'.$index.']';
        }

        $parts[] = $labels.'amix=inputs='.count($clips).':normalize=0:dropout_transition=0[voice]';

        return implode(';', $parts);
    }

    /** Extract a JPEG from the finished video. The caller owns the temporary file. */
    public function poster(string $video, ?float $at = null, ?float $seconds = null): string
    {
        $duration = $seconds ?? $this->seconds($video);
        $at = min($at ?? ($duration * 0.3), max(0, $duration - 0.1));
        $poster = tempnam(sys_get_temp_dir(), 'filament-help-poster-');

        if ($poster === false) {
            throw new RuntimeException('A temporary file could not be created for the poster.');
        }

        try {
            $extract = new Process([
                $this->ffmpeg, '-y', '-v', 'error', '-ss', (string) $at, '-i', $video,
                '-map', '0:v:0', '-frames:v', '1', '-c:v', 'mjpeg', '-q:v', '3', '-f', 'image2', '-update', '1', $poster,
            ], null, null, null, 60);
            $extract->run();
            clearstatcache(true, $poster);

            if (! $extract->isSuccessful() || filesize($poster) === 0) {
                throw new RuntimeException('ffmpeg could not extract the poster: '.trim($extract->getErrorOutput()));
            }

            return $poster;
        } catch (\Throwable $error) {
            unlink($poster);

            throw $error;
        }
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
