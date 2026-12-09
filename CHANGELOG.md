# Changelog

All notable changes to `anselmocossa/filament-help` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [2.4.0] - 2026-12-09

### Added

- `api()`: the help as JSON for an app outside the panel (a desktop or mobile app of the same Laravel app). Routes
  for the help of a screen, an article or a lesson as HTML, search, progress, votes and the markdown, with the
  middleware you give (Sanctum, for example), and signed routes for the images and the videos. Links between
  articles come as `help:{path}`. Works with `route:cache`.
- The items of the Learning tab and of the search, and the hotspots, carry the `path` of their article.
- `apiSource()` and `apiSyncFrom()`: the API can serve a help of its own, for an app whose screens are not the panel's.
  The API reads only that source, with its own product name; the panel keeps its help, and `help:sync` brings both.
- `LocalSource::everyArticle()`: every `.md` of the folder is an article, also the ones without screens or hotspots,
  for a folder written for one app (its index and its links then reach every page).
- A module written as the name of its folder (`modulo: restauracao`) shows, in the line under the title, the title of
  that folder's `meta.json` ("Restauração").

### Changed

- The person of a request is read in one place (`HelpRequest`): the user of the panel guard on the panel, the user
  of the guard that authenticated the request on the API. Visibility, progress and votes use it.
- The index, the line under the title and the course of a lesson are built by `ArticleData`, shared by the article
  page and the API.

## [2.3.1] - 2026-12-07

### Fixed

- The dots of the topbar no longer sit above the top of the window. A dot is drawn above the centre of a button only
  when there is room for it there, otherwise on its top right corner, and every dot is kept 2px inside the window on
  all sides.

## [2.3.0] - 2026-12-07

### Added

- Help for every screen: an article with `screens: ['*']` covers the screens with no article of their own, its
  hotspots apply everywhere, after those of the screen, and it closes the Learning list. A tour with `screen: '*'` is offered on every screen,
  after the screen's own tours.
- The topbar items are tagged in the browser: `{product}.topbar.search`, `.notifications`, `.user-menu`,
  `.sidebar` and `.help`. `help:check` knows them.

### Changed

- A page at the root of the panel is named `{product}.pages.home` instead of `{product}.pages.`.

## [2.2.0] - 2026-12-06

### Added

- `help:record` generates a JPEG poster from the recorded video for the lesson player. Set `poster_at` to choose
  the frame, or use `--poster-only` to generate posters from existing videos.

## [2.1.1] - 2026-12-06

### Fixed

- Standalone lessons show their duration without a course position.

## [2.1.0] - 2026-12-06

### Added

- `help:record` can show the real sign-in form using a `login` step. The optional `continue` target supports forms
  that ask for the email before showing the password.
- A `see` step checks that the expected element is visible before continuing the recording.

## [2.0.0] - 2026-12-06

The keys you write are English, for every language of help. The text stays in yours.

### Changed

- Header keys and values in English: `type: tour`, `format: lesson`, `module`, `access: public|account`, `updated`,
  `duration`, `roles`, `notice`, and `say:` for the sentence of a `help:record` step. The Portuguese keys of 1.x
  (`tipo: visita`, `formato: aula`, `modulo`, `acesso: publico|conta`, `actualizado`, `duracao`, `funcoes`, `aviso`,
  `diz`) still work; the English key wins when a file has both. `help:record` keeps `duracao:` in a file that has it.
- **Breaking:** `Article`, `Lesson` and `Tour` properties are English: `module`, `access` (`public`, `account`),
  `roles`, `notice`. Update a `visibleUsing()` or `articleUrl()` closure that reads `$article->acesso` and the rest.
- **Breaking:** the default video disk is `lessons` (was `aulas`). Keep the old disk with `->videoDisk('aulas')`.
- The index cache key moves to `v5`.

### Added

- `pt_BR` translation.

## [1.4.0] - 2026-12-06

### Added

- `help:record` speaks: a step takes a sentence with `diz:` (or `say:`), and a step with only `diz:` is a pause with a
  sentence. `--voice` (or `FILAMENT_HELP_VOICE`) is the command that writes `{text}` to the sound file `{out}`. Each
  step waits for its sentence to end, and ffmpeg lays the sentences on the video where their steps began (AAC sound).
