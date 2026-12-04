# Filament Help

In-panel help for Filament v4 and v5, in the spirit of the in-app help of SAP Fiori. A `?` icon in the topbar opens a
dark panel docked at the right edge: the **Help topics** tab lists the `?` dots of the screen, the **Learning** tab
offers the guided tours and the articles of the same module. All the text comes from `.md` files: the plugin only
reads, tags and shows.

- No change to your resources: the plugin tags fields, columns, actions and entries by itself.
- The panel pushes the page (no backdrop), can collapse to a thin rail and remembers its state during the session.
- Colours only from Filament's colour variables (`gray` for the dark panel, `success` for the help), so your theme wins.
- One small CSS file and one small script, served by `FilamentAsset`. No npm dependency.
- Markdown is rendered with no raw HTML. Article and image paths cannot leave the help folder.

## Screenshots

![Help topics](art/topics-panel.png)
*Help topics tab: search, "What is this app?", one row per `?` of the screen. The selected row turns green and opens
the callout on the field, and the other way round.*

![Learning](art/learning-panel.png)
*Learning tab: Learning center and Community buttons, then the guided tours and articles of the module, each with a
"Share by email" link.*

![Collapsed panel](art/collapsed.png)
*Collapsed to the rail: the page gets the space back and the `?` dots stay visible.*

![Guided tour](art/guided-tour.png)
*Guided tour: dim overlay, highlighted field, "Step 1 of 4", previous, next and end.*

![Article](art/article.png)
*An article inside the panel, with the table of contents and related articles.*

## How the panel works

- **Topbar `?`**: a plain outline icon button, like the other topbar icon buttons. It opens and closes the panel.
- **Rail** (right edge, top to bottom): close, Help topics, Learning, collapse. The active tab has a green bar.
  Close removes the panel and the dots. Collapse keeps only the rail.
- **Opening the panel turns the `?` dots on** while the Help topics tab is active (open or collapsed). In the
  Learning tab they are hidden. There is no separate switch and no banner.
- **Help topics**: search (filters the list), "What is this app?" (opens the first article of the screen; hidden
  when there is none) and one row per `?` present on the screen. Clicking a row, or a `?` on the page, selects both
  and opens the callout (heading "Definition", the text and, when it comes from an article, "Learn more"). Esc
  closes the callout.
- **Learning**: the "Learning center" and "Community" buttons (hidden without a URL), then cards for the guided
  tours of the screen (click to start; the panel collapses so the tour is visible) and the articles of the same
  `modulo`. The envelope on each card is a `mailto:` link ("Share by email").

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
    ->articleUrl('https://help.example.com/store')        // optional: open articles on your help site
    ->visibleUsing(fn (Article $a, $user) => true)       // who sees each article
    ->learningCenterUrl('https://learn.example.com')     // "Learning center" button; null or omitted hides it
    ->communityUrl(fn () => 'https://community.example.com') // "Community" button; string, Closure or null
    ->helpMode()                                         // the ? dots; on by default
    ->guidedTour()                                       // the tours; on by default
    ->manifest();                                        // record the tags drawn (see help:check); on by default
```

`articleUrl()` is optional. Without it, "What is this app?", "Learn more" and the learning cards open the
article in the plugin's own page inside the panel. With a string, they open on your help site: the article path
without `.md` is added to the base (`clientes/registar-cliente.md` gives
`https://help.example.com/store/clientes/registar-cliente`). With a Closure you build each URL yourself, and
returning null keeps that article inside the panel.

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
