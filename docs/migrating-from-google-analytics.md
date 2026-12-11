# Migrating Google Analytics history to GoatCounter

A step-by-step guide to stop using Google Analytics (or Google Site Kit) and switch to **LinuxBCN Analytics for GoatCounter** without losing past figures, so annual reports and year-over-year comparisons keep working.

*[Versió en català](migracio-google-analytics.md)*

> **Imported data is approximate.** Google Analytics only exports aggregated numbers (e.g. "120 sessions on /contact on 5 March"). GoatCounter stores individual visits, so each session is turned into one synthetic visit spread across the day. **Visits per page per day** are kept. Hours, browsers, operating systems, screen sizes and countries are **not**.

---

## Overview

| # | Step | Where |
|---|---|---|
| 1 | Activate GoatCounter and let it start counting | WordPress |
| 2 | Note GoatCounter's start date | — |
| 3 | Export GA4 history up to the day before | Looker Studio or GA4 |
| 4 | (Optional) Work out a calibration factor | — |
| 5 | Convert the CSV to GoatCounter's format | Your computer (Python) |
| 6 | Import the file into GoatCounter | goatcounter.com |
| 7 | Check the figures | GoatCounter |
| 8 | Deactivate Site Kit / Google Analytics | WordPress |

The order matters. GoatCounter starts counting **first**, and the past is imported **afterwards**, up to the day before. That way no day is counted twice and no day is left empty.

---

## Before you start

You need:

- **Access to the site's Google Analytics 4 property**, with at least the *Viewer* role. If you used Site Kit, it's the property shown under *Site Kit → Settings → Analytics*.
- **A GoatCounter account** with the site created. It's free for non-commercial use and small sites: <https://www.goatcounter.com>.
- **Python 3** to run the converter. It's already installed on macOS and most Linux systems. Check with `python3 --version`.
- The file [`tools/ga4-to-goatcounter.py`](../tools/ga4-to-goatcounter.py) from this repository.

**Deactivating Site Kit does not delete anything in Google Analytics.** Site Kit only connects WordPress to Google, and the data stays in the GA4 property. You can export before or after deactivating it. What you must **not** do is delete the GA4 property before your export is done and saved.

