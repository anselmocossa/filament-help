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
 *       - click: { button: Criar }
 *       - wait: 3
 *
 * A target is a help tag (the `data-help` the plugin draws), or an object with `button` (the label
 * of a button or link), `text` (any visible text) or `selector` (a CSS selector).
 */
class RecordPlan
{
    public const ACTIONS = ['open', 'click', 'type', 'wait'];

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

            if (! is_array($step) || count($step) !== 1) {
                throw new InvalidArgumentException("Step {$number}: write one action per step (".implode(', ', self::ACTIONS).').');
            }

            $action = (string) array_key_first($step);
            $value = $step[$action];

            $steps[] = match ($action) {
                'open' => ['action' => 'open', 'path' => static::path($value, $number)],
                'click' => ['action' => 'click', 'target' => static::target($value, $number)],
                'type' => static::type($value, $number),
                'wait' => ['action' => 'wait', 'seconds' => static::seconds($value, $number)],
                default => throw new InvalidArgumentException("Step {$number}: unknown action [{$action}], use ".implode(', ', self::ACTIONS).'.'),
            };
        }

        return new static($steps);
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
     * Writes (or replaces) `duracao:` in the header of a .md file, leaving the rest as it is.
     */
    public static function writeDuration(string $raw, string $duration): string
    {
        if (! preg_match('/\A(---[ \t]*\R)(.*?)(\R---[ \t]*(?:\R|\z))/s', $raw, $matches, PREG_OFFSET_CAPTURE)) {
            return $raw;
        }

        $header = $matches[2][0];
        $line = 'duracao: "'.$duration.'"';
        $header = preg_match('/^duracao:.*$/m', $header)
            ? (string) preg_replace('/^duracao:.*$/m', $line, $header, 1)
            : $header."\n".$line;

        return $matches[1][0].$header.substr($raw, $matches[3][1]);
    }
}
