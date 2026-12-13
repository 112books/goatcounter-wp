=== LinuxBCN Analytics for GoatCounter ===
Contributors: linuxbcn
Tags: analytics, statistics, privacy, goatcounter, gdpr
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy-friendly analytics via GoatCounter. No cookies, no GDPR banner needed. Full stats dashboard in your WordPress admin.

== Description ==

Integrate [GoatCounter](https://www.goatcounter.com) into your WordPress site with a clean admin dashboard showing visits, pages and device breakdown — all without cookies, without tracking personal data, and without needing a GDPR consent banner.

The admin dashboard comes with three tabs, five time periods, a calendar-year filter (new in 1.3.x) and a dedicated Google Analytics import screen (new in 1.3.0) to migrate your historical pageviews to GoatCounter.

**Why GoatCounter?**

* No cookies — no GDPR/cookie banner required
* Lightweight — single async script, zero performance impact
* Open source and privacy-respecting
* Free for up to 100,000 pageviews/month

**Dashboard features**

* Three tabs: **Temporal** (time series), **Pages** (top content), **Devices** (browsers, OS, countries)
* Five time periods: today, 7 days, 30 days, quarter (90 days), year (365 days)
* Year filter: switch the whole dashboard to a calendar year (2023, 2024…)
* SVG bar chart of visits per hour / day / week / month depending on period
* Day-of-week distribution with percentage and visit count
* Top pages with WordPress page title lookup and direct links
* Browsers and operating systems with percentage bars
* Countries breakdown with percentage bars
* Summary metric cards (total visits, pages, countries, top browser)
* Remembers the active tab across page reloads (localStorage)
* Google Analytics import: bring your historical pageviews from GA4 or Looker Studio into GoatCounter
* Available in English and Catalan

**Setup in 3 steps**

1. Create a free account at [goatcounter.com](https://www.goatcounter.com)
2. Go to **Analytics → Settings** and enter your site code and API token
3. Done — the tracking script is injected automatically and stats appear in the dashboard

== Installation ==

1. Download the plugin ZIP file from the GitHub releases page or via Code → Download ZIP.
   Note for macOS users: Safari automatically unzips downloaded files and moves the ZIP to the trash. To keep the ZIP file, right-click the download link and choose "Download Linked File", or use a different browser such as Chrome or Firefox.
2. In your WordPress admin, go to Plugins → Add New → Upload Plugin.
3. Select the `.zip` file and click Install Now, then Activate.
4. Go to Analytics → Settings and enter your GoatCounter credentials.

== Frequently Asked Questions ==

= Do I need a GoatCounter account? =
Yes. Create a free account at [goatcounter.com](https://www.goatcounter.com). It's free for up to 100,000 pageviews/month.

= Where do I find my site code? =
It's the subdomain of your GoatCounter dashboard URL. If your dashboard is at `mysite.goatcounter.com`, your site code is `mysite`.

= Where do I find my API token? =
In your GoatCounter dashboard: **Settings → API tokens → Create token**.

The API token section only appears after you have **confirmed your email address**. When you register at goatcounter.com, they send a confirmation email — check your spam folder if you don't see it. The API options won't show up until your account is confirmed.

= Can I import my Google Analytics history? =
Yes. Export the history from GA4 or Looker Studio as a CSV (date, page path, sessions) and upload it in **Analytics → Import**. The plugin sends the historical pageviews to GoatCounter with their original dates. The result is approximate: visits per page per day are kept, but hours, browsers, systems and countries are not. GoatCounter does not allow undoing an import, so test on a throwaway site first if you are unsure.

= Does this plugin set cookies? =
No. GoatCounter does not use cookies and does not track personal data.

= Do I need a cookie consent banner? =
No. Since GoatCounter does not use cookies or collect personal data, no GDPR consent banner is required.

= Is this plugin free? =
Yes. The plugin is free and open source (GPL-2.0). GoatCounter itself is also free for personal and low-traffic use.

== External services ==

This plugin relies on [GoatCounter](https://www.goatcounter.com), a third-party privacy-friendly analytics service. GoatCounter is required for the plugin to function — you must create your own free GoatCounter account.

**Tracking script**: On every front-end page view, the visitor's browser loads a tracking script from `https://gc.zgo.at/count.js` and sends a pageview request to `https://{your-site-code}.goatcounter.com/count`. This happens for every visitor on every page load, and includes standard pageview data (URL, referrer, screen size) — GoatCounter does not use cookies and does not collect personally identifiable information.

**Dashboard API**: When you view the Analytics dashboard in your WordPress admin, this plugin sends requests (using your API token) to `https://{your-site-code}.goatcounter.com/api/v0` to retrieve your stats. This only happens when a logged-in administrator visits the Analytics page.

**Google Analytics import**: If you use *Analytics → Import*, the CSV file you upload is read on your own server and the pageviews it contains are sent, using your API token, to `https://{your-site-code}.goatcounter.com/api/v0/count` with their original dates. Google Analytics is not contacted by this plugin; you export the CSV yourself from Looker Studio.

GoatCounter [Terms of Service](https://www.goatcounter.com/help/terms) and [Privacy Policy](https://www.goatcounter.com/help/privacy).

== Screenshots ==

1. Dashboard — Temporal tab: period selector, summary cards, SVG bar chart, day-of-week distribution
2. Dashboard — Pages tab: top pages with title, link and percentage bars
3. Dashboard — Devices tab: browsers, operating systems and countries
4. Settings page with step-by-step setup instructions

== Changelog ==

= 1.4.1 =
* Settings page: added a warning reminding users to keep a copy of their site code and API token in a safe place.

= 1.4.0 =
* Full internationalisation (i18n) refactor: all UI strings now use __() / _e() / _x() so the plugin can be translated via translate.wordpress.org.
* Catalan translation shipped as .po/.mo in /languages (same text users see today, now overridable).
* Updated readme description to reflect the year filter and Google Analytics import added in 1.3.x.

= 1.3.2 =
* Fix: year filter no longer caches a fallback value when the API call fails, which could hide other years for up to 30 minutes.

= 1.3.1 =
* Year filter on the stats screen: pick any calendar year (2023, 2024, 2025…). Only years that actually have visits are listed. Monthly chart, view title and date range follow the selected year.

= 1.3.0 =
* Google Analytics import screen (Analytics → Import): upload a GA4 or Looker Studio CSV and bring your historical pageviews into GoatCounter via the /count API. Supports .csv and .csv.gz, English/Catalan/Spanish column names, batched upload with resume, and dry-run preview.

= 1.2.0 =
* Redesigned dashboard with three tabs: Temporal, Pages, Devices
* New periods: quarter (90 days) and year (365 days)
* SVG bar chart with gradient, grid lines and adaptive granularity (hour/day/week/month)
* Day-of-week distribution with percentage and visit count
* Top pages with WordPress page title lookup and clickable links
* Browsers, OS and countries with percentage bars
* Period selector redesigned as a full-width segmented nav
* Summary metric cards with icons
* Active tab persisted via localStorage across page reloads
* Catalan day names (Dl–Dg) in weekly chart

= 1.1.0 =
* Stats dashboard with top pages, referrers and countries
* Period filter: today / 7 days / 30 days
* Catalan translation

= 1.0.0 =
* Initial release — tracking script injection and settings page

== Upgrade Notice ==

= 1.4.1 =
Before updating, please copy your site code and API token from the Settings page to a safe place.

= 1.4.0 =
Internationalisation refactor. The plugin is now ready for translation via translate.wordpress.org.

= 1.3.0 =
Adds a Google Analytics import screen: upload the Looker Studio CSV and the plugin migrates the history to GoatCounter.

= 1.2.0 =
Major dashboard redesign. Three tabs, five periods, SVG chart, day-of-week distribution.