> Universal Analytics (the old GA, with `UA-…` IDs) no longer exists: Google deleted its data on 1 July 2024. If you have old CSV exports, you can still convert them by naming their columns (see [Troubleshooting](#troubleshooting)).

---

## 1. Activate GoatCounter

1. Install and activate **LinuxBCN Analytics for GoatCounter** in WordPress.
2. Under *Analytics → Settings*, enter your site code and API token (see the [README](../README.md#setup)).
3. **Keep Site Kit active for now.** Running both for a few days does no harm, and that overlap is what you use to calibrate (step 4).

## 2. Note the start date

Write down the **first full day** GoatCounter counted. For example, if you activated it on the afternoon of 10 December, the start date is **11 December**.

The Google Analytics export will run up to the **day before** (10 December in this example).

## 3. Export GA4 history

You need three columns: **date**, **page path** and **sessions**.

### Option A: Looker Studio (recommended, full history)

Looker Studio reads GA4's aggregated data. It is **not limited by GA4's data retention period**, so it can go back to the day the property was created.

1. Go to <https://lookerstudio.google.com> with the Google account that has GA4 access.
2. **Create → Report**.
3. Under *Add data to report*, choose the **Google Analytics** connector, select the site's account and property, and click **Add**.
4. If Looker created a table automatically, select it. Otherwise go to **Insert → Table**.
5. In the right-hand panel (*Setup*):
   - **Dimensions:** remove any existing ones and add **Date** and **Page path and screen class**.
   - **Metric:** remove any existing ones and add **Sessions**.
   - **Date range:** *Custom*. From the day the GA4 property was created to **the day before GoatCounter's start date**.
6. Click the table's **three dots ⋮** → **Export** → **CSV** → *Export*.

With many years or pages, export **one year per file**: change the date range and export again. Convert and import each file separately.

### Option B: GA4 Explore (last 2 or 14 months only)

GA4 explorations **only see data within the retention period**. That's 2 months by default and 14 months at most on the free tier. You can check it under *Admin → Data collection and modification → Data retention*. Only use this option for a short history, or once the rest is already exported.

1. In GA4, go to **Explore → Free form**.
2. Under *Variables*, import (+) the dimensions **Date** and **Page path and screen class**, and the metric **Sessions**.
3. Drag both dimensions into **Rows** and *Sessions* into **Values**.
4. Under *Rows → Show rows*, choose the maximum. Set the date range at the top.
5. Click the **Download data** icon (down arrow, top right) → **CSV**.

### Why Sessions and not Views?

GoatCounter counts one **visit** per page per session. If someone reloads a page three times, GA4 counts 3 views but GoatCounter counts 1 visit. The closest GA4 metric is **Sessions** with the page path dimension. If you use *Views*, past figures will come out higher than GoatCounter's.

## 4. (Optional) Work out a calibration factor

Google Analytics and GoatCounter will never give the same numbers:

- **Cookie banner:** if GA ran with consent, it only counted visitors who accepted cookies. GoatCounter needs no consent and counts everyone, so it usually reports **higher numbers**.
- **Ad blockers:** they block GA much more often than GoatCounter.

If both ran side by side for a few days (step 1), compare the same full period, for example one week:

```
factor = GoatCounter visits ÷ GA4 sessions
```

Example: GoatCounter counts 1,380 visits and GA4 1,000 sessions → `factor = 1.38`.

With this factor, imported figures are on the same scale as new ones, which makes year-over-year comparisons fairer. If you skip it, GA figures are imported as they are (factor 1). Either way, **say so in your reports**.

## 5. Convert the CSV

Open a terminal in the folder with the converter and the exported CSV:

```bash
python3 ga4-to-goatcounter.py ga4-export.csv goatcounter-import.csv.gz --until 2026-12-10
```

- `--until`: the last day to import, i.e. the **day before** GoatCounter's start date. It guards against duplicate days even if the export includes too many.
- `--factor 1.38`: applies the calibration factor from step 4 (optional).
- `--since 2023-01-01`: only import from a given date (optional).
- If the output file ends in `.gz`, it is compressed. Recommended: it's much smaller.

The converter prints a summary like this:

```
Wrote 48211 pageviews for 312 pages, 2022-03-14 → 2026-12-10, to goatcounter-import.csv.gz (4 rows skipped)
```

Skipped rows are usually GA's totals row or `(not set)` pages. That's normal.

**How imported data is marked:** every imported visit has the referrer **"Google Analytics (importat)"**, so GoatCounter shows clearly how much of each period comes from the import. To change the text use `--mark "Google Analytics (imported)"`, or `--mark ""` to turn it off.

## 6. Import into GoatCounter

> ⚠️ **An import cannot be undone.** The only way to remove it is to delete **all** of the site's data, real visits included. So either:
> - import **shortly after activating GoatCounter**, while there is little real data, or
> - **test on a throwaway site** first. In GoatCounter: *Settings → Sites → Add new site*, import the file there, check it, then repeat on the real site.

1. Log in to GoatCounter and go to **Settings → Export/import**. The address is `https://YOUR-CODE.goatcounter.com/settings/export`.
2. Under **Import from CSV**, choose the file (`.csv` or `.csv.gz`, 500 MB max).
3. Do **NOT** tick *"Clear all existing pageviews"*: it would delete all current data.
4. Click **Start import**.

The import runs in the background. GoatCounter emails you when it's done, with the number of rows imported and any errors. Statistics can take a few minutes to update.

If you have several files (one per year), import them one after another. Each import is **added** to the existing data.

> The same page has a **"Totals from Google Analytics"** option. **It's not the one you need:** it only imports per-page totals, with no dates, and those figures don't show up in charts or reports. It's only for the public visitor counter.

## 7. Check the figures

1. In the GoatCounter dashboard, pick an old month (e.g. the same month last year) and compare the total with GA4. If you used `--factor`, multiply the GA4 figure by the factor before comparing.
2. **Referrers** should show "Google Analytics (importat)" for imported periods.
3. Check that the switchover day has neither a double peak nor a gap.

The plugin's dashboard inside WordPress shows at most the last year (365 days). For older periods or year-over-year comparisons, use the goatcounter.com dashboard, which accepts any date range.

## 8. Deactivate Site Kit / Google Analytics

1. **WordPress → Plugins →** deactivate **Site Kit by Google**, and delete it if you like.
2. Make sure no other GA code remains on the site. It can come from the theme, a header plugin or Tag Manager. View the homepage source (Ctrl+U or Cmd+Option+U) and search for `gtag`, `googletagmanager` or `G-`.
3. If no Google tool setting cookies remains, the cookie banner may no longer be needed, or its text may be simplified. Review this against the other tools you use.
4. **Keep the CSV files** (the original GA4 exports and the converted ones) with the site's documentation. They are the backup of your history. You can keep the GA4 property for a few months as an archive before deleting it.

---

## What is kept and what isn't

| Data | Kept? | Notes |
|---|---|---|
| Visits per page per day | ✅ | Approximate: GA4 sessions, scaled by the calibration factor if used |
| Monthly / yearly totals | ✅ | For annual reports and comparisons |
| Top pages | ✅ | |
| Time of visit | ❌ | Spread evenly across each day (UTC) |
| Referrers | ❌ | All appear as "Google Analytics (importat)" |
| Browsers, systems, screens | ❌ | |
| Countries | ❌ | |
| Page title | ❌ | GoatCounter picks it up from new visits |

**Suggested wording for reports:**

> *Figures before [start date] come from Google Analytics and were imported into GoatCounter approximately (sessions per page per day[, adjusted by a factor of X]). Because the two tools measure differently, comparisons across these periods are indicative.*

---

## Troubleshooting

**"Could not find the date column" (or path / count).** The export uses different column names, for example because Looker or GA is in another language. The message lists the names it found. Pass them yourself:

```bash
python3 ga4-to-goatcounter.py export.csv output.csv.gz \
  --date-col "Date" --path-col "Page path" --count-col "Sessions"
```

**"unrecognised date".** The converter accepts dates such as `20240305`, `2024-03-05`, `05/03/2024`, `Mar 5, 2024`, `5 Mar 2024`, `5 de març 2025` and `5 de marzo de 2025` — English, Catalan and Spanish dates as exported by Looker Studio depending on the report language, with full or abbreviated month names. If Looker exports another format, change the type of the *Date* field in the table: click the field's icon → *Type → Date (YYYYMMDD)*.

Column names are also detected in English, Catalan and Spanish (*Data*, *Camí de la pàgina i classe de pantalla*, *Sessions*…). If one is not found, the error message lists the names it read, and you can pass them with `--date-col`, `--path-col` and `--count-col`.

**Duplicate pages with and without a trailing slash (`/contact` and `/contact/`).** GoatCounter stores the path as received, and WordPress usually uses a trailing slash. If the GA export doesn't include it, old and new pages will show up separately. Check both versions in GoatCounter.

**An "(other)" row in GA4.** GA4 groups low-traffic pages when there are too many page/day combinations. Export shorter periods (one year or one quarter per file). The converter skips that row.

**GoatCounter's email reports errors.** Usually these are malformed rows. Make sure you uploaded the file the converter produced (the one starting with `2Path,Title,…`) and not the original GA export.

**I imported the same file twice.** Visits are now doubled. The only fix is *Clear all existing pageviews* (which also deletes real data) and importing everything again. That's why testing on a throwaway site first is worth it.
