# Migrating your Google Analytics history to GoatCounter

A step-by-step guide to leaving Google Analytics (or Google Site Kit) behind and moving to **LinuxBCN Analytics for GoatCounter** without losing previous years' figures, so you can keep producing annual reports and comparisons.

*[Versió catalana](migracio-google-analytics.md)*

> **Imported data is approximate.** Google Analytics only lets you export aggregated numbers (for example, "120 sessions on /contact on 5 March"). GoatCounter stores individual visits, so every session becomes one synthetic visit spread across that day. **Visits per page per day** are kept. Hours, browsers, systems, screen sizes and countries are **not** kept.

---

## Process at a glance

| # | Step | Where |
|---|---|---|
| 1 | Activate GoatCounter and let it count | WordPress |
| 2 | Note GoatCounter's start date | — |
| 3 | Export the GA4 history up to the day before | Looker Studio or GA4 |
| 4 | (Optional) Work out the calibration factor | — |
| 5 | Upload the CSV in **Analytics → Import** | WordPress |
| 6 | Check the figures | GoatCounter |
| 7 | Deactivate Site Kit / Google Analytics | WordPress |

Order matters: **first** GoatCounter starts counting, **then** you import the past up to the day before. That way no day is counted twice and no day is missing.

The import is done by the plugin itself, using the API token you already configured. No terminal, no Python, and nothing to upload at goatcounter.com.

---

## Before you start

You need:

- **Access to the site's Google Analytics 4 property**, at least with the *Viewer* role. If you have been using Site Kit, the property is the one shown under *Site Kit → Settings → Analytics*.
- **A GoatCounter account** with the site created. It is free for non-commercial use and small sites: <https://www.goatcounter.com>.
- **The plugin configured** (site code and API token) and active on the site, so it is already counting visits.

**Deactivating Site Kit deletes nothing in Google Analytics.** Site Kit only connects WordPress to Google, and the data stays in the GA4 property. So the export can be done before or after deactivating it. What you **must not** do is delete the GA4 property before your export is done and saved.

> Universal Analytics (the old GA, with a `UA-…` ID) no longer exists: Google deleted its data on 1 July 2024. If you have old CSV exports, you can still import them as long as they have the date, page and count columns.

---

## 1. Activate GoatCounter