- The recording looks like a person at work: a drawn mouse pointer glides to each element on a curve, rests on it and
  clicks with a ripple; the page scrolls smoothly and the typing has an uneven, human pace. This replaces the green
  ring around the element.

## [1.3.1] - 2026-12-06

### Added

- `data-help-label` names an element in the panel and on its `?`, ahead of the field label, `aria-label` and the text.
  For an element whose text is long (a tile with its number and trend), without changing what a screen reader hears.

## [1.3.0] - 2026-12-05

### Added

- Tour steps take `always: true`: a step whose element is not on the screen shows centred, with no highlight,
  instead of being skipped. The index cache key moves to `v4`, so the old index is not reused.

## [1.2.4] - 2026-12-05

### Fixed

- `help:check` no longer reports false errors for the `meta.json` of a folder of articles: a `meta.json` whose
  folder has no lessons is not taken for a course. The index cache key moves to `v3`, so the old index is not reused.

## [1.2.3] - 2026-12-04

### Fixed

- One `?` per tag: an action repeated on every row of a table (view, edit) gets its dot on the first visible row
  only, instead of one dot per row.

## [1.2.2] - 2026-12-04

### Fixed

- Dark mode: the search box of **Help topics** is dark like the panel, instead of a light grey block.
- Dark mode: the lines of the panel, the borders of the tour buttons and the muted texts no longer turn white in
  panels whose theme lightens the middle greys (`--gray-500` to `--gray-700`). The plugin now derives them from
  `--gray-800`.
- The **End** button of the tour is a plain text link in both modes, with no border or fill.

## [1.2.1] - 2026-12-04

### Documentation

- A skill for coding agents, `skills/filament-help-content/SKILL.md`: how to write the `.md` of the `?` texts
  (hotspots), the guided tours and the video lessons recorded by `help:record`, and how to check them.

## [1.2.0] - 2026-12-04

### Added

- `help:sync` and `syncFrom($url, $token)`: download the help of a panel from a help site (a zip of the `.md` files,
  their `meta.json` and their images) into the folder of its LocalSource. Only safe paths with help extensions are
  unpacked, the folder is swapped in one move and the current one is kept when the site fails or sends nothing.

### Changed

- The guided tours of the screen are in the **Help topics** tab, under "What is this app?", next to the `?` topics
  they explain. The **Learning** tab keeps the lessons and the articles.

### Fixed

- `help:record` empties a field that already has a value before typing, so the video shows "1500" and not "01500".
- The article page no longer breaks tools that build the pages of a panel without a request (Filament Shield deriving
  permissions): without a path it has no article, and without a current panel it uses the first panel with the plugin.

## [1.1.2] - 2026-12-04

### Documentation

- Added a security policy with a private reporting contact.
- Updated the README cover to show a full screenshot of the plugin in use.

## [1.1.1] - 2026-12-04

### Added

- Example lesson "Do cliente à encomenda": one `record:` list that goes through three resources (creates a
  customer, a product and an order for them), with its recorded video.
- README: an animated example of a recorded lesson and the complete `.md` of the three-resource lesson, with how to
  drive a Filament select from `record:`.

## [1.1.0] - 2026-12-04

### Added

- `help:record`: records lesson videos from a `record:` list in the lesson `.md` (open, click, type, wait; targets
  by help tag, button label, text or CSS selector). Runs a headless Playwright browser on the running app, cuts and
  converts with ffmpeg, saves the `.mp4` on the video disk and writes `duracao` back. Signs in through a signed,
  one-use URL; refuses to run in production.
- The example lessons carry their `record:` script and were recorded with the command.

## [1.0.1] - 2026-12-04

### Changed

- README images use absolute URLs, so they show on Packagist.
- The example lesson videos are real recordings of the demo (registering and searching a customer) instead of a
  test pattern; durations updated, lesson screenshots retaken.

## [1.0.0] - 2026-12-04

### Added

- Colours: `color()` for the help (buttons, selected topic, callout header, tour, badges), `hotspotColor()` for the
  ? dots and `panelColor()` for the dark panel and the callout. Each takes a panel colour name, a Filament palette
  or its name, or a CSS colour. Written as CSS variables (`--fh-accent-*`, `--fh-dot-*`, `--fh-panel-*`) only when
  changed.
