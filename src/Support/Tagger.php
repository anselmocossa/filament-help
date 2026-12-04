<?php

namespace Filament\Help\Support;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Help\FilamentHelpPlugin;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Columns\Column;

/**
 * Stamps fields, columns, actions and infolist entries with a `data-help`
 * attribute (RF-01). The attribute is worked out when the component renders,
 * from the Livewire page it sits in, so no resource needs to change.
 */
class Tagger
{
    public const KINDS = ['form', 'table', 'actions', 'infolist'];

    /**
     * Hooks the stamp into every component class of the four kinds.
     */
    public static function install(): void
    {
        Field::configureUsing(function (Field $field): void {
            $field->extraFieldWrapperAttributes(
                fn (mixed $livewire): array => self::attributes($field, 'form', $livewire),
                merge: true,
            );
        });

        Column::configureUsing(function (Column $column): void {
            $column->extraHeaderAttributes(
                fn (mixed $livewire): array => self::attributes($column, 'table', $livewire),
                merge: true,
            );
        });

        Action::configureUsing(function (Action $action): void {
            $action->extraAttributes(
                fn (mixed $livewire): array => self::attributes($action, 'actions', $livewire),
                merge: true,
            );
        });

        Entry::configureUsing(function (Entry $entry): void {
            $entry->extraEntryWrapperAttributes(
                fn (mixed $livewire): array => self::attributes($entry, 'infolist', $livewire),
                merge: true,
            );
        });
    }

    /**
     * ->help('some.id') fixes the tag of a component, ->help(false) takes it out.
     * The override goes first in the list of attributes, and the first value
     * of an attribute wins when Filament merges them.
     */
    public static function macros(): void
    {
        Field::macro('help', function (string|false|null $tag = null): static {
            array_unshift($this->extraFieldWrapperAttributes, fn (mixed $livewire): array => Tagger::override($this, 'form', $tag, $livewire));

            return $this;
        });

        Column::macro('help', function (string|false|null $tag = null): static {
            array_unshift($this->extraHeaderAttributes, fn (mixed $livewire): array => Tagger::override($this, 'table', $tag, $livewire));

            return $this;
        });

        Action::macro('help', function (string|false|null $tag = null): static {
            array_unshift($this->extraAttributes, fn (mixed $livewire): array => Tagger::override($this, 'actions', $tag, $livewire));

            return $this;
        });

        Entry::macro('help', function (string|false|null $tag = null): static {
            array_unshift($this->extraEntryWrapperAttributes, fn (mixed $livewire): array => Tagger::override($this, 'infolist', $tag, $livewire));

            return $this;
        });
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(object $component, string $kind, mixed $livewire): array
    {
        $plugin = self::plugin();

        if ($plugin === null) {
            return [];
        }

        $scope = Screens::scopeFor($livewire, $plugin->getProduct());

        if ($scope === null || ! method_exists($component, 'getName')) {
            return [];
        }

        $name = Screens::dotted((string) $component->getName());

        if ($name === '') {
            return [];
        }

        return self::stamp($plugin, "{$scope}.{$kind}.{$name}", $kind);
    }

    /**
     * @return array<string, string|null>
     */
    public static function override(object $component, string $kind, string|false|null $tag, mixed $livewire): array
    {
        $plugin = self::plugin();

        if ($plugin === null || $tag === null) {
            return [];
        }

        if ($tag === false) {
            return ['data-help' => null];
        }

        $tag = Screens::dotted($tag);

        return $tag === '' ? [] : self::stamp($plugin, $tag, $kind);
    }

    /**
     * @return array<string, string>
     */
    protected static function stamp(FilamentHelpPlugin $plugin, string $tag, string $kind): array
    {
        if ($plugin->hasManifest()) {
            app(Manifest::class)->record($tag, $kind);
        }

        return ['data-help' => e($tag)];
    }

    protected static function plugin(): ?FilamentHelpPlugin
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null || ! $panel->hasPlugin(FilamentHelpPlugin::ID)) {
            return null;
        }

        /** @var FilamentHelpPlugin */
        return $panel->getPlugin(FilamentHelpPlugin::ID);
    }
}
