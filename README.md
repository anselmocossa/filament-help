# Filament Help

In-panel help for Filament v4 and v5, in the spirit of the "help topics" of SAP Fiori. A `?` button in the topbar opens a
side panel with the topics of the current screen, **Help available** puts `?` dots on fields, columns and
actions, and **Guided tour** walks the screen step by step. All the text comes from `.md` files: the plugin only
reads, tags and shows.

- No change to your resources: the plugin tags fields, columns, actions and entries by itself.
- Colours only from Filament's colour variables (`success` for the help, `gray` for the rest), so your theme wins.
  Dark mode works.
- One small CSS file and one small script, served by `FilamentAsset`. No npm dependency.
- Markdown is rendered with no raw HTML. Article and image paths cannot leave the help folder.

## Screenshots

![The topics panel](art/topics-panel.png)
*The "Help topics" panel: search, Help available, Guided tour, the topics of the screen and related articles.*

![Help mode](art/help-mode.png)
*Help available: the green banner, `?` dots only where there is text, and the popover with "Learn more".*

![Guided tour](art/guided-tour.png)
*Guided tour: dim overlay, highlighted field, "Step 1 of 4", previous, next and end.*

![Article](art/article.png)
*An article inside the panel, with the table of contents and related articles.*

## Installation

```bash
composer require anselmocossa/filament-help
php artisan filament:assets
```

```php
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;

$panel->plugin(
    FilamentHelpPlugin::make()
        ->product('store')
        ->source(LocalSource::make(base_path('docs/ajuda/store')))
);
```

## Options

```php
FilamentHelpPlugin::make()
    ->product('store')                                   // first part of every screen and tag; default: the panel id
    ->source(LocalSource::make($folder)->name('Help'))   // where the .md files are
    ->articleUrl(fn (Article $a) => 'https://help.example.com/'.$a->path) // open outside the panel
    ->visibleUsing(fn (Article $a, $user) => true)       // who sees each article
    ->helpMode()                                         // the ? dots; on by default
    ->guidedTour()                                       // the tours; on by default
    ->manifest();                                        // record the tags drawn (see help:check); on by default
```

Without `visibleUsing()` only articles with `acesso: publico` (or no `acesso`) are shown. With it, the closure
decides for every article.

## How screens and components are named

| Where | Attribute | Name | Example |
|---|---|---|---|
| Resource page | `data-help-screen` | `{product}.{resource slug, / as .}.{key in getPages()}` | `store.products.edit` |
| Loose page | `data-help-screen` | `{product}.pages.{slug}` | `store.pages.dashboard` |
| Form field | `data-help` | `{product}.{resource}.form.{name}` | `store.products.form.price` |
| Table column | `data-help` | `{product}.{resource}.table.{name}` | `store.products.table.stock` |
| Action | `data-help` | `{product}.{resource}.actions.{name}` | `store.products.actions.qrcode` |
| Infolist entry | `data-help` | `{product}.{resource}.infolist.{name}` | `store.products.infolist.sku` |

Relation managers use `{product}.{resource}.{relationship}.form.{name}` (and `.table.`, `.actions.`).
Components of loose pages use `{product}.pages.{slug}.form.{name}`. Components without a page (a widget, for
instance) are not tagged. A panel without the plugin gets nothing.

```php
TextInput::make('sku')->help('store.products.form.code'); // fixed name
TextInput::make('internal_note')->help(false);            // no tag
```

Note: the tag is added with `extraFieldWrapperAttributes(..., merge: true)` (and the same for columns, actions and
entries). If your own code calls `extraFieldWrapperAttributes([...])` without `merge: true` on a field, that call
replaces the tag. Pass `merge: true`.

## The .md files

```yaml
---
title: Create a product
description: One line, shown in the topics panel.
modulo: Sales                      # "Related" lists the articles of the same module
acesso: publico                    # anything else needs visibleUsing()
actualizado: 2026-12-04
screens: [store.products.create, store.products.edit]   # where it appears in "Help topics"
hotspots:                          # the text of each ? dot
  store.products.form.price: Price with VAT, as the customer pays it.
---

# Create a product

The full article, in markdown.
```

A file with neither `screens` nor `hotspots` is ignored by the plugin. A hotspot applies to every screen of
the same resource (`form.price` serves Create and Edit). Quote a value that has a colon.

Tours are files of their own:

```yaml
---
tipo: visita
title: Create the first product
screen: store.products.create
steps:
  - target: store.products.form.name
    title: Name the product
    text: It is the name shown in the POS and on invoices.
---
```

Images next to an article (`![x](img/form.png)`) and links to other articles (`[x](stock.md)`) are resolved
against the folder of the article and rewritten to the routes of the plugin.

## Commands

```bash
php artisan help:check --panel=admin   # exit code 1 on errors
php artisan help:manifest              # the tags the panel has drawn, as JSON
```

- Errors: a `screens`/`screen` that does not exist, the same tag with text in two files, invalid YAML.
- Warnings: a hotspot or tour target that is not in the manifest, a screen with no help.
- The manifest (`storage/app/filament-help/manifest.json`) is written while pages render, only when a new tag
  appears. Open the pages of the panel before relying on the component warnings.

## Sources

`LocalSource` keeps a cached index and rebuilds it when any file of the folder changes, so an edited `.md` shows
up with no cache to clear. To use another source, implement `Filament\Help\Contracts\HelpSource`
(`topicsFor`, `hotspotsFor`, `toursFor`, `article`, `search`).

## Testing

```bash
composer install
vendor/bin/pest
vendor/bin/pint
```

## License

MIT.