1. Install and activate **LinuxBCN Analytics for GoatCounter** in WordPress.
2. Under *Analytics → Settings*, enter the site code and the API token (see the [README](../README.md#configuration)).
3. **Leave Site Kit active for now.** For a few days both systems will run side by side. That's fine, and this period is what you use to calibrate (step 4).

## 2. Note the start date

Note the **first full day** GoatCounter has been counting. For example, if you activated it on 10 December in the afternoon, the start date is **11 December**.

The Google Analytics export then runs up to the **day before** (in this example, 10 December).

## 3. Export the Google Analytics 4 history

You need three columns: **date**, **page path** and **sessions**.

### Option A: Looker Studio (recommended, full history)

Looker Studio reads the aggregated GA4 data. **It is not affected by GA4's data retention period**, so it can go back to the day the property was created.

1. Go to <https://lookerstudio.google.com> with the Google account that has access to GA4.
2. **Create → Report**.
3. Under *Add data to report*, pick the **Google Analytics** connector, select the account and the site's property, and click **Add**.
4. If Looker has created a table automatically, select it. If not, go to **Insert → Table**.
5. In the panel on the right (*Setup*):
   - **Dimensions:** remove the existing ones and add **Date** and **Page path and screen class**.
   - **Metric:** remove the existing ones and add **Sessions**.
   - **Date range:** *Custom*. From the day the GA4 property was created to the **day before GoatCounter's start date**.
6. Click the table's **three dots ⋮** → **Export** → **CSV** → *Export*.

With many years or many pages, export **one year per file**: change the date range and export again. Each file is imported separately from the plugin.

### Option B: Explore, inside GA4 (only the last 2 or 14 months)

GA4 explorations **only see data within the retention period**. By default that's 2 months, and at most 14 on the free tier. Check it under *Admin → Data collection and modification → Data retention*. Use this option only if the history is short or you already have the rest exported.

1. In GA4, go to **Explore → Free form**.
2. Under *Variables*, import (+) the **Date** and **Page path and screen class** dimensions, and the **Sessions** metric.
3. Drag both dimensions to **Rows** and *Sessions* to **Values**.
4. Under *Rows → Show rows*, set the maximum. Adjust the date range at the top.
5. Click the **Download data** icon (down arrow, top right) → **CSV**.

### Why Sessions and not Views?

GoatCounter counts one **visit** per page per session. If someone reloads a page three times, GA4 counts 3 views, but GoatCounter counts 1 visit. The GA4 metric that comes closest is **Sessions** with the page path dimension. If you use *Views*, the old figures will come out higher than GoatCounter's.

## 4. (Optional) Work out the calibration factor

Google Analytics and GoatCounter will never show the same numbers:

- **Cookie banner:** if the site used GA with consent, GA only counted visitors who accepted cookies. GoatCounter needs no consent and counts everything, so it usually shows **higher figures**.
- **Ad blockers:** they block GA far more often than GoatCounter.

If you had both systems running side by side for a few days (step 1), compare the same complete period. For example, one week:

```
factor = GoatCounter visits ÷ GA4 sessions
```

Example: GoatCounter counts 1,380 visits and GA4 1,000 sessions → `factor = 1.38`.

With this factor the imported figures sit on the same scale as the new ones, and year-on-year comparisons are fairer. If you don't work it out, GA's figures are imported as they are (factor 1). Either way, **say so in your reports**.

## 5. Import from WordPress

1. Go to **Analytics → Import**.
2. **CSV file**: drag in or choose the file exported from Looker Studio (or GA4). It accepts `.csv`, `.txt` and `.csv.gz` up to 25 MB.
3. **Last day to import**: the day before GoatCounter's start date. This is the guard that prevents duplicate days; later rows are dropped.
4. **Calibration factor** (optional): the one from step 4. Leave it at `1` if you didn't work it out.
5. **Source label** (optional): `Google Analytics (importat)` by default. This is the text that will show as the referrer of every imported visit, so you can see which part comes from the import.
6. Click **Analyse the file**. The plugin reads the CSV and shows a summary:

   ```
   Visits to import      48,211
   Pages                    312
   Days                   1,733
   Period      2022-03-14 → 2026-12-10
   Skipped rows               4
   API requests             193
   ```

   Skipped rows are usually GA's totals row or `(not set)` pages. That's normal.
7. Review the summary and click **Import the visits**.

The import runs in batches of 250 visits and respects the API rate limit (4 requests per second). Around 50,000 visits takes **a couple of minutes**. The progress bar shows how many visits have been sent.

**Keep the tab open until it finishes.** If you close it or the connection drops, nothing is lost: visits already sent stay, and when you return to **Analytics → Import** you'll see a *"There is a half-finished import"* notice with a button to **resume** where it stopped. Do not upload the file again from scratch: visits already sent would be counted twice.

When it finishes, GoatCounter may take up to 10 seconds to show the new figures in its dashboard.

> ⚠️ **An import cannot be undone.** The only way to remove it is to delete **all** of the site's data, real visits included. So either:
> - import **shortly after activating GoatCounter**, while there is little real data, or
> - **test on a throwaway site** first. In GoatCounter: *Settings → Sites → Add new site*, import the same file there, check it, then repeat on the real site.

If you have several files (one per year), import them one after another. Each import is **added** to the existing data: start with the oldest.

## 6. Check the figures

1. In the GoatCounter dashboard, pick an old month (e.g. the same month last year) and compare the total with GA4. If you used the factor, multiply the GA4 figure by the factor before comparing.
2. **Referrers** should show "Google Analytics (importat)" for imported periods.
3. Check that the switchover day has neither a double peak nor a gap.

The plugin's dashboard inside WordPress shows at most the last year (365 days). For older periods or year-over-year comparisons, use the goatcounter.com dashboard, which accepts any date range.

## 7. Deactivate Site Kit / Google Analytics

1. **WordPress → Plugins →** deactivate **Site Kit by Google**, and delete it if you like.
2. Make sure no other GA code remains on the site. It can come from the theme, a header plugin or Tag Manager. View the homepage source (Ctrl+U or Cmd+Option+U) and search for `gtag`, `googletagmanager` or `G-`.
3. If no Google tool setting cookies remains, the cookie banner may no longer be needed, or its text may be simplified. Review this against the other tools you use.
4. **Keep the CSV files** (the original GA4 exports) with the site's documentation. They are the backup of your history. You can keep the GA4 property for a few months as an archive before deleting it.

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

**"No date column found" (or page / visits).** The export uses different column names, for example because Looker or GA is in another language. The message lists the names it found. Export again with the **Date**, **Page path and screen class** and **Sessions** columns.

**Dates are not recognised.** The plugin accepts dates such as `20240305`, `2024-03-05`, `05/03/2024`, `Mar 5, 2024`, `5 de març 2025`, `10 d'oct. 2025` and `5 de marzo de 2025` — English, Catalan and Spanish, with full or abbreviated month names, depending on the Looker Studio report language. If Looker exports another format, change the type of the *Date* field in the table: click the field's icon → *Type → Date (YYYYMMDD)*.

**"The file exceeds 25 MB" or "The file is too large for the server limit".** Export **one year per file** and import them one at a time.

**"All rows are after the last day to import".** GoatCounter's start date is earlier than every date in the CSV. Check the *Last day to import* field.

**"The import session has expired".** More than 24 hours have passed since the analysis, or the temporary file was deleted. Analyse the file again.

**"GoatCounter rejected the batch".** The API token may have expired or lack permission to count pageviews. Check it under *Analytics → Settings*. Visits already sent are kept.

**Duplicate pages with and without a trailing slash (`/contact` and `/contact/`).** GoatCounter stores the path as received, and WordPress usually uses a trailing slash. If the GA export doesn't include it, old and new pages will show up separately. Check both versions in GoatCounter.

**An "(other)" row in GA4.** GA4 groups low-traffic pages when there are too many page/day combinations. Export shorter periods (one year or one quarter per file). The plugin skips that row.

**I imported the same file twice.** Visits are now doubled. The only fix is *Clear all existing pageviews* (which also deletes real data) and importing everything again. That's why testing on a throwaway site first is worth it.

---

## Advanced alternative (command line)

If you prefer to generate the GoatCounter file outside WordPress (for example, to upload it manually at goatcounter.com or to work offline), the repository includes the converter [`tools/ga4-to-goatcounter.py`](../tools/ga4-to-goatcounter.py):

```bash
python3 ga4-to-goatcounter.py ga4-export.csv goatcounter-import.csv.gz --until 2026-12-10
```

It produces a CSV in GoatCounter's export format, which can be uploaded at *GoatCounter → Settings → Export/import → Import from CSV* (without ticking *"Clear all existing pageviews"*). It makes the same approximation as the plugin, with two extra manual steps.
