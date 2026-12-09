# Filament Help

<img src="https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/plugin-cover.jpg" alt="Filament Help: contextual help and guided learning" class="filament-hidden">

In-panel help for Filament v4 and v5, in the spirit of the in-app help of SAP Fiori. A `?` icon in the topbar opens a
dark panel docked at the right edge: the **Help topics** tab offers the guided tours of the screen and lists its `?`
dots, the **Learning** tab offers the lessons and the articles of the same module. All the text comes from `.md` files: the plugin only
reads, tags and shows.

- No change to your resources: the plugin tags fields, columns, actions and entries by itself.
- The panel pushes the page (no backdrop), can collapse to a thin rail and remembers its state during the session.
- Colours only from Filament's colour variables (`gray` for the dark panel, `success` for the help), so your theme wins,
  and each can be changed with `color()`, `hotspotColor()` and `panelColor()`.
- One small CSS file and one small script, served by `FilamentAsset`. No npm dependency.
- Markdown is rendered with no raw HTML. Article and image paths cannot leave the help folder.

## Screenshots

![A lesson recorded by help:record](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/help-record.gif)
*A lesson video recorded by `help:record` from the `record:` steps of its `.md`: open the list, "Criar customer",
fill the form, "Criar". No one touched the mouse.*

![Help topics](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/topics-panel.png)
*Help topics tab: search, "What is this app?", one row per `?` of the screen. The selected row turns green and opens
the callout on the field, and the other way round.*

![Learning](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/learning-panel.png)
*Learning tab: Learning center and Community buttons, then the guided tours and articles of the module, each with a
"Share by email" link.*

![Collapsed panel](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/collapsed.png)
*Collapsed to the rail: the page gets the space back and the `?` dots stay visible.*

![Guided tour](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/guided-tour.png)
*Guided tour: dim overlay, highlighted field, "Step 1 of 4", previous, next and end.*

![Article](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/article.png)
*An article inside the panel, laid out like the TED Help centre: the toolbar inside the page columns, the "Índice"
tree on the left, the text, previous and next, and "Nesta página" with the "Foi útil?" card on the right. The help
panel starts closed on this page.*

![Custom colours](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/colors.png)
*The same screen with `->color('info')`, `->hotspotColor('#e11d48')` and `->panelColor('slate')`.*

![Article, dark mode](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/article-dark.png)
*The same page in dark mode, with the "Descarregar" menu open.*

![Lessons in the Learning tab](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/lessons-learning.png)
*Learning tab with video lessons: a play icon, title, description, duration and a check once watched.*

![Lesson page](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/lesson-seen.png)
*A lesson inside the panel: the player, "Mark as watched" or the "Watched" badge, "Next", and the course path on the
side with the progress.*

![Lesson page, dark mode](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/lesson-dark.png)
*The same page in dark mode: only Filament colour variables are used.*

## How the panel works

- **Topbar `?`**: a plain outline icon button, like the other topbar icon buttons. It opens and closes the panel.
- **Rail** (right edge, top to bottom): close, Help topics, Learning, collapse. The active tab has a green bar.
  Close removes the panel and the dots. Collapse keeps only the rail.
- **Opening the panel turns the `?` dots on** while the Help topics tab is active (open or collapsed). In the
  Learning tab they are hidden. There is no separate switch and no banner.
- **Help topics**: search (filters the list), "What is this app?" (opens the first article of the screen; hidden
  when there is none), the **Guided tour** buttons of the screen (click to start; the panel collapses so the tour is
  visible) and one row per `?` present on the screen. Clicking a row, or a `?` on the page, selects both
  and opens the callout (heading "Definition", the text and, when it comes from an article, "Learn more"). Esc
  closes the callout.
- **Learning**: the "Learning center" and "Community" buttons (hidden without a URL), then cards for the lessons
  and the articles of the same `module`. The envelope on each card is a `mailto:` link ("Share by email").

## Writing the help with an AI agent

