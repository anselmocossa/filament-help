<?php

namespace Filament\Help\Support;

/**
 * Keeps every article and image path inside the folder of the source.
 */
class SafePath
{
    /**
     * A relative path with forward slashes and no `.` or `..` segment, or null
     * when the path is empty, absolute, has a NUL or a backslash, or climbs out.
     */
    public static function clean(string $path): ?string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }

        if (str_starts_with($path, '/')) {
            return null;
        }

        $clean = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                return null;
            }

            if ($segment === '' || $segment === '.') {
                continue;
            }

            $clean[] = $segment;
        }

        return $clean === [] ? null : implode('/', $clean);
    }

    /**
     * Resolves `$relative` against the folder of the article `$from`, with the
     * same rules as clean(): null when it would leave the folder of the source.
     */
    public static function resolve(string $from, string $relative): ?string
    {
        if (preg_match('#^([a-z][a-z0-9+.-]*:|//|/|\#)#i', $relative)) {
            return null;
        }

        $relative = urldecode(strtok($relative, '?#') ?: '');
        $directory = dirname($from);
        $stack = $directory === '.' ? [] : explode('/', $directory);

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '..') {
                if ($stack === []) {
                    return null;
                }

                array_pop($stack);

                continue;
            }

            if ($segment === '' || $segment === '.') {
                continue;
            }

            $stack[] = $segment;
        }

        return self::clean(implode('/', $stack));
    }

    /**
     * The real file for a clean path, only when it sits inside `$root`.
     */
    public static function file(string $root, string $path): ?string
    {
        $path = self::clean($path);
        $base = realpath($root);

        if ($path === null || $base === false) {
            return null;
        }

        $file = realpath($base.DIRECTORY_SEPARATOR.$path);

        if ($file === false || ! is_file($file) || ! str_starts_with($file, $base.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $file;
    }
}
