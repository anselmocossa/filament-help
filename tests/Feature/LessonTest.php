<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Help\Tests\Support\TestUser;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

const OPEN = 'aulas/primeiros-passos/abrir.md';
const SELL = 'aulas/primeiros-passos/vender.md';

function lessonPlugin(): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
}

function videoUrlOf(string $path = OPEN): string
{
    return lessonPlugin()->videoLink(lessonPlugin()->getSource()->lesson($path));
}

beforeEach(fn () => signIn());

afterEach(function () {
    lessonPlugin()->videoUrl(null)->videoDisk('lessons')->articleUrl(null)->visibleUsing(null);
});

// Learning tab

it('lists the lessons of the screen in the Learning tab, in course order, with duration and a play icon', function () {
    $html = $this->get('/admin/products/create')->assertOk()->getContent();

    expect($html)
        ->toContain('data-help-lesson-card')
        ->toContain('Abrir a caixa')
        ->toContain('Vender e imprimir')
        ->toContain('1:03')
        ->toContain('0:45')
        ->toContain('href="http://localhost/admin/help/'.OPEN.'"')
        ->not->toContain('Aula interna')
        ->not->toContain('data-help-lesson-seen')
        ->and(strpos($html, 'Abrir a caixa'))->toBeLessThan(strpos($html, 'Vender e imprimir'));
});

it('lists only the lessons of the module on a screen the lesson does not name', function () {
    $html = $this->get('/admin/products')->assertOk()->getContent();

    expect($html)->toContain('Abrir a caixa')->not->toContain('Vender e imprimir');
});

it('lists no lesson on a screen with no help of that module', function () {
    expect($this->get('/admin/settings')->assertOk()->getContent())->not->toContain('data-help-lesson-card');
});

it('marks a lesson already watched with a check on its card', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 100])->assertOk();

    expect($this->get('/admin/products/create')->getContent())->toContain('data-help-lesson-seen');
});

it('sends the lessons to an external help site with articleUrl, like the articles', function () {
    lessonPlugin()->articleUrl('https://help.example.com/store/');

    expect($this->get('/admin/products/create')->getContent())
        ->toContain('href="https://help.example.com/store/aulas/primeiros-passos/abrir"');

    lessonPlugin()->articleUrl(fn ($article) => 'https://help.example.com/'.$article->path.'?aula=1');

    expect($this->get('/admin/products/create')->getContent())
        ->toContain('href="https://help.example.com/aulas/primeiros-passos/vender.md?aula=1"');
});

// Lesson page

it('renders the lesson page with the player, the body and the course path', function () {
    $html = $this->get('/admin/help/'.OPEN)->assertOk()->getContent();

    expect($html)
        ->toContain('data-help-lesson')
        ->toContain('<video')
        ->toContain('preload="metadata"')
        ->toContain('aria-label="Vídeo da aula: Abrir a caixa"')
        ->toContain('/admin/help-api/video/'.OPEN.'?')
        ->toContain('signature=')
        ->toContain('1:03')
        ->toContain('Marcar como vista')
        ->toContain('Seguinte')
        ->toContain('<h2 id="passo-a-passo" class="fi-help-heading"><a data-card href="#passo-a-passo">Passo a passo</a>')
        ->toContain('Percurso')
        ->toContain('Primeiros passos')
        ->toContain('Aula 1 de 2')
        ->toContain('0 de 2 vistas')
        ->toContain('a ver')
        ->toContain('0:45')
        ->toContain('aria-current="page"')
        ->toContain('O progresso fica guardado')
        ->toContain('href="http://localhost/admin/help/produtos/stock.md"');
});

it('shows the duration of a standalone lesson without a course position', function () {
    $html = $this->get('/admin/help/aulas/orfa/sem-ficheiro.md')->assertOk()->getContent();

    expect($html)->toContain('0:10')->not->toContain('Aula 1 de 0');
});

