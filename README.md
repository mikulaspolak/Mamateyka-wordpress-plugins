# Mamateyka Plugins

This repository contains WordPress plugins and website helper scripts created
for the Mamateyka website.

## Projects

- **Farske oznamy** — parish announcements and image galleries from Google Drive.
- **Umysly omsi** — standalone, database based Mass intentions and parish
  liturgical calendar (no Google Drive): public list `[umysly-svatych-omsi-nove]`,
  password protected console `[umysly-svatych-omsi-admin]` with a side
  navigation (bottom bar on mobile): *Kalendár omší* (editing of months),
  *Všeobecné úmysly* (intentions without a date: waiting / served, who and
  when, search, "load more"), *Štatistiky* (period selector, completed
  intentions, donations and averages, monthly charts, weekday / season /
  celebration / feast comparison, general-intention waiting times and a
  whole-history section; unknown donations are never counted as 0) and *Tlač*
  (printable A4 PDF of a chosen month, and an archive PDF
  of the general intentions celebrated in a month, with totals). CSV import /
  export (calendar and general intentions separately) and snapshots that also
  back up the general intentions (restore: calendar only, general only, or both).
  Each Mass can carry an internal note (CSV column `poznamka`): shown only in
  the editing page as a tooltip icon, never publicly and not in the PDF.
- **Knizica Mamateyka** — a small library catalogue and reservation plugin.
- **Hero Carousel Mini Plugin** — a carousel for selected website content.
- **Breakdance Elements by Miki** — custom Breakdance elements (section
  *Elements by Miki* in the editor): Memories (sk: Spomienky), Featured Image,
  Post Gallery, Google Calendar (sk: Google kalendár), Google Upcoming
  Events (sk: Google najbližšie udalosti), Toast (sk: Oznámenie) and
  Section Navigation (sk: Navigácia sekcií).
- **Breakdance Slovak UI** — Slovak translation of the Breakdance editor.
- **Website scripts** — search, gallery, navigation, and other
  custom website components.

The website (production: mamateyka.sk) is built with Breakdance. AI assistants
and contributors should also read
[`.github/copilot-instructions.md`](./.github/copilot-instructions.md).

## Repository layout

Each plugin project has its installable WordPress plugin in a subdirectory named
with its existing plugin slug. Its `build-release.ps1` script is kept at the
project root, and generated release ZIPs are stored in `Releases/`.

The Books project also contains `Build Scripts/` for the catalogue-enrichment
tool and `Databases/` for its JSON files. The Umysly project keeps its initial
data in `Databases/db2027.csv`, the Excel converter in `Build Scripts/` and
plain PHP tests in `Tests/` (`php Tests/run.php`). `Preview/start-preview.ps1`
opens the statistics section locally with generated dummy data (needs PHP on
the PATH). Standalone website
integrations are kept in their own `Script - ...` project folders.

## Building plugin releases

Run `build-release.ps1` from the relevant plugin project folder using
Windows PowerShell 5.1 or later, for example
`.\build-release.ps1` or `pwsh -File .\build-release.ps1`. Each script
increments that plugin's minor version, updates its version metadata, builds a
ZIP with the existing WordPress slug as its root, and validates the package
before saving it under `Releases/`.

The three scripts share the same name and workflow, while retaining the
plugin-specific version fields and release notes. Exception: the Breakdance
Elements by Miki script does not bump the version; it reads it from the plugin
header, so bump it manually first. The Umysly omsi script ships the version
already written in the plugin file when `Releases/` has no ZIP yet and bumps
the minor version afterwards.

## Adding Breakdance elements

New elements go into `Plugin - Breakdance Elements by Miki/breakdance-elements-by-miki/elements/<Name>/`,
one independent folder per element, started from `Templates/Element Skeleton/`.
In short:

1. Copy the skeleton, rename the class, slug, `className()` and CSS prefix; keep `category()` as `miki-elements`.
2. Write editor texts in English with `t()` and add Slovak translations to `languages/sk_SK.php`.
3. Never rename an element slug or saved property path; only add optional fields.
4. Verify with `php -l`, then test in a real Breakdance 2.8.3 editor and on the front end.
5. Bump the version (plugin header, `readme.txt`), run `build-release.ps1`, deploy, and regenerate the Breakdance CSS cache.

Full rules and pitfalls are in [`.github/copilot-instructions.md`](./.github/copilot-instructions.md).

## Weekly website screenshots

The GitHub Actions workflow captures full-page screenshots of every URL in the
Mamateyka page sitemap and keeps them as downloadable workflow artifacts for 90
days. See
[the screenshot tool guide](<./Tool - Screenshots/README.md>) for details.

## Copyright and permitted use

Copyright (c) 2026 Mikulas Polak. All rights reserved.

This repository is public for inspection only. No license is granted to use,
copy, modify, distribute, or create derivative works from its contents, except
for actions GitHub expressly permits as part of displaying and operating public
repositories. See [LICENSE](./LICENSE).

Third-party content, dependencies, data, images, fonts, and other materials
remain subject to their respective owners' terms and licenses. They are not
relicensed by this repository's notice.

## Contributions

Issues and pull requests may be submitted as suggestions. Submitting a pull
request does not grant permission to incorporate or distribute its code.
Contributions will only be used after separate permission has been agreed with
the contributor.
