<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Recorder;
use Filament\Help\Support\RecordPlan;
use Filament\Help\Tests\Support\TestUser;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

function recordPlugin(): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
}

/**
 * A copy of the fixtures with one lesson that has a record: list, so the command can write to it.
 */
function recordFolder(): string
{
    $folder = sys_get_temp_dir().'/filament-help-record-'.bin2hex(random_bytes(4));
    File::copyDirectory(__DIR__.'/../fixtures/help', $folder);
    file_put_contents($folder.'/aulas/primeiros-passos/abrir.md', <<<'MD'
---
title: Abrir a caixa
description: "Escolha a caixa e abra a sessão para começar a vender."
format: lesson
video: primeiros-passos/abrir.mp4
duration: "1:03"
record:
  - open: /products/create
  - type: { target: admin.products.form.name, text: Caneta azul }
  - click: { button: Criar }
  - wait: 2
---

## Passo a passo
MD);

    return $folder;
}

class FakeRecorder extends Recorder
{
    /** @var array<int, array<string, mixed>> */
    public array $plans = [];

    public ?float $posterAt = null;

    public function record(array $plan): array
    {
        $this->plans[] = $plan;
        $file = tempnam(sys_get_temp_dir(), 'fh').'.mp4';
        file_put_contents($file, 'MP4');

        return ['file' => $file, 'seconds' => 11.48];
    }

    public function poster(string $video, ?float $at = null, ?float $seconds = null): string
    {
        $this->posterAt = $at;
        $poster = tempnam(sys_get_temp_dir(), 'fh-test-poster-');
        file_put_contents($poster, 'JPEG');

        return $poster;
    }
}

afterEach(fn () => recordPlugin()->source(LocalSource::make(__DIR__.'/../fixtures/help')));

// The script in the .md

it('reads the record: steps of a lesson', function () {
    $plan = RecordPlan::fromHeader([
        ['open' => '/shop/customers'],
        ['click' => 'demo.shop.customers.actions.create'],
        ['type' => ['target' => 'demo.shop.customers.form.name', 'text' => 'Maria Exemplo']],
        ['click' => ['button' => 'Criar']],
        ['type' => ['target' => ['selector' => '.fi-ta input[type=search]'], 'text' => 'Maria']],
        ['wait' => 2],
    ]);

    expect($plan->steps)->toBe([
        ['action' => 'open', 'path' => '/shop/customers'],
        ['action' => 'click', 'target' => ['kind' => 'tag', 'value' => 'demo.shop.customers.actions.create']],
        ['action' => 'type', 'target' => ['kind' => 'tag', 'value' => 'demo.shop.customers.form.name'], 'text' => 'Maria Exemplo'],
        ['action' => 'click', 'target' => ['kind' => 'button', 'value' => 'Criar']],
        ['action' => 'type', 'target' => ['kind' => 'selector', 'value' => '.fi-ta input[type=search]'], 'text' => 'Maria'],
        ['action' => 'wait', 'seconds' => 2.0],
    ]);
});

it('reads a recorded login and a visibility checkpoint', function () {
    $plan = RecordPlan::fromHeader([
        ['open' => '/login'],
        ['login' => [
            'email' => ['selector' => 'input[type=email]'],
            'password' => ['selector' => 'input[type=password]'],
            'submit' => ['button' => 'Entrar'],
        ]],
        ['see' => ['text' => 'Caixa fechada']],
    ]);

    expect($plan->usesLoginForm())->toBeTrue()
        ->and($plan->steps[1])->toBe([
            'action' => 'login',
            'email' => ['kind' => 'selector', 'value' => 'input[type=email]'],
            'password' => ['kind' => 'selector', 'value' => 'input[type=password]'],
            'submit' => ['kind' => 'button', 'value' => 'Entrar'],
        ])
        ->and($plan->steps[2])->toBe(['action' => 'see', 'target' => ['kind' => 'text', 'value' => 'Caixa fechada']])
        ->and(RecordPlan::fromHeader([['wait' => 1]])->usesLoginForm())->toBeFalse();
});

it('says which step is wrong', function (mixed $record, string $message) {
    expect(fn () => RecordPlan::fromHeader($record))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no list' => [null, 'no `record:` list'],
    'unknown action' => [[['press' => 'x']], 'Step 1: unknown action [press]'],
    'open off the panel' => [[['open' => 'https://example.com']], 'Step 1: `open`'],
    'type without text' => [[['open' => '/a'], ['type' => ['target' => 'a.b']]], 'Step 2: `type`'],
    'incomplete login' => [[['login' => ['email' => 'example']]], 'Step 1: `login`'],
    'long wait' => [[['wait' => 60]], 'Step 1: `wait`'],
    'two actions' => [[['open' => '/a', 'wait' => 1]], 'Step 1: write one action'],
    'no action' => [[[]], 'Step 1: write one action'],
]);