it('has no Next button on the last lesson and shows the watched state and percentage', function () {
    $this->postJson('/admin/help-api/progress', ['path' => SELL, 'percentage' => 40])->assertOk();
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 100])->assertOk();

    $html = $this->get('/admin/help/'.SELL)->getContent();

    expect($html)
        ->not->toContain('data-help-next')
        ->toContain('40% visto')
        ->toContain('1 de 2 vistas')
        ->toContain('is-seen');
});

it('answers 404 for a lesson the user may not see', function () {
    $this->get('/admin/help/aulas/restrita/interna.md')->assertNotFound();

    lessonPlugin()->visibleUsing(fn ($article, $user) => true);

    $this->get('/admin/help/aulas/restrita/interna.md')->assertOk();
});

it('takes the video from videoUrl: a base URL or a Closure', function () {
    lessonPlugin()->videoUrl('https://cdn.example.com/aulas/');

    expect($this->get('/admin/help/'.OPEN)->getContent())
        ->toContain('src="https://cdn.example.com/aulas/primeiros-passos/abrir.mp4"')
        ->not->toContain('help-api/video');

    lessonPlugin()->videoUrl(fn ($lesson) => 'https://cdn.example.com/v/'.basename($lesson->video));

    expect($this->get('/admin/help/'.OPEN)->getContent())->toContain('src="https://cdn.example.com/v/abrir.mp4"');
});

it('opens the next lesson on the external help site when articleUrl says so', function () {
    lessonPlugin()->articleUrl('https://help.example.com/store');

    expect($this->get('/admin/help/'.OPEN)->getContent())
        ->toContain('href="https://help.example.com/store/aulas/primeiros-passos/vender"');
});

// Video route

it('streams the video on a signed URL, with Accept-Ranges', function () {
    $response = $this->get(videoUrlOf())->assertOk();

    expect($response->headers->get('Accept-Ranges'))->toBe('bytes')
        ->and($response->headers->get('Content-Type'))->toBe('video/mp4')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('answers a Range request with 206', function () {
    $response = $this->get(videoUrlOf(), ['Range' => 'bytes=0-99'])->assertStatus(206);

    expect($response->headers->get('Content-Range'))->toBe('bytes 0-99/2048');
});

it('refuses the video route without a valid signature', function () {
    $url = videoUrlOf();

    $this->get('/admin/help-api/video/'.OPEN)->assertForbidden();
    $this->get(preg_replace('/signature=[a-f0-9]+/', 'signature=abc', $url))->assertForbidden();
    // A valid signature is for one lesson only.
    $this->get(str_replace('abrir.md', 'vender.md', $url))->assertForbidden();
});

it('refuses an expired signature', function () {
    $url = URL::temporarySignedRoute('filament.admin.help-api.video', now()->subMinute(), ['path' => OPEN], absolute: false);

    $this->get($url)->assertForbidden();
});

it('keeps the video path inside the disk', function (string $path) {
    $url = URL::temporarySignedRoute('filament.admin.help-api.video', now()->addMinute(), ['path' => $path], absolute: false);

    $this->get($url)->assertNotFound();
})->with([
    'dot dot' => 'aulas/../../secret.md',
    'unknown lesson' => 'aulas/nao-existe.md',
    'a lesson the user may not see' => 'aulas/restrita/interna.md',
]);

it('answers 404 when the video file is missing on the disk', function () {
    $this->get(videoUrlOf('aulas/orfa/sem-ficheiro.md'))->assertNotFound();
});

it('gives a guest no video', function () {
    $url = videoUrlOf();
    auth()->logout();

    expect($this->get($url)->getStatusCode())->toBeIn([302, 401, 403]);
});

// Progress

it('saves the progress of the user and reads it back', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 30])
        ->assertOk()->assertExactJson(['percentage' => 30, 'seen' => false]);

    expect($this->getJson('/admin/help-api/progress')->assertOk()->json('progress'))->toBe([OPEN => ['percentage' => 30, 'seen' => false]]);

    expect(LessonProgress::query()->count())->toBe(1);
});

