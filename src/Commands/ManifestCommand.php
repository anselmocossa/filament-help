<?php

namespace Filament\Help\Commands;

use Filament\Help\Support\Manifest;
use Illuminate\Console\Command;

class ManifestCommand extends Command
{
    protected $signature = 'help:manifest';

    protected $description = 'Print, as JSON, the screens and component tags the panels have drawn';

    public function handle(): int
    {
        $this->line((string) json_encode(app(Manifest::class)->read(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