The repository ships a skill for coding agents (Claude Code and others that read `SKILL.md`):
[`skills/filament-help-content`](skills/filament-help-content/SKILL.md). It teaches the agent to read the real tags of a
screen, write the text of each `?` (hotspots), a guided tour and a video lesson with its `record:` script, record it
with `help:record` and check it with `help:check`. Copy the folder to `.claude/skills/` in your project (or
`~/.claude/skills/`) and ask, for example, "explain the buttons of the orders screen" or "make a lesson that creates a
customer".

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
        ->source(LocalSource::make(base_path('docs/help')))
);
```

## Options

```php
FilamentHelpPlugin::make()
    ->product('store')                                   // first part of every screen and tag; default: the panel id
    ->source(LocalSource::make($folder)->name('Help'))   // where the .md files are
    ->articleUrl('https://help.example.com/store')        // optional: open articles on your help site
    ->visibleUsing(fn (Article $a, $user) => true)       // who sees each article
    ->videoDisk('lessons')                               // disk with the lesson videos; default 'lessons'
    ->videoUrl('https://cdn.example.com/lessons')           // optional: string base URL or Closure(Lesson): ?string
    ->learningCenterUrl('https://learn.example.com')     // "Learning center" button; null or omitted hides it
    ->communityUrl(fn () => 'https://community.example.com') // "Community" button; string, Closure or null
    ->color('info')                                      // buttons, selected topic, callout header, tour; default 'success'
    ->hotspotColor('#e11d48')                            // the ? dots on fields; default: color()
    ->panelColor('slate')                                // background of the help panel and the callout; default 'gray'
    ->helpMode()                                         // the ? dots; on by default
    ->guidedTour()                                       // the tours; on by default
    ->manifest()                                         // record the tags drawn (see help:check); on by default
    ->syncFrom('https://help.example.com/api/pacote/store', 'token') // where help:sync downloads the .md files
    ->api('api/help', ['api', 'auth:sanctum']);         // optional: the help as JSON for an app outside the panel
```

### Keeping the help on your help site (`help:sync`)

When the `.md` files live on a help site of their own, the panel keeps a copy in the folder of its LocalSource and
`help:sync` refreshes it. `syncFrom()` takes the URL of a zip with the `.md` files, their `meta.json` and their images,
and an optional token sent as a Bearer header (both may be Closures, read when the command runs).

```php
FilamentHelpPlugin::make()
    ->source(LocalSource::make(storage_path('app/help/store')))
    ->syncFrom(fn () => config('services.help.url'), fn () => config('services.help.token'));
```

```php
// routes/console.php
Schedule::command('help:sync')->everyFiveMinutes()->withoutOverlapping();
```

The command downloads the zip, unpacks only safe paths (no `..`, no absolute paths) with the extensions of help
files (`md`, `json`, `png`, `jpg`, `jpeg`, `gif`, `webp`, `svg`) and swaps the folder in one move, so the panel never
reads a half-written folder. When the site fails or sends no article, the current folder is kept.

`articleUrl()` is optional. Without it, "What is this app?", "Learn more" and the learning cards open the
article in the plugin's own page inside the panel. With a string, they open on your help site: the article path
without `.md` is added to the base (`clientes/registar-cliente.md` gives
`https://help.example.com/store/clientes/registar-cliente`). With a Closure you build each URL yourself, and
returning null keeps that article inside the panel.

### Clients outside the panel (`api()`)

A desktop or mobile app that talks to the same Laravel app can show the same help: the texts of the ? dots, the
tours, the lessons, the articles and the progress of the person. `api()` adds JSON routes under a prefix, with the
middleware you give (it must authenticate the person, with a Sanctum token for example). The routes have no closures,
so `route:cache` keeps them.

```php
FilamentHelpPlugin::make()
    ->api(prefix: 'api/v1/pos/help', middleware: ['api', 'auth:sanctum']);
```