it('only lets the percentage go up (milestones can arrive out of order)', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 60])->assertOk();
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 20])
        ->assertOk()->assertJson(['percentage' => 60]);

    expect(LessonProgress::query()->count())->toBe(1);
});

it('counts a lesson as seen from 90 %, at 100 % or with "Mark as watched"', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 80])->assertJson(['seen' => false]);
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 90])->assertJson(['seen' => true]);
    $this->postJson('/admin/help-api/progress', ['path' => SELL, 'percentage' => 20, 'seen' => true])->assertJson(['percentage' => 20, 'seen' => true]);
});

it('keeps seen_at once the lesson is seen', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 100])->assertOk();
    $first = LessonProgress::query()->first()->seen_at;

    $this->travel(5)->minutes();
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 100])->assertJson(['seen' => true]);

    expect(LessonProgress::query()->first()->seen_at->equalTo($first))->toBeTrue();
});

it('rejects a percentage out of range, a missing path and an unknown or hidden lesson', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 101])->assertUnprocessable();
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => -1])->assertUnprocessable();
    $this->postJson('/admin/help-api/progress', ['percentage' => 10])->assertUnprocessable();
    $this->postJson('/admin/help-api/progress', ['path' => 'aulas/nao-existe.md', 'percentage' => 10])->assertNotFound();
    $this->postJson('/admin/help-api/progress', ['path' => 'aulas/restrita/interna.md', 'percentage' => 10])->assertNotFound();

    expect(LessonProgress::query()->count())->toBe(0);
});

it('keeps the progress of each user apart', function () {
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 100])->assertOk();

    $other = TestUser::query()->create(['name' => 'Outra', 'email' => 'outra@example.com']);
    $this->actingAs($other);

    $this->getJson('/admin/help-api/progress')->assertExactJson(['progress' => []]);
    $this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 10])->assertJson(['percentage' => 10, 'seen' => false]);

    expect(LessonProgress::query()->count())->toBe(2);
});

it('gives a guest no progress', function () {
    auth()->logout();

    expect($this->postJson('/admin/help-api/progress', ['path' => OPEN, 'percentage' => 10])->getStatusCode())->toBeIn([302, 401, 403])
        ->and($this->getJson('/admin/help-api/progress')->getStatusCode())->toBeIn([302, 401, 403]);
});

// help:check

it('warns when the video of a lesson is missing on the disk', function () {
    $this->artisan('help:check')
        ->expectsOutputToContain('aulas/orfa/sem-ficheiro.md: the video [orfa/nao-existe.mp4] is missing on the disk [lessons]')
        ->expectsOutputToContain('0 error(s)')
        ->assertExitCode(0);
});

it('checks the videos on the disk named with videoDisk', function () {
    config(['filesystems.disks.outro' => ['driver' => 'local', 'root' => sys_get_temp_dir().'/filament-help-vazio']]);
    lessonPlugin()->videoDisk('outro');

    $this->artisan('help:check')
        ->expectsOutputToContain('aulas/primeiros-passos/abrir.md: the video [primeiros-passos/abrir.mp4] is missing on the disk [outro]')
        ->assertExitCode(0);
});

it('uses the generated JPEG as the player poster on a signed URL', function () {
    $disk = Storage::disk('lessons');
    $asset = 'primeiros-passos/abrir.mp4.poster.jpg';
    $disk->put($asset, 'JPEG');

    try {
        $plugin = lessonPlugin();
        $poster = $plugin->posterLink($plugin->getSource()->lesson(OPEN));

        expect($poster)->toContain('poster=1');
        $this->get('/admin/help/'.OPEN)->assertOk()->assertSee('poster=', false);
        $this->get($poster)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/admin/help-api/video/'.OPEN.'?poster=1')->assertForbidden();
    } finally {
        $disk->delete($asset);
    }
});