- The article page is now a copy of the TED Help centre one: breadcrumb, toolbar (index and "Nesta página"
  collapse, "Copiar ligação", "Partilhar", "Descarregar" with PDF, `.md` and "Copiar o texto"), the "Índice" tree,
  title, meta line, prev/next, "Nesta página" with a line and dot that follow the scroll, and the "Foi útil?" card.
  Light and dark with Filament variables, print CSS for the PDF.
- Votes: the migration `filament_help_votes` (loaded and publishable) and the route `help-api/votes`.
- The route `help-api/markdown/{path}` for the `.md` download and "Copiar o texto" (public articles only).
- `productName()`, the `funcoes` and `aviso` front matter, and folder `meta.json` (`title`, `pages`, `...`,
  `---Sep---`) for the index tree; `InspectableSource::folders()`.
- Heading ids with the GitHub slug rules, heading anchors, copy buttons on code and scrollable tables.
- A rich example article (`clientes/conta-corrente.md`) linked to a demo screen.

- Video lessons ("aulas"), in the format of the TED Help centre: `.md` files with `formato: aula`, `video`,
  `duracao`, `modulo`, `acesso` and optional `screens`, grouped in courses by a `meta.json` with `pages`.
  Cards in the Learning tab (play icon, title, description, duration, a check once watched) in course order, for the
  screens they name and the screens of the same `modulo`.
- The lesson page inside the panel, on the same route as the articles: a 16:9 player, "Mark as watched" or the
  "Watched" badge, "Next", the body in markdown and the course path ("Percurso") with "N of M watched".
- `videoDisk()` and `videoUrl()` (a base URL or a Closure). Without `videoUrl()` the video is served from the disk on
  a temporary signed route (redirect when the disk signs its own URLs, otherwise streamed with `Accept-Ranges`),
  confined to the disk.
- Progress per user: the migration `filament_help_lesson_progress` (loaded and publishable), the routes
  `help-api/progress` (read and save), a save at every 10 % milestone and at the end, and "Mark as watched".
- `help:check` warns about a lesson video missing on the disk and fails on an invalid lesson.
- `articleUrl()` applies to lessons too.
- `articleUrl()` is optional and takes a base URL string (the article path without `.md` is added to it), a
  Closure, or null; without it articles open in the plugin's own page inside the panel.
- Help inside Filament v4 and v5 panels, read from `.md` files: `FilamentHelpPlugin::make()` with `product()`,
  `source()`, `articleUrl()`, `visibleUsing()`, `helpMode()`, `guidedTour()` and `manifest()`.
- Tags: every screen of the panel gets `data-help-screen`, and fields, columns, actions and infolist entries get
  `data-help`, with no change to the resources. `->help('fixed.id')` and `->help(false)` on those components.
- `LocalSource`: a folder of `.md` files with a YAML header (`screens`, `hotspots`, `modulo`, `acesso`,
  `actualizado`), tours as files with `tipo: visita`, a cached index that follows the files' modification times,
  and a simple search.
- The `?` icon button in the topbar and a dark side panel docked at the right edge, in the style of the in-app help
  of SAP Fiori. It pushes the page, collapses to a vertical rail (close, Help topics, Learning, collapse) and
  remembers open, collapsed and tab in `sessionStorage`.
- Help topics tab: search, an outlined "What is this app?" button that opens the first article of the screen, and one
  row per `?` present on the screen. Rows and `?` dots select each other and open a callout (green header,
  "Definition", text, "Learn more" when the hotspot comes from an article).
- Learning tab: "Learning center" and "Community" buttons (`learningCenterUrl()` and `communityUrl()`, each a string,
  a Closure or null; hidden without a URL) and cards for the guided tours of the screen and the articles of the same
  module, each with a "Share by email" `mailto:` link.
- `?` dots on the fields, columns and actions that have text, turned on by opening the panel on the Help topics tab.
  Dots of buttons and links sit centred above them; the selected one has a dashed ring.
- Guided tour: dim overlay, highlighted target, "Step N of M", previous, next, finish and end. Steps whose target
  is not on the screen are skipped.
- Article page inside the panel (`/{panel}/help/{path}`) and an image route confined to the source folder.
- `help:check` (exit code 1 on unknown screens, tags with text in two files and invalid YAML) and `help:manifest`.
- Translations in `pt`, `pt_PT` and `en`.
