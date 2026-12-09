<?php

namespace Filament\Help\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Help\Support\HelpRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The routes of `FilamentHelpPlugin::api()`: the panel the plugin belongs to becomes the current
 * one, so the plugin is found as in the panel, and the request is marked as one of the API.
 */
class UseHelpApi
{
    public function handle(Request $request, Closure $next, string $panel): Response
    {
        Filament::setCurrentPanel($panel);
        $request->attributes->set(HelpRequest::API, true);

        return $next($request);
    }
}