it('reads the sentence a step says, and a step that only says something', function () {
    $plan = RecordPlan::fromHeader([
        ['open' => '/shop/customers', 'say' => 'Esta é a lista de clientes.'],
        ['say' => 'Agora vamos criar um.'],
        ['click' => 'demo.shop.customers.actions.create', 'say' => 'Clique em Criar.'],
        ['wait' => 1],
    ]);

    expect($plan->steps)->toBe([
        ['action' => 'open', 'path' => '/shop/customers', 'say' => 'Esta é a lista de clientes.'],
        ['action' => 'say', 'say' => 'Agora vamos criar um.'],
        ['action' => 'click', 'target' => ['kind' => 'tag', 'value' => 'demo.shop.customers.actions.create'], 'say' => 'Clique em Criar.'],
        ['action' => 'wait', 'seconds' => 1.0],
    ])->and($plan->hasNarration())->toBeTrue()
        ->and(RecordPlan::fromHeader([['wait' => 1]])->hasNarration())->toBeFalse();
});

it('refuses an empty or doubled sentence', function (array $step) {
    expect(fn () => RecordPlan::fromHeader([$step]))->toThrow(InvalidArgumentException::class, 'Step 1: `say`');
})->with([
    'empty' => [['open' => '/a', 'say' => '  ']],
    'two' => [['open' => '/a', 'diz' => 'Um.', 'say' => 'Dois.']],
    'not text' => [['say' => ['a']]],
]);

it('quotes the sentence for the voice command and lays each sentence where its step began', function () {
    expect(Recorder::voiceCommand('say -o {out} {text}', "Clique em 'Criar'.", '/tmp/a b.wav'))
        ->toBe("say -o '/tmp/a b.wav' 'Clique em '\\''Criar'\\''.'");

    $first = tempnam(sys_get_temp_dir(), 'fh');
    $second = tempnam(sys_get_temp_dir(), 'fh');
    $steps = [['action' => 'open', 'voice' => $first], ['action' => 'wait'], ['action' => 'say', 'voice' => $second]];
    $clips = Recorder::clips($steps, [['step' => 0, 'at' => 1.2], ['step' => 2, 'at' => 6.75]], 1.5);

    expect($clips)->toBe([['file' => $first, 'at' => 0.0], ['file' => $second, 'at' => 5.25]])
        ->and(Recorder::audioFilter($clips))->toBe('[1:a]aresample=48000,adelay=0:all=1[a0];[2:a]aresample=48000,adelay=5250:all=1[a1];[a0][a1]amix=inputs=2:normalize=0:dropout_transition=0[voice]');
});

it('asks for a voice when the lesson says something', function () {
    expect(fn () => (new Recorder)->record(['base' => 'http://x', 'login' => 'http://x', 'steps' => [['action' => 'say', 'say' => 'Olá.']]]))
        ->toThrow(RuntimeException::class, '--voice');
});

it('writes the duration in the header and leaves the rest of the file alone', function () {
    $raw = "---\ntitle: A\nduracao: \"1:03\"\n---\n\nTexto\n";

    expect(RecordPlan::duration(11.48))->toBe('0:11')
        ->and(RecordPlan::duration(75))->toBe('1:15')
        ->and(RecordPlan::writeDuration($raw, '0:11'))->toBe("---\ntitle: A\nduracao: \"0:11\"\n---\n\nTexto\n")
        ->and(RecordPlan::writeDuration("---\ntitle: A\n---\nTexto", '0:11'))->toBe("---\ntitle: A\nduration: \"0:11\"\n---\nTexto");
});

// The command

it('records a lesson, saves the video on the disk and writes the duration', function () {
    Storage::fake('lessons');
    $folder = recordFolder();
    recordPlugin()->source(LocalSource::make($folder));
    $user = TestUser::query()->create(['name' => 'Gravador', 'email' => 'gravador@example.com']);
    $recorder = new FakeRecorder;
    app()->instance(Recorder::class, $recorder);

    $this->artisan('help:record', ['lessons' => ['aulas/primeiros-passos/abrir'], '--user' => 'gravador@example.com', '--url' => 'http://localhost:8095'])
        ->assertSuccessful();

    Storage::disk('lessons')->assertExists(['primeiros-passos/abrir.mp4', 'primeiros-passos/abrir.mp4.poster.jpg']);

    expect(file_get_contents($folder.'/aulas/primeiros-passos/abrir.md'))->toContain('duration: "0:11"')
        ->and($recorder->plans)->toHaveCount(1)
        ->and($recorder->plans[0]['base'])->toBe('http://localhost:8095/admin')
        ->and($recorder->plans[0]['login'])->toStartWith('http://localhost:8095/admin/help-api/record-login/'.$user->id.'?')
        ->and($recorder->plans[0]['login'])->toContain('signature=')
        ->and($recorder->plans[0]['steps'][1])->toBe(['action' => 'type', 'target' => ['kind' => 'tag', 'value' => 'admin.products.form.name'], 'text' => 'Caneta azul']);
});

