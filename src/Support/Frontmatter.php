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
