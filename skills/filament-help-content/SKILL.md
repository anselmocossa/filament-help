---
name: filament-help-content
description: Write the .md files that feed the filament-help plugin (anselmocossa/filament-help) in a Filament panel: the text of the `?` on each button, field and column (hotspots), the guided tours of a screen, and the video lessons recorded by `help:record`. Use when asked to "explain the buttons of this screen", "add the ? help", "create a guided tour", "make a lesson video", "write the help for screen X", "record the lesson", or anything about the `.md` files read by filament-help.
---

# filament-help content

The plugin only reads `.md` files and shows them. Everything a user sees in the help panel comes from three kinds
of file, all in the folder of the panel's `LocalSource` (for example `resources/help` or, with `help:sync`, the
folder the help site fills):

| What the user sees | Kind of file | The key that makes it |
|---|---|---|
| A `?` on a button, field, column or entry, and its row in **Help topics** | article | `hotspots:` |
| "What is this app?" and the article cards in **Learning** | article | `screens:` |
| A **Guided tour** button in **Help topics** | tour | `tipo: visita` |
| A video card in **Learning**, with progress | lesson | `formato: aula` (+ `record:` to record it) |

Work in this order: find the tags of the screen, write the article with its hotspots, then the tour, then the
lesson. Check with `help:check` at the end.

## 1. Find the real tags of the screen. Never guess them

The plugin names every screen and component by itself:

| Where | Name | Example |
|---|---|---|
| Resource page | `{product}.{resource slug, / as .}.{key in getPages()}` | `store.cash-sessions.index` |
| Loose page | `{product}.pages.{slug}` | `store.pages.dashboard` |
| Form field | `{product}.{resource}.form.{name}` | `store.cash-sessions.form.opening_float` |
| Table column | `{product}.{resource}.table.{name}` | `store.cash-sessions.table.difference_total` |
| Action (button) | `{product}.{resource}.actions.{name}` | `store.cash-sessions.actions.create` |
| Infolist entry | `{product}.{resource}.infolist.{name}` | `store.cash-sessions.infolist.notes` |

The resource slug is Filament's, not the class name, and it can surprise (`customer-resource.customers`). Read the
names from the running app instead of building them by hand:

- Open the screen in the browser with the panel and run in the console
  `[...document.querySelectorAll('[data-help-screen],[data-help]')].map(e => (e.dataset.helpScreen || e.dataset.help) + ' | ' + e.textContent.trim().slice(0, 40))`.
  The first line is the screen, the others are the components with their visible label.
- Or run `php artisan help:manifest` after visiting the screens: it prints every screen and tag drawn so far.

Columns with a relation keep the dot (`table.cashRegister.name`). Actions repeated on each row (`actions.view`)
are one tag: the plugin points at the first one.

## 2. Explain each button, field and column (hotspots)

Put the texts in the article of the screen. One article per screen is the rule: the same file gives the full
article on the help site and the short texts of the `?`.

```yaml
---
title: Sessões de Caixa
description: "Uma sessão de caixa é o turno de trabalho de uma caixa registadora."
modulo: pos
acesso: publico
actualizado: 2026-12-04
screens: [store.cash-sessions.index, store.cash-sessions.create, store.cash-sessions.view, store.cash-sessions.edit]
hotspots:
  store.cash-sessions.actions.create: "Abre um turno novo: escolhe a caixa registadora e indica o valor inicial (fundo de troco)."
  store.cash-sessions.table.status: "Aberta enquanto o turno decorre; Fechada depois da contagem; Pendente Revisão quando a diferença precisa do gestor."
  store.cash-sessions.table.difference_total: "Total Real menos Total Esperado: positivo é sobra, negativo é falta."
  store.cash-sessions.form.opening_float: Dinheiro com que a gaveta começa o turno.
---

# Sessões de Caixa

The full article, in markdown.
```

Rules for hotspot texts:

- One or two short sentences, in the user's language, saying **what it is and when to use it**. Not the label
  again ("Estado: o estado" helps no one).
- Take the meaning from the article itself when it already explains it (a "Colunas da lista" table, a field list).
  Do not invent behaviour: if you do not know what a column shows, read the resource code (`table()`, `form()`).
- A hotspot of a form field serves Create and Edit at once: write `form.price` once.
- **Quote any value that has a colon** (`"Total Real menos Total Esperado: ..."`), or the YAML breaks.
- A tag with text in two files is a duplicate: `help:check` reports it. Keep each tag in one file.
- Only components present on the page get a row: a filter field shows only while the filter panel is open.

`screens:` makes the article "What is this app?" on those screens and puts it in the Learning cards of the same
`modulo`. A file with neither `screens` nor `hotspots` is ignored by the plugin (it may still be a page of the help
site).

## 3. Guided tour of a screen

A tour is a file of its own. It shows as a button under **Guided tour** in the **Help topics** tab of its screen.
Clicking it dims the page, rings each target in turn and shows "Step 1 of N" with Previous, Next and End.

```yaml
---
tipo: visita
title: Conferir as sessões de caixa
description: Onde se abre um turno e como se lê a diferença no fecho.
modulo: pos
screen: store.cash-sessions.index
steps:
  - target: store.cash-sessions.actions.create
    title: Abrir um turno
    text: "Comece aqui: escolha a caixa registadora e indique o valor inicial (o fundo de troco)."
  - target: store.cash-sessions.table.expected_total
    title: O que devia estar na gaveta
    text: O valor inicial mais as vendas em numerário do turno.
  - target: store.cash-sessions.table.difference_total
    title: A diferença
    text: "Contado menos esperado: é aqui que o gestor olha primeiro."
---
```

