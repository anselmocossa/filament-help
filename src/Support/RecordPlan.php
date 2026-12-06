<?php

namespace Filament\Help\Support;

use InvalidArgumentException;

/**
 * The script of a lesson video, from the `record:` list in the header of the lesson .md:
 *
 *     record:
 *       - open: /shop/customers
 *       - click: demo.shop.customers.actions.create
 *       - type: { target: demo.shop.customers.form.name, text: Maria Exemplo }
 *       - click: { button: Create }
 *       - wait: 3
 *
 * A step can also say something: `say: "Click Create."` next to the action is spoken while the
 * step plays (the step waits for the end of the sentence), and a step with only `say:` is a pause
 * with a sentence. The voice is made by the command given to `help:record --voice`.
 *
 * `diz:` (the Portuguese key of older lessons) still works.
 *
 * A target is a help tag (the `data-help` the plugin draws), or an object with `button` (the label
 * of a button or link), `text` (any visible text) or `selector` (a CSS selector).
 */
class RecordPlan
{
    public const ACTIONS = ['open', 'login', 'click', 'type', 'see', 'wait'];

    /** The keys that hold the sentence a step says. */
    public const NARRATION = ['say', 'diz'];

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    public function __construct(public readonly array $steps) {}

    /**
     * @throws InvalidArgumentException
     */
    public static function fromHeader(mixed $record): static
    {
        if (! is_array($record) || $record === [] || ! array_is_list($record)) {
            throw new InvalidArgumentException('The lesson has no `record:` list.');
        }

        $steps = [];

        foreach ($record as $index => $step) {
            $number = $index + 1;

            if (! is_array($step)) {
                throw new InvalidArgumentException("Step {$number}: write one action per step (".implode(', ', self::ACTIONS).').');
            }

            $say = static::narration($step, $number);
            $actions = array_diff_key($step, array_flip(self::NARRATION));

            if (count($actions) > 1 || ($actions === [] && $say === null)) {
                throw new InvalidArgumentException("Step {$number}: write one action per step (".implode(', ', self::ACTIONS).').');
            }

            if ($actions === []) {
                $steps[] = ['action' => 'say', 'say' => $say];

                continue;
            }

            $action = (string) array_key_first($actions);
            $value = $actions[$action];

            $parsed = match ($action) {
                'open' => ['action' => 'open', 'path' => static::path($value, $number)],
                'login' => static::login($value, $number),
                'click', 'see' => ['action' => $action, 'target' => static::target($value, $number)],
                'type' => static::type($value, $number),
                'wait' => ['action' => 'wait', 'seconds' => static::seconds($value, $number)],
                default => throw new InvalidArgumentException("Step {$number}: unknown action [{$action}], use ".implode(', ', self::ACTIONS).'.'),
            };

            $steps[] = $say === null ? $parsed : $parsed + ['say' => $say];
        }

        return new static($steps);
    }

    public function usesLoginForm(): bool
    {
        return in_array('login', array_column($this->steps, 'action'), true);
    }

    /**
     * Whether some step says something, so the recording needs a voice.
     */
    public function hasNarration(): bool
    {
        foreach ($this->steps as $step) {
            if (filled($step['say'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $step
     */
    protected static function narration(array $step, int $number): ?string
    {
        $found = array_values(array_intersect_key($step, array_flip(self::NARRATION)));

        if ($found === []) {
            return null;
        }

        if (count($found) > 1 || ! is_string($found[0]) || trim($found[0]) === '' || mb_strlen($found[0]) > 600) {
            throw new InvalidArgumentException("Step {$number}: `say` takes one sentence of text (up to 600 characters).");
        }

        return trim($found[0]);
    }

    protected static function path(mixed $value, int $number): string
    {
        if (! is_string($value) || ! str_starts_with($value, '/') || str_starts_with($value, '//')) {
            throw new InvalidArgumentException("Step {$number}: `open` takes a path of the panel that starts with /.");
        }

        return $value;
    }

    /**
     * @return array{kind: string, value: string}
     */
    protected static function target(mixed $value, int $number): array
    {
        if (is_string($value) && filled($value)) {
            return ['kind' => 'tag', 'value' => $value];
        }

        if (is_array($value)) {
            foreach (['tag', 'button', 'text', 'selector'] as $kind) {
                if (isset($value[$kind]) && is_string($value[$kind]) && filled($value[$kind])) {
                    return ['kind' => $kind, 'value' => $value[$kind]];
                }
            }
        }

        throw new InvalidArgumentException("Step {$number}: the target is a help tag or { button | text | selector: ... }.");
    }

    /**
     * @return array<string, mixed>
     */
    protected static function login(mixed $value, int $number): array
    {
        if (! is_array($value) || ! isset($value['email'], $value['password'], $value['submit'])) {
            throw new InvalidArgumentException("Step {$number}: `login` takes the email, password and submit targets.");
        }

        $action = [
            'action' => 'login',
            'email' => static::target($value['email'], $number),
            'password' => static::target($value['password'], $number),
            'submit' => static::target($value['submit'], $number),
        ];

        if (isset($value['continue'])) {
            $action['continue'] = static::target($value['continue'], $number);
        }

        return $action;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function type(mixed $value, int $number): array
    {
        if (! is_array($value) || ! isset($value['text']) || ! is_scalar($value['text'])) {
            throw new InvalidArgumentException("Step {$number}: `type` takes { target: ..., text: ... }.");
        }

        return ['action' => 'type', 'target' => static::target($value['target'] ?? null, $number), 'text' => (string) $value['text']];
    }

    protected static function seconds(mixed $value, int $number): float
    {
        if (! is_numeric($value) || $value <= 0 || $value > 30) {
            throw new InvalidArgumentException("Step {$number}: `wait` takes seconds, from 0.1 to 30.");
        }

        return (float) $value;
    }

    /**
     * "0:11" from 11.48 seconds.
     */
    public static function duration(float $seconds): string
    {
        $total = (int) round($seconds);

        return intdiv($total, 60).':'.str_pad((string) ($total % 60), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Writes (or replaces) `duration:` in the header of a .md file, leaving the rest as it is. A file that
     * already has the Portuguese `duracao:` keeps that key.
     */
    public static function writeDuration(string $raw, string $duration): string
    {
        if (! preg_match('/\A(---[ \t]*\R)(.*?)(\R---[ \t]*(?:\R|\z))/s', $raw, $matches, PREG_OFFSET_CAPTURE)) {
            return $raw;
        }

        $header = $matches[2][0];
        $key = preg_match('/^duracao:/m', $header) ? 'duracao' : 'duration';
        $line = $key.': "'.$duration.'"';
        $header = preg_match('/^'.$key.':.*$/m', $header)
            ? (string) preg_replace('/^'.$key.':.*$/m', $line, $header, 1)
            : $header."\n".$line;

        return $matches[1][0].$header.substr($raw, $matches[3][1]);
    }
}