| Route | What it gives |
|---|---|
| `GET {prefix}/context?screen=` | the help of a screen: `article` (path, title, url), `hotspots` (tag: text, path of the article, url), `tours` (with their steps), `lessons` (path, title, duration, seen, percentage), `articles`, `learningCenterUrl`, `communityUrl` |
| `GET {prefix}/article/{path}` | an article or a lesson: `html`, `toc`, `meta`, `notice`, `tree` (the branch of the index), `previous` and `next`, `url` to share it, `markdownUrl`; a lesson also has `lesson` (signed `video` and `poster`, `state`, `course`, `items`, `next`, `threshold`) |
| `GET {prefix}/search?q=` | `results`, each with its `path` |
| `GET` and `POST {prefix}/progress` | what the person has watched; it only goes up |
| `POST {prefix}/votes` | "Was this useful?" |
| `GET {prefix}/markdown/{path}` | the `.md` of a public article |
| `GET {prefix}/asset/{path}` and `{prefix}/video/{path}` | images and videos, on URLs signed for an hour, because an `<img>` or a `<video>` sends no token |

In the `html` of an article, a link to another article is `help:{path}`, for the app to open it itself, and the
images point at the signed asset route. The person of the request is the one of the guard that authenticated it,
so `visibleUsing()`, the progress and the votes are the same as in the panel. The routes are named
`filament-help.api.{panel}.*`.

When the app's screens are not the panel's, give the API a help of its own. The API then reads only that source (its
screens, tree, search and lessons) under its own product name, while the panel keeps its help. `help:sync` brings
both folders. `everyArticle()` makes every page of that folder an article, also the ones that belong to no screen
(by default a page without `screens` or `hotspots` is for the help centre only):

```php
FilamentHelpPlugin::make()
    ->source(LocalSource::make(storage_path('app/help/store')))
    ->syncFrom('https://help.example.com/package/store', $token)
    ->api(prefix: 'api/v1/pos/help', middleware: ['api', 'auth:sanctum'])
    ->apiSource(LocalSource::make(storage_path('app/help/store-pos-desktop'))->everyArticle(), productName: 'Store POS Desktop')
    ->apiSyncFrom('https://help.example.com/package/store-pos-desktop', $token);
```

### Colours

`color()`, `hotspotColor()` and `panelColor()` take any of:

- the name of a panel colour (`'primary'`, `'info'`, `'danger'`), which follows the panel's own palette;
- a Filament palette (`Color::Blue`) or the name of one (`'blue'`, `'slate'`);
- a CSS colour (`'#0f766e'`, `'rgb(15 118 110)'`), turned into a palette by Filament.

`color()` changes everything green in the help (the ring of the focused control, the selected topic, the callout
header, the "What is this app?" button, the tour and the badges). `hotspotColor()` changes only the ? dots and
follows `color()` when not set. `panelColor()` uses the shades 700 to 950 for the dark panel, its rail, its lines and
the callout. The plugin writes only the colours you change, as CSS variables in the panel head
(`--fh-accent-*`, `--fh-dot-*`, `--fh-panel-*`), so a theme can also set them in its own CSS.

Without `visibleUsing()` only articles with `access: public` (or no `access`) are shown. With it, the closure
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

A page at the root of the panel (a home page with an empty slug) is `{product}.pages.home`.

The items of Filament's topbar are tagged in the browser, since Filament draws them with no hook for an attribute:
`{product}.topbar.search`, `.topbar.notifications`, `.topbar.user-menu`, `.topbar.sidebar` (the button that opens
the sidebar) and `.topbar.help` (the `?` of the plugin). Use them as hotspots and tour targets like any other tag.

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
module: Sales                      # shown in the meta line under the title
roles: [Cashier, Manager]         # who the article is for (every role when empty)
notice: Only for the owner.         # optional callout above the text
access: public                     # anything else needs visibleUsing()
updated: 2026-12-04
screens: [store.products.create, store.products.edit]   # where it appears in "Help topics"
hotspots:                          # the text of each ? dot
  store.products.form.price: Price with VAT, as the customer pays it.
---

# Create a product

