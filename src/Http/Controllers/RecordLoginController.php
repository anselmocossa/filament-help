<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Signs the recorder of `help:record` in, so the command never handles a password. The URL is
 * made by the command: signed, valid for a few minutes and good for one use. The route answers
 * 404 in production: lessons are recorded on a local or QA copy of the app.
 */
class RecordLoginController
{
    public function __invoke(Request $request, string $user): RedirectResponse
    {
        abort_if(app()->isProduction(), 404);
        abort_unless($request->hasValidSignature() && filled($request->query('nonce')), 403);
        abort_unless(Cache::add('filament-help:record-login:'.$request->query('nonce'), true, now()->addMinutes(15)), 403);

        $guard = Filament::auth();
        $account = $guard->getProvider()->retrieveById($user);

        abort_if($account === null, 404);

        $guard->login($account);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return redirect()->to(Filament::getCurrentPanel()->getUrl());
    }
}
