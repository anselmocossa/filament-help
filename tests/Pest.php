<?php

use Filament\Facades\Filament;
use Filament\Help\Tests\Support\TestUser;
use Filament\Help\Tests\TestCase;

uses(TestCase::class)->in(__DIR__.'/Feature', __DIR__.'/Unit');

function signIn(): TestUser
{
    $user = TestUser::query()->create(['name' => 'Helena Macuácua', 'email' => fake()->unique()->safeEmail()]);

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return $user;
}

/**
 * A folder with the given files: ['a/b.md' => '...'].
 *
 * @param  array<string, string>  $files
 */
function helpFolder(array $files): string
{
    $folder = sys_get_temp_dir().'/filament-help-'.uniqid();

    foreach ($files as $path => $contents) {
        @mkdir(dirname("{$folder}/{$path}"), 0775, true);
        file_put_contents("{$folder}/{$path}", $contents);
    }

    return $folder;
}