The full article, in markdown.
```

The header keys are English, whatever the language of your help. Help folders written for 1.x with Portuguese
keys (`tipo: visita`, `formato: aula`, `modulo`, `acesso: publico|conta`, `actualizado`, `duracao`, `funcoes`, `aviso`,
`diz`) still work; when a file has both, the English key wins.

A file with neither `screens` nor `hotspots` is ignored by the plugin. A hotspot applies to every screen of
the same resource (`form.price` serves Create and Edit). Quote a value that has a colon.

Tours are files of their own:

```yaml
---
type: tour
title: Create the first product
screen: store.products.create
steps:
  - target: store.products.form.name
    title: Name the product
    text: It is the name shown in the POS and on invoices.
  - target: store.products.form.stock
    title: Set the opening stock
    text: Open the Stock section to see this field.
    always: true
---
```

A step whose element is not on the screen is skipped, unless it has `always: true`: then it shows centred, with
no highlight. Use it for an element that only appears later (a field inside a modal, a button that shows once
the cart has lines) and say in the text where to find it.

### Help for every screen (`'*'`)

`screens: ['*']` makes an article the help of what every page shares: the topbar, the menu, the search, the user
menu. Its hotspots apply on every screen (listed after those of the screen), it closes the Learning list everywhere and, on a screen with no article
of its own (a home page, a report), it is the article of "Help topics" and of "What is this app?". A tour with
`screen: '*'` is offered on every screen, after the tours of the screen.

```yaml
---
title: How to move around the app
screens: ['*']
hotspots:
  store.topbar.search: Finds a record anywhere in the app.
  store.topbar.user-menu: Your profile, the light or dark theme and Sign out.
---
```

Quote the `*`: bare, YAML reads it as an alias. `help:check` accepts it and stops warning about screens with no
help, since every screen then has some.

An element of your own markup (a custom page, a widget) gets a `?` with a `data-help="..."` attribute of your choice.
The panel names it from its field label, its `aria-label` or its text; `data-help-label="..."` names it explicitly,
which helps when the text is long (a tile with a number and a trend).

Images next to an article (`![x](img/form.png)`) and links to other articles (`[x](stock.md)`) are resolved
against the folder of the article and rewritten to the routes of the plugin.

### The article page

`/{panel}/help/{path}` follows the article page of the TED Help centre, in Portuguese, with Filament colour
variables only (light and dark follow the panel):

- Breadcrumb (Início, product, folders, title), then a toolbar: collapse the index, "Copiar ligação", "Partilhar",
  "Descarregar" (PDF through the print dialog, `.md`, "Copiar o texto") and collapse "Nesta página".
- "Índice": the tree of the top folder of the article. A `meta.json` in a folder sets its `title` and the order of
  its `pages` (`...` is the rest, `---Title---` a separator); a folder with `index.md` opens that page.
- Title, the meta line ("Actualizado a ...", module, roles), the text with anchors on the headings, copy buttons on
  code blocks, previous and next, and "Nesta página" with a line and a dot that follow the scroll.
- "Foi útil?": Sim/Não, with a comment after Não. Votes go to the table `filament_help_votes` (one per user and
  article, the user id comes from the panel). Routes: `help-api/votes` (POST, throttled).
- `.md` and "Copiar o texto" are offered only for `access: public` articles, served by `help-api/markdown/{path}`.
- `FilamentHelpPlugin::make()->productName('Store')` names the product in the breadcrumb (default: the product slug).
- Lessons keep their layout: player, "Percurso" and the same bars.

## Lessons (video)

Video lessons are `.md` files with `format: lesson`, the same format as the TED Help centre. They show
in the Learning tab and open in the same page as the articles (`/{panel}/help/{path}`), with a player, the body
in markdown and the course path ("Percurso") on the side.

```yaml
---
title: Open the till
description: One line, shown on the card.
module: Sales                 # shows on the screens whose articles have the same module
access: public                # same rule as articles (visibleUsing())
format: lesson                # makes it a lesson
video: sales/open-the-till.mp4   # path on the video disk: relative, no `..`
duration: "1:03"              # shown on the card and under the player (quote it)
screens: [store.pos.index]    # optional: also shows on these screens
---

## Step by step