it('records a real login without signing in first or writing the password in the plan', function () {
    Storage::fake('lessons');
    $folder = recordFolder();
    $file = $folder.'/aulas/primeiros-passos/abrir.md';
    file_put_contents($file, str_replace('  - open: /products/create', <<<'YAML'
  - open: /login
  - login:
      email: { selector: 'input[type=email]' }
      continue: { button: Continuar }
      password: { selector: 'input[type=password]' }
      submit: { button: Entrar }
YAML, file_get_contents($file)));
    recordPlugin()->source(LocalSource::make($folder));
    TestUser::query()->create(['email' => 'gravador@example.com']);
    $recorder = new FakeRecorder;
    app()->instance(Recorder::class, $recorder);
    $previous = getenv('FILAMENT_HELP_RECORD_PASSWORD');

    try {
        putenv('FILAMENT_HELP_RECORD_PASSWORD');
        $arguments = ['lessons' => ['aulas/primeiros-passos/abrir'], '--user' => 'gravador@example.com'];
        $this->artisan('help:record', $arguments)->expectsOutputToContain('FILAMENT_HELP_RECORD_PASSWORD')->assertFailed();
        expect($recorder->plans)->toBe([]);

        putenv('FILAMENT_HELP_RECORD_PASSWORD=recording-fixture-value');
        $this->artisan('help:record', $arguments)->assertSuccessful();

        expect($recorder->plans[0]['loginUser'])->toBe('gravador@example.com')
            ->and($recorder->plans[0]['steps'][1]['continue'])->toBe(['kind' => 'button', 'value' => 'Continuar'])
            ->and($recorder->plans[0])->not->toHaveKey('login')
            ->and(json_encode($recorder->plans))->not->toContain('recording-fixture-value');
    } finally {
        putenv($previous === false ? 'FILAMENT_HELP_RECORD_PASSWORD' : 'FILAMENT_HELP_RECORD_PASSWORD='.$previous);
    }
});

it('records every lesson with a record: list with --all', function () {
    Storage::fake('lessons');
    recordPlugin()->source(LocalSource::make(recordFolder()));
    TestUser::query()->create(['email' => 'gravador@example.com']);
    $recorder = new FakeRecorder;
    app()->instance(Recorder::class, $recorder);

    $this->artisan('help:record', ['--all' => true, '--user' => 'gravador@example.com'])->assertSuccessful();

    expect($recorder->plans)->toHaveCount(1);
});

it('asks for the account and refuses an unknown one', function () {
    $this->artisan('help:record', ['--all' => true])->assertFailed();
    $this->artisan('help:record', ['--all' => true, '--user' => 'ninguem@example.com'])->assertFailed();
});

it('fails on a lesson without a record: list', function () {
    Storage::fake('lessons');
    TestUser::query()->create(['email' => 'gravador@example.com']);
    app()->instance(Recorder::class, new FakeRecorder);

    $this->artisan('help:record', ['lessons' => ['aulas/primeiros-passos/vender.md'], '--user' => 'gravador@example.com'])
        ->expectsOutputToContain('no `record:` list')
        ->assertFailed();
});

it('does not run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('help:record', ['--all' => true, '--user' => '1'])->assertFailed();
});

// The sign-in of the recorder

it('signs the recorder in once with a signed URL', function () {
    $user = TestUser::query()->create(['email' => 'gravador@example.com']);
    $url = URL::temporarySignedRoute('filament.admin.help-api.record-login', now()->addMinutes(10), ['user' => $user->id, 'nonce' => 'abc123']);

    $this->get($url)->assertRedirect();
    $this->assertAuthenticatedAs($user);

    auth()->logout();
    $this->get($url)->assertForbidden();
});

it('refuses an unsigned URL and answers 404 in production', function () {
    $user = TestUser::query()->create(['email' => 'gravador@example.com']);

    $this->get('/admin/help-api/record-login/'.$user->id.'?nonce=x')->assertForbidden();

    app()->detectEnvironment(fn () => 'production');
    $url = URL::temporarySignedRoute('filament.admin.help-api.record-login', now()->addMinutes(10), ['user' => $user->id, 'nonce' => 'def456']);

    $this->get($url)->assertNotFound();
    $this->assertGuest();
});

it('backfills a poster at the requested time without replaying the lesson', function () {
    $disk = Storage::fake('lessons');
    $video = 'primeiros-passos/abrir.mp4';
    $disk->put($video, 'existing video');
    $folder = recordFolder();
    $file = $folder.'/aulas/primeiros-passos/abrir.md';
    $markdown = str_replace('duration:', "poster_at: 7.5\nduration:", file_get_contents($file));
    file_put_contents($file, $markdown);
    recordPlugin()->source(LocalSource::make($folder));
    $recorder = new FakeRecorder;
    app()->instance(Recorder::class, $recorder);

    $this->artisan('help:record', ['lessons' => ['aulas/primeiros-passos/abrir'], '--poster-only' => true])->assertSuccessful();

    expect($recorder->plans)->toBe([])
        ->and($recorder->posterAt)->toBe(7.5)
        ->and($disk->get($video))->toBe('existing video')
        ->and($disk->get($video.'.poster.jpg'))->toBe('JPEG')
        ->and(file_get_contents($file))->toBe($markdown);
});