- `screen` is **one** screen (the tag of step 1), `steps` need a `target` each. A tour without them is an error.
- 4 to 7 steps, in the order the user works on the screen (top to bottom, left to right, then the main action).
- Each step: a title of 2 to 5 words and one sentence that says why it matters, not what it is called.
- A step whose target is not on the page is skipped at run time; `help:check` fails on a target that does not exist.
- Keep tours next to the article they come from (`pos/visitas/conferir-sessoes-caixa.md`). A help site that
  publishes the same folder must skip `tipo: visita` files: they are not pages.

## 4. Video lesson, recorded by `help:record`

A lesson is an article with `formato: aula` and a `video`. With a `record:` list the plugin records the video itself
on a running copy of the app: nobody touches the mouse, and when the screen changes you record again.

```yaml
---
title: Abrir uma sessão de caixa e encontrá-la na lista
description: "Abra uma sessão pelo painel e depois encontre-a na lista pela pesquisa."
modulo: pos
acesso: publico
actualizado: 2026-12-04
formato: aula
video: aulas/pos/abrir-e-encontrar-sessao.mp4
screens: [store.cash-sessions.index, store.cash-sessions.create]
record:
  # 1. Abrir a sessão
  - open: /cash-sessions
  - wait: 1
  - click: store.cash-sessions.actions.create
  - click: { selector: '[data-help="store.cash-sessions.form.cash_register_id"] .fi-select-input-btn' }
  - type: { target: store.cash-sessions.form.cash_register_id, text: POS9 }
  - click: { selector: '[data-help="store.cash-sessions.form.cash_register_id"] .fi-select-input-option:has-text("Caixa POS9")' }
  - type: { target: store.cash-sessions.form.opening_float, text: "1500" }
  - type: { target: store.cash-sessions.form.notes, text: Turno da manhã }
  - click: store.cash-sessions.actions.create
  - wait: 2
  # 2. Encontrá-la na lista
  - open: /cash-sessions
  - wait: 1
  - type: { target: { selector: ".fi-ta input[type=search]" }, text: POS9 }
  - wait: 3
---

## Passo a passo

1. Em **Sessões de Caixa**, clique em **Abrir Caixa**.
2. ...
```

The four actions:

| Step | What it does |
|---|---|
| `open: /path` | Goes to a page. **The path is relative to the panel** (`/cash-sessions`, not `/store/cash-sessions`). |
| `click: <target>` | Rings the element in green, then clicks it. |
| `type: { target: <target>, text: "..." }` | Empties the field if it has a value, then types letter by letter. A help tag of a field finds its input. |
| `wait: <seconds>` | Pauses (up to 30). Put `wait: 1` after `open`, `wait: 2` after a save, `wait: 3` at the end. |

A target is a help tag (`store.cash-sessions.actions.create`) or `{ button: "Label" }`, `{ text: "Visible text" }`,
`{ selector: "css" }`. Prefer help tags: they survive a change of label or language.

A Filament select takes three steps: open it (`click` on `.fi-select-input-btn` inside its tag), type to filter
(`type` on its tag) and pick the option (`click` on `.fi-select-input-option:has-text("...")`).

Rules for the script:

- Use data that exists on the copy you record on, and data that can be created again: a unique code (SKU,
  barcode, a register that may only have one open session) fails the second time. Clean up before re-recording.
- Quote numbers (`text: "1500"`) and any text with a colon.
- Keep it under a minute: one task per lesson. The body under the header is the written step by step of the same
  task, for those who prefer to read.
- Do not write `duracao`: the command writes it after recording.

Record on a local or QA copy, never in production (the command refuses), with a test account:

```bash
php artisan help:record aulas/pos/abrir-e-encontrar-sessao.md --panel=store --user=test@example.com --url=http://demo.localhost:8000
```

It needs Node, Playwright and ffmpeg. With `--chromium`, give the `chrome-headless-shell` binary: the full Chrome
leaves a grey band at the bottom of the video. The `.mp4` goes to the video disk (`videoDisk()`, `aulas` by default)
at the `video` path. Then look at two or three frames of the video before calling it done:

```bash
ffmpeg -loglevel error -ss 10 -i storage/app/aulas/aulas/pos/abrir-e-encontrar-sessao.mp4 -frames:v 1 frame-10.jpg
```

A **course** is a folder of lessons with a `meta.json` listing their order:
`{"title": "Começar no POS", "pages": ["abrir-caixa", "vender-e-imprimir"]}`.

## 5. Check before you finish

```bash
php artisan help:check --panel=store
```

It fails on screens, targets and tags that do not exist, on unreadable YAML and on a `video` path that leaves the
disk; it warns on duplicates and missing videos. Then open the screen, click the `?` in the top bar and look:

- **Help topics**: "What is this app?", the **Guided tour** buttons and one row per `?`. Click a row: the callout
  must show your text.
- Start the tour and go through every step.
- **Learning**: the lesson card with its duration; open it and play it.

## Common keys

| Key | Where | Meaning |
|---|---|---|
| `title`, `description` | all | Card title and one-line summary |
| `modulo` | all | Groups the Learning cards; shown under the article title |
| `acesso` | all | `publico` is shown to everyone; anything else needs `visibleUsing()` |
| `funcoes` | article | Who it is for (`[Caixa, Gestor]`); empty means every role |
| `aviso` | article | A warning box above the text |
| `actualizado` | article, lesson | Date, `YYYY-MM-DD` |
| `screens` | article, lesson | Screens where it appears |
| `hotspots` | article | `tag: text` for each `?` |
| `tipo: visita`, `screen`, `steps` | tour | A guided tour |
| `formato: aula`, `video`, `duracao`, `record` | lesson | A video lesson and its recording script |