1. ...
```

A **course** is a folder with a `meta.json` that has `pages`, the order of its lessons (the file names without
`.md`). Lessons of the folder that it does not list follow, by path. A `meta.json` without `pages` is not a course.

```json
{"title": "Start at the POS", "description": "One whole shift.", "pages": ["open-the-till", "sell-and-print"]}
```

The cards of the Learning tab are in course order: first the lessons that name the screen in `screens`, together
with those of the same `module` as the screen's articles.

**Where the video comes from.** `videoDisk()` names a filesystem disk (default `lessons`) and `video` is a path on it.
Without `videoUrl()` the plugin serves the file from the disk on a temporary signed route of the panel
(`/{panel}/help-api/video/{lesson}`, valid for one hour, login required): a disk that can sign its own URLs (S3)
gets a redirect, a local disk is streamed with `Accept-Ranges` so the player can seek. With `videoUrl()` the
plugin only builds the URL: a string is a base URL (`https://cdn.example.com/lessons` plus the `video` path), a Closure
receives the `Lesson` and returns the URL (or null for the signed route).

**Progress.** Run `php artisan migrate`: the plugin loads the migration of the table `filament_help_lesson_progress`
(user, lesson path, percentage, `seen_at`; one row per user and lesson). To own the migration, publish it with
`php artisan vendor:publish --tag=filament-help-migrations`; the published one and the loaded one do not clash.
The player saves at every 10 % milestone and at 100 %; "Mark as watched" saves at once; from 90 % a lesson counts
as watched. The percentage only goes up. The routes are `GET help-api/progress` (what the user has watched) and
`POST help-api/progress` (`path`, `percentage`, `seen`). Without the migration the lessons still play, they just
do not remember anything.

`articleUrl()` applies to lessons too: a string base or a Closure sends the cards, the "Next" button and the
course path to your own help site (for TED, help.ted.co.mz), and the lesson page of the plugin is not used.

### Recording lessons with `help:record`

A lesson can carry its own script. `help:record` plays it in a headless browser on the running app, records the
screen, saves the `.mp4` on the video disk at the lesson's `video` path and writes `duration` back to the `.md`.
When a screen changes, record again: the lesson always shows the screen the customer has.

