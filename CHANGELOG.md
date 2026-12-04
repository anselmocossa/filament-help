# Changelog

All notable changes to `anselmocossa/filament-help` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-04

### Added

- Help inside Filament v4 and v5 panels, read from `.md` files: `FilamentHelpPlugin::make()` with `product()`,
  `source()`, `articleUrl()`, `visibleUsing()`, `helpMode()`, `guidedTour()` and `manifest()`.
- Tags: every screen of the panel gets `data-help-screen`, and fields, columns, actions and infolist entries get
  `data-help`, with no change to the resources. `->help('fixed.id')` and `->help(false)` on those components.
- `LocalSource`: a folder of `.md` files with a YAML header (`screens`, `hotspots`, `modulo`, `acesso`,
  `actualizado`), tours as files with `tipo: visita`, a cached index that follows the files' modification times,
  and a simple search.
- The `?` button, the "Help topics" side panel with search, topics, related articles and the name of the source.
- Help mode: `?` dots on the fields, columns and actions that have text, with a popover and "Learn more".
- Guided tour: dim overlay, highlighted target, "Step N of M", previous, next, finish and end. Steps whose target
  is not on the screen are skipped.
- Article page inside the panel (`/{panel}/help/{path}`) and an image route confined to the source folder.
- `help:check` (exit code 1 on unknown screens, tags with text in two files and invalid YAML) and `help:manifest`.
- Translations in `pt`, `pt_PT` and `en`.
