# LinuxBCN Analytics for GoatCounter — WordPress Plugin

## Plugin Identity

- **Plugin Name:** LinuxBCN Analytics for GoatCounter
- **Slug:** `linuxbcn-analytics-for-goatcounter`
- **Version:** 1.4.1
- **Author:** LinuxBCN (112books.eu)
- **License:** GPL-2.0-or-later
- **Text Domain:** `linuxbcn-analytics-for-goatcounter`
- **WordPress.org URL:** https://wordpress.org/plugins/linuxbcn-analytics-for-goatcounter
- **SVN URL:** https://plugins.svn.wordpress.org/linuxbcn-analytics-for-goatcounter
- **GitHub:** git@github.com:112books/goatcounter-wp.git (branch: main)

## Project Purpose

Integrates [GoatCounter](https://www.goatcounter.com/) privacy-friendly analytics into WordPress. No cookies, no GDPR banner needed. Provides a full analytics dashboard inside the WordPress admin panel.

## File Structure

```
goatcounter.php               Main plugin file (entry point, constants, script injection)
uninstall.php                 Cleans up wp_options on uninstall
readme.txt                    WordPress.org directory readme (standard format)
README.md                     Project docs (bilingual: English + Catalan)
includes/
  class-admin.php             Admin UI, dashboard, settings (682 lines)
  class-api.php               GoatCounter API client wrapper, GET + POST /count (94 lines)
  class-import.php            Google Analytics 4 CSV import → GoatCounter API (600 lines)
assets/
  admin.css                   Dashboard + import CSS (230 lines, color: #D51F17 red)
  import.js                   Import screen JS (batches, progress bar, resume)
  screenshots/                screenshot-1.png to screenshot-4.png
languages/
  linuxbcn-analytics-for-goatcounter-ca.po   Catalan source (145 strings)
  linuxbcn-analytics-for-goatcounter-ca.mo   Compiled Catalan binary (bundled with the plugin)
  linuxbcn-analytics-for-goatcounter.pot     Template for other languages
tools/
  ga4-to-goatcounter.py       GA4 CSV → GoatCounter CSV converter (advanced alternative)
  wporg-import-translations.sh  Import the .po into translate.wordpress.org (cookie needed)
docs/
  migracio-google-analytics.md / migrating-from-google-analytics.md
  peticio-pte-wordpress-org.md  translate.wordpress.org: import + PTE request
.github/workflows/
  deploy-to-wporg.yml         GitHub Actions: auto-deploy to SVN on tag push
  import-wporg-translations.yml  Manual (workflow_dispatch) translation import
```

## WordPress Options

- `gcwp_site_code` — GoatCounter subdomain (e.g., "mysite")
- `gcwp_api_token` — GoatCounter API Bearer token

## Constants

```php
GCWP_VERSION  // '1.4.1'
GCWP_DIR      // Plugin directory absolute path
GCWP_URL      // Plugin URL
```

## External Services

- **Tracking script:** `https://gc.zgo.at/count.js` (injected on frontend, async)
- **Tracking endpoint:** `https://{site}.goatcounter.com/count`
- **API base:** `https://{site}.goatcounter.com/api/v0`
  - Endpoints used: `/stats/total`, `/stats/hits`, `/stats/browsers`, `/stats/systems`, `/stats/locations`
  - Import: `POST /count` (max 500 hits per request, `created_at` in the past allowed)

## Admin Dashboard Features

- 5 time periods: day, week (7d), month (30d), quarter (90d), year (365d)
- 4 summary metric cards: total visits, page count, countries, top browser
- 3 tabs (persisted via localStorage):
  - **Temporal:** SVG bar chart + day-of-week distribution
  - **Pages:** Top 15 pages with WordPress title lookup
  - **Devices:** Browsers (top 8), OS (top 8), Countries (top 15)
- SVG charts: custom-rendered, responsive, red gradient (`#D51F17`)
- Catalan day labels: Dl, Dt, Dc, Dj, Dv, Ds, Dg

## Google Analytics Import (Analytics → Importa)

- New submenu page `goatcounter-wp-import` (`GCWP_Import::page`)
- Flow: upload GA4/Looker Studio CSV → server parses and aggregates (date, path, count) → preview → batches of 250 hits via `POST /api/v0/count` with `created_at` spread over each day (UTC)
- Each imported hit gets a unique `session` (so it counts as a visit) and `ref` = "Google Analytics (importat)" (configurable) to mark it as imported
- CSV parsing: UTF-8 BOM, `#` comment lines, `,`/`;`/tab delimiters, optional `.gz`, column auto-detection (EN/CA/ES), dates `20240305`, `2024-03-05`, `05/03/2024`, `Mar 5, 2024`, `5 de març 2025`, `10 d'oct. 2025`, thousands separators
- `--until` equivalent: "Últim dia a importar" (defaults to yesterday), rows after it are dropped
- State per user in transient `gcwp_import_{user_id}` (24 h), temp files in `uploads/gcwp-imports/` (denied via .htaccess, purged after 2 days)
- Progress loop in `assets/import.js`: 250 hits/request, ~350 ms between requests, resumable from the "importació a mitges" notice
- Limits: 25 MB upload, 200k (day, path) pairs; irreversible at GoatCounter (no undo)

## Deployment: GitHub Actions → SVN

**Trigger:** Git tag push matching `v*` (e.g., `git tag v1.2.0 && git push --tags`)

**GitHub Secrets required:**
- `SVN_USERNAME` = `linuxbcn`
- `SVN_PASSWORD` = (WordPress.org SVN password, set at wordpress.org profile → Account & Security)

**Action used:** `10up/action-wordpress-plugin-deploy@stable`

**Manual SVN workflow (if needed):**
```bash
svn co https://plugins.svn.wordpress.org/linuxbcn-analytics-for-goatcounter svn-repo
# Copy plugin files to svn-repo/trunk/
# svn add new files, svn delete removed files
svn ci -m "Update to 1.2.0" --username linuxbcn
# Tag the release:
svn cp trunk tags/1.2.0
svn ci -m "Tag 1.2.0" --username linuxbcn
```

## Requirements

- WordPress 6.0+
- PHP 7.4+
- Free GoatCounter account (https://www.goatcounter.com)

## Internationalization

- Text domain: `linuxbcn-analytics-for-goatcounter`
- Domain path: `/languages`
- Catalan (ca) translation: 100% complete
- Add new languages by creating `.po`/`.mo` files in `/languages/`
- **Catalan is already distributed** through the bundled `languages/*.mo` (loaded by `load_plugin_textdomain()`, shipped in the ZIP deployed to SVN)
- **translate.wordpress.org**: GlotPress has no write API; the .pot in the repo is not uploaded (WP.org builds its own). To also have an official language pack: import the .po with `tools/wporg-import-translations.sh` (needs a wordpress.org session cookie) and get the PTE role to approve (≥90 % "Current" in the *stable* subproject triggers the language pack). Step-by-step: [docs/peticio-pte-wordpress-org.md](docs/peticio-pte-wordpress-org.md)

## Security Patterns

- Settings sanitized with `sanitize_text_field()`
- Output escaped with `esc_attr()`, `esc_html()`, `esc_url()`
- SVG output sanitized with `wp_kses()` + custom whitelist (`svg_allowed_html()`)
- Admin pages protected with `manage_options` capability
- API token stored as WordPress option (password input in UI)
- Import AJAX endpoints: `check_ajax_referer('gcwp_import','nonce')` + `manage_options`; uploaded files validated (extension, size, `is_uploaded_file`) and stored outside the media library under a random name

## Key Classes

### `GCWP_Admin` (includes/class-admin.php)
Handles: menu registration, settings, asset enqueuing, dashboard rendering, SVG chart generation, API data display.

### `GCWP_API` (includes/class-api.php)
Handles: HTTP requests to GoatCounter API (GET stats + POST /count), date range calculation, response parsing.

### `GCWP_Import` (includes/class-import.php)
Handles: GA4 CSV upload/parsing/aggregation, preview summary, batched hit delivery to GoatCounter, resume + cleanup. Public static helpers `parse_date()`, `parse_count()`, `normalise_path()` are unit-tested ad hoc.

## Changelog

- **1.4.1** — Avís a la pàgina de Configuració recomanant guardar una còpia del site code i del token API; nota d'actualització visible al llistat de plugins.
- **1.4.0** — Full i18n refactor: tots els strings de la UI passen per `__()` / `_e()` / `_x()` i el plugin es pot traduir via translate.wordpress.org. Catalan `.po`/`.mo` inclosos a `/languages`.
- **1.3.2** — El filtre per any no desa el valor de recanvi en caché quan l'API falla
- **1.3.1** — Filtre per any natural a la pantalla d'Estadístiques
- **1.3.0** — Google Analytics import screen (CSV → API, batches, progress, resume), migration docs rewritten
- **1.2.0** — Major redesign: 3 tabs, 5 periods, SVG bar chart, day-of-week distribution, localStorage tab persistence
- **1.1.0** — Initial dashboard with period filter
- **1.0.0** — Initial release (tracking script injection only)

## Estat actual

- **v1.4.1 publicada**: avís a la pàgina de Configuració recordant guardar site code i token API; traduccions catalanes actualitzades (145 strings).
- Plugin URL: https://wordpress.org/plugins/linuxbcn-analytics-for-goatcounter/
- Perfil autor: https://profiles.wordpress.org/linuxbcn/
- Deploy via GitHub Actions (tag `v*` → SVN automàtic)

## Pendent

- **PER A LA PROPERA SESSIÓ — traducció a translate.wordpress.org** (tasca tgb `2026-12-14-traduccio-a-translate-wordpress-org-importar-el-`, oberta i en curs): següent pas = importar el .po amb la cookie de sessió de wordpress.org (`tools/wporg-import-translations.sh`) i publicar la petició PTE (`docs/peticio-pte-wordpress-org.md`). No cal tocar res més fins tenir la cookie; el català ja funciona pel .mo incrustat.
- **Traducció catalana a translate.wordpress.org** — el projecte ja existeix (150 cadenes, 0/150 en català). Cal: (1) importar el .po amb `tools/wporg-import-translations.sh` (queda «Waiting»), (2) demanar el rol PTE a make.wordpress.org/polyglots, (3) reimportar amb `--status current`. Guia i text de la petició: [docs/peticio-pte-wordpress-org.md](docs/peticio-pte-wordpress-org.md). Mentrestant el català ja funciona pel .mo incrustat. URL: https://translate.wordpress.org/projects/wp-plugins/linuxbcn-analytics-for-goatcounter/
- **Assets de WordPress.org** (banner 1544×500, icona 256×256) — opcionals però recomanats per millorar la presència al directori. Van a SVN `/assets/`, no a `/trunk/`.

## Internacionalització (v1.4.0 — FET)

> **Estat: completat a v1.4.0.** Tot el que hi havia en aquesta llista ja és al repositori. Es manté el detall com a referència d'allò que es va fer.

El plugin tenia ~45 cadenes hardcoded en català al PHP. S'ha refactoritzat perquè WordPress i translate.wordpress.org funcionin correctament.

### Problema resolt
El codi ara usa `__()` / `_e()` / `esc_html__()` / `esc_attr__()` / `_x()` amb text domain `linuxbcn-analytics-for-goatcounter`. Tot el text de la UI és en anglès al codi i es tradueix via `/languages`.

### Fitxers a modificar

**`includes/class-admin.php`** — totes les cadenes de la UI:

1. `register_menu()` — 4 cadenes:
   - `'Estadístiques'` → `__( 'Statistics', 'linuxbcn-analytics-for-goatcounter' )`
   - `'Configuració'` → `__( 'Settings', 'linuxbcn-analytics-for-goatcounter' )`

2. `page_settings()` — ~10 cadenes:
   - Títol h1, h2, instruccions de configuració (4 passos), etiquetes de camp, botó submit

3. `page_stats()` — ~20 cadenes:
   - Missatge "no configurat" (⚙️)
   - Labels dels períodes: 'Avui', '7 dies', '30 dies', 'Trimestre', 'Any' + subtítols
   - `aria-label` del nav
   - Labels de mètriques: 'Visites', 'Pàgines', 'Països', 'Navegador #1'
   - Noms de tabs: 'Temporal', 'Pàgines', 'Dispositius'
   - Títols de blocs: 'Distribució per dia de la setmana', 'Pàgines més visitades', 'Navegadors', 'Sistema operatiu', 'Països'
   - Badge 'visites', 'pàgines', 'països'
   - Missatge buit: 'Encara no hi ha visites registrades...'

4. `render_pages_list()` — 1 cadena:
   - `'Portada'` → `__( 'Home', 'linuxbcn-analytics-for-goatcounter' )`

5. `render_hbar_list()` — 1 cadena:
   - `'Sense dades per al període seleccionat.'`

6. `render_svg_chart()` — 1 cadena:
   - `'Sense dades.'`

7. `chart_title()` — 5 cadenes (títols del gràfic per cada període)

8. **Dies de la setmana** (cas especial) — usar `_x()` amb context:
   ```php
   // A prepare_chart_data() i dow_distribution():
   'Dl' => _x( 'Mo', 'Day abbreviation: Monday', 'linuxbcn-analytics-for-goatcounter' )
   // etc. per Dt, Dc, Dj, Dv, Ds, Dg
   ```

### Passos per completar

1. Substituir totes les cadenes hardcoded per crides `__()` / `_e()` / `_x()`
2. Afegir `load_plugin_textdomain()` a `gcwp_init()` a `goatcounter.php`
3. Actualitzar `languages/linuxbcn-analytics-for-goatcounter-ca.po` amb les cadenes en anglès + traduccions catalanes
4. Generar `languages/linuxbcn-analytics-for-goatcounter.pot` (plantilla per a altres idiomes)
5. Recompilar el `.mo` (`msgfmt` o PoEdit)
6. Bumpejar versió a `1.4.0` (a `goatcounter.php`, `readme.txt`, `CLAUDE.md`)
7. Commit + tag `v1.4.0` → deploy automàtic via GitHub Actions
8. Importar `.po` català a translate.wordpress.org (requereix rol PTE)

### Notes
- Esforç estimat: ~2h de feina mecànica, risc baix
- Cap canvi de lògica, només substitució de strings
- Els dies catalans (Dl, Dt...) surten en el gràfic SVG i la distribució DOW

## Development Notes

- No build step, no npm, no Composer — pure PHP/CSS/JS
- Screenshots go in `assets/screenshots/` (WordPress.org reads them from SVN `assets/` folder, NOT from `trunk/assets/`)
- WordPress.org assets (banner, icon, screenshots) live in SVN `/assets/` at the root, separate from `/trunk/`
- The `.github/` folder is excluded from SVN deployment (action handles this automatically)


---

## Control horari

Skill actiu: `gestor-hores` — registra automàticament el temps de treball per sessió.

- Logs a `.taques/goatcounter-wp/YYYY-MM-DD.md` (creat automàticament)
- Comandes: `/time-log [tasca] [hores]`, `/time-report [periode]`, `/time-config [hores] [tarifa]`
- No modificar manualment els fitxers `.taques/` — són append-only