![Recorded by help:record](https://raw.githubusercontent.com/anselmocossa/filament-help/main/art/help-record.gif)

```yaml
record:
  - open: /shop/customers                                     # a path of the panel
  - click: { button: Criar customer }                          # a button or link, by its label
  - type: { target: shop.customers.form.name, text: Ana Exemplo }   # a help tag: the field of that tag
  - type: { target: { selector: ".fi-ta input[type=search]" }, text: Ana }
  - click: shop.customers.actions.create                       # a help tag
  - wait: 2                                                    # seconds, up to 30
```

A target is a help tag (the `data-help` the plugin draws), or `{ button: ... }`, `{ text: ... }` or
`{ selector: ... }`. The video looks like a person at work: a drawn mouse pointer glides to each element on a
curve, rests on it and clicks with a ripple, the page scrolls smoothly, and the typing has a human, uneven pace.
The recording starts on the first page that loads, at 1280x720.

#### A voice that explains each step

Give a step a sentence with `say:`: it is spoken while the step plays, and the step waits for the
sentence to end, so the video keeps a calm pace and the voice always matches the screen. A step with only `say:`
is a pause with a sentence.

```yaml
record:
  - open: /point-of-sale
    say: "This is the sales screen. Before you sell, open the till for your shift."
  - click: { button: Open till session }
    say: "Click Open till session."
  - say: "Done. The till is open."
```

The voice is any command that writes a sentence to a sound file: pass it with `--voice` (or the
`FILAMENT_HELP_VOICE` environment variable), with `{text}` for the sentence and `{out}` for the file, both quoted
for you. Each sentence is made before the browser starts and laid on the video at the moment its step began.

```bash
php artisan help:record lessons/pos/open-the-till --user=demo@example.com --voice="say -o {out} {text}"   # the Mac voice
```

A lesson with sentences and no voice is not recorded. Without sentences the video has no sound, as before.
The sentences are in the language of your help: the keys are English, the text is yours. Write numbers in
words ("one thousand five hundred") when the voice reads digits badly.

#### Lesson covers

`help:record` also saves a JPEG next to the video on the same disk, as `lesson.mp4.poster.jpg`.
It uses a real frame from 30% of the recording. To choose a specific frame, add `poster_at: 45`
to the lesson header, where the value is the time in seconds in the finished video.

To add covers to existing recordings without replaying the lesson or rewriting its Markdown:

```bash
php artisan help:record aulas/pos/abrir-caixa --panel=admin --poster-only
php artisan help:record --panel=admin --all --poster-only
```

Publish the JPEG with the video. When the JPEG is on the video disk, the in-panel player loads it
over the same signed media route as the video.

#### Show the sign-in screen

For a lesson that begins before signing in, open the panel login page and give the recorder its three form targets:

```yaml
record:
  - open: /login
  - login:
      email: { selector: 'input[type=email]' }
      password: { selector: 'input[type=password]' }
      submit: { button: Entrar }
  - see: { text: Workspace }
```

Pass the test account's email with `--user` and supply its password via the environment variable
`FILAMENT_HELP_RECORD_PASSWORD`. A script with a `login` step starts signed out and uses the real form
on camera. For an email-first form, add a `continue` target under `login` to reveal the password field.
The password is entered only into a password field on the app's origin.
A `see` step waits until its target is visible, and fails the recording if the expected screen never appears.

#### A complete lesson: from the customer to the order

This is the whole `.md` of a lesson of the demo,
[`aulas/encomendas/primeira-encomenda.md`](https://github.com/anselmocossa/filament-help/blob/main/resources/examples/help/aulas/encomendas/primeira-encomenda.md). Its
`record:` list goes through three resources: it creates a customer, then a product, then an order for that
customer with that product. The header is what `help:record` plays; the text after it is what the customer reads
under the video. `duration` was written by the command after recording (1:09).

````markdown
---
title: Do cliente à encomenda
description: "Registe um cliente, crie o produto e faça a primeira encomenda, num só percurso."
module: Loja
access: public
updated: 2026-12-04
format: lesson
video: encomendas/primeira-encomenda.mp4
duration: "1:09"
screens: [demo.shop.orders.create]
record:
  # 1. O cliente
  - open: /shop/customers
  - click: { button: Criar customer }
  - type: { target: demo.shop.customers.form.name, text: Carlos Mabunda }
  - type: { target: demo.shop.customers.form.email, text: carlos.mabunda@example.com }
  - click: { button: Criar }
  - wait: 1
  # 2. O produto
  - open: /shop/products
  - click: { button: Criar product }
  - type: { target: demo.shop.products.form.name, text: Capulana Tchova }
  - type: { target: demo.shop.products.form.price, text: "850" }
  - type: { target: demo.shop.products.form.old_price, text: "990" }
  - type: { target: demo.shop.products.form.cost, text: "500" }
  - type: { target: demo.shop.products.form.sku, text: TCH-0001 }
  - type: { target: demo.shop.products.form.barcode, text: "9780000000017" }
  - type: { target: demo.shop.products.form.qty, text: "40" }
  - type: { target: demo.shop.products.form.security_stock, text: "5" }
  - click: { selector: '[data-help="demo.shop.products.form.productCategories"] .fi-select-input-btn' }
  - type: { target: demo.shop.products.form.productCategories, text: aut illo }
  - click: { selector: '[data-help="demo.shop.products.form.productCategories"] .fi-select-input-option:has-text("aut illo amet")' }
  - click: { button: Criar }
  - wait: 1
  # 3. A encomenda
  - open: /shop/orders
  - click: { button: Criar order }
  - click: { selector: '[data-help="demo.shop.orders.form.customer_id"] .fi-select-input-btn' }
  - type: { target: demo.shop.orders.form.customer_id, text: Carlos }
  - click: { selector: '[data-help="demo.shop.orders.form.customer_id"] .fi-select-input-option:has-text("Carlos Mabunda")' }
  - click: { selector: '[data-help="demo.shop.orders.form.status"] label:has-text("New")' }
  - click: { selector: '[data-help="demo.shop.orders.form.currency"] .fi-select-input-btn' }
  - type: { target: demo.shop.orders.form.currency, text: Eur }
  - click: { selector: '[data-help="demo.shop.orders.form.currency"] .fi-select-input-option >> nth=0' }
  - type: { target: demo.shop.orders.form.street, text: Av. Julius Nyerere 1234 }
  - type: { target: demo.shop.orders.form.city, text: Maputo }
  - click: { button: Próximo }
  - click: { selector: '[data-help="demo.shop.orders.form.product_id"] .fi-select-input-btn' }
  - type: { target: demo.shop.orders.form.product_id, text: Capulana }
  - click: { selector: '[data-help="demo.shop.orders.form.product_id"] .fi-select-input-option:has-text("Capulana Tchova")' }
  - click: { button: Criar }
  - wait: 2
---

## Passo a passo

1. Em **Clientes**, crie o cliente com o nome e o correio electrónico.
2. Em **Produtos**, crie o produto com o preço, o código (SKU), o stock e a categoria.
3. Em **Encomendas**, clique em **Criar order**, escolha o cliente, o estado e a moeda, escreva a morada e
   clique em **Próximo**.
4. Escolha o produto e clique em **Criar**. A encomenda fica na lista com o estado **New**.
````

A select of Filament takes three steps: open it (`click` on its `.fi-select-input-btn`), type to filter (`type` on
its help tag, which finds the search box) and pick the option (`click` on `.fi-select-input-option:has-text(...)`).
The data must be new on each recording: a second run fails on the product, whose SKU and barcode are unique, unless
the product is deleted first or the app is a fresh copy.

```bash
php artisan help:record aulas/encomendas/primeira-encomenda --user=demo@example.com --url=http://localhost:8000
```

```bash
php artisan help:record aulas/clientes/registar-cliente --user=demo@example.com --url=http://localhost:8000
php artisan help:record --all --user=demo@example.com      # every lesson with a record: list
```

- Run it on a local or QA copy of the app, with a test account (`--user`, email or id) and its data. It refuses to
  run in production, and so does the sign-in route it uses: a signed URL, valid for 10 minutes and good for one
  use, so the command never handles a password.
- It needs Node, Playwright (`npm i -D playwright && npx playwright install chromium`) and ffmpeg. Options:
  `--node`, `--ffmpeg`, `--voice`, `--chromium` (a Chromium of your own: give the `chrome-headless-shell` binary, the full
  Chrome leaves a grey band at the bottom of the video), `--panel`; `FILAMENT_HELP_PLAYWRIGHT` may point to a
  Playwright package outside the project.
- The customer sees none of this: only the finished video in the Learning tab.

`help:check` warns when the video of a lesson is missing on the disk and fails on a `video` that is not a
relative path, a lesson with no `video`, or a course page that is not a lesson.

## Commands

```bash
php artisan help:check --panel=admin   # exit code 1 on errors
php artisan help:manifest              # the tags the panel has drawn, as JSON
php artisan help:record --all --user=demo@example.com   # record the lesson videos (see Lessons)
```

- Errors: a `screens`/`screen` that does not exist, the same tag with text in two files, invalid YAML, an invalid
  lesson (see Lessons).
- Warnings: a hotspot or tour target that is not in the manifest, a screen with no help, a lesson video missing
  on the disk.
- The manifest (`storage/app/filament-help/manifest.json`) is written while pages render, only when a new tag
  appears. Open the pages of the panel before relying on the component warnings.

## Sources

`LocalSource` keeps a cached index and rebuilds it when any file of the folder changes, so an edited `.md` shows
up with no cache to clear. To use another source, implement `Filament\Help\Contracts\HelpSource`
(`topicsFor`, `hotspotsFor`, `toursFor`, `article`, `search`); to inspect it with `help:check` and show lessons,
implement `InspectableSource` (which adds `lessons()`, `lesson()` and `folders()`, the `meta.json` of each folder).

## Testing

```bash
composer install
vendor/bin/pest
vendor/bin/pint
```

## License

MIT.
