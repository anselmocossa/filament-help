<?php

namespace Filament\Help\Support;

use Filament\Facades\Filament;
use Throwable;

/**
 * Who asks for the help, and how. A request of the panel has the person of the panel guard; a
 * request of the API (`FilamentHelpPlugin::api()`) has the person of the guard that authenticated
 * it (a Sanctum token, for example), and gets absolute links, because its client is not a page
 * of the panel.
 */
class HelpRequest
{
    public const API = 'filament-help.api';

    public static function isApi(): bool
    {
        try {
            return app()->bound('request') && request()->attributes->get(self::API) === true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function user(): mixed
    {
        try {
            if (self::isApi()) {
                return request()->user();
            }

            return Filament::getCurrentPanel() ? Filament::auth()->user() : auth()->user();
        } catch (Throwable) {
            return null;
        }
    }

    public static function userId(): string|int|null
    {
        $user = self::user();

        return $user === null ? null : $user->getAuthIdentifier();
    }
}
