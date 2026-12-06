<?php

namespace Filament\Help\Support;

use DateTimeInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Splits a markdown file into its YAML header and its body.
 */
class Frontmatter
{
    /**
     * @return array{0: array<string, mixed>, 1: string}
     *
     * @throws ParseException
     */
    public static function parse(string $raw): array
    {
        $raw = ltrim($raw, "\xEF\xBB\xBF");

        if (! preg_match('/\A---[ \t]*\R(.*?)\R---[ \t]*(?:\R|\z)(.*)\z/s', $raw, $matches)) {
            return [[], $raw];
        }

        $data = Yaml::parse($matches[1], Yaml::PARSE_DATETIME);

        if ($data !== null && ! is_array($data)) {
            throw new ParseException('The header must be a YAML mapping.');
        }

        return [$data ?? [], $matches[2]];
    }

    /**
     * Older help folders wrote the header in Portuguese. Those keys and values still work; the
     * English ones win when a file has both.
     */
    public const LEGACY_KEYS = [
        'tipo' => 'type',
        'formato' => 'format',
        'modulo' => 'module',
        'acesso' => 'access',
        'actualizado' => 'updated',
        'duracao' => 'duration',
        'funcoes' => 'roles',
        'aviso' => 'notice',
    ];

    public const LEGACY_VALUES = [
        'type' => ['visita' => 'tour'],
        'format' => ['aula' => 'lesson'],
        'access' => ['publico' => 'public', 'conta' => 'account'],
    ];

    /**
     * The header with English keys and values.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function normalize(array $meta): array
    {
        foreach (self::LEGACY_KEYS as $legacy => $key) {
            if (array_key_exists($legacy, $meta) && ! array_key_exists($key, $meta)) {
                $meta[$key] = $meta[$legacy];
            }

            unset($meta[$legacy]);
        }

        foreach (self::LEGACY_VALUES as $key => $values) {
            if (is_string($meta[$key] ?? null) && isset($values[$meta[$key]])) {
                $meta[$key] = $values[$meta[$key]];
            }
        }

        return $meta;
    }

    /**
     * A date in the header may come as a DateTime, a timestamp or a string.
     */
    public static function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_int($value)) {
            return date('Y-m-d', $value);
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
