#!/usr/bin/env python3
"""
Convert a Google Analytics 4 CSV export (date + page path + count) into a
GoatCounter CSV import file (export format version 2).

GA4 only exports aggregated numbers (e.g. "120 sessions on /contact on
2024-03-05"). GoatCounter imports individual pageviews, so every counted
unit becomes one synthetic pageview, spread evenly over that day (UTC).
The result is an APPROXIMATION: totals per page per day are kept, but hours,
browsers, systems, screen sizes and countries are not.

Usage:
    python3 ga4-to-goatcounter.py ga4-export.csv goatcounter-import.csv
    python3 ga4-to-goatcounter.py ga4.csv out.csv --until 2026-11-30 --factor 0.9

Then upload out.csv in GoatCounter: Settings → Export/import → "Import from CSV"
(do NOT tick "Clear all existing pageviews").

Docs: docs/migracio-google-analytics.md
"""

import argparse
import csv
import datetime as dt
import gzip
import io
import re
import sys

# Header names GA4 / Looker Studio may use, in English and Catalan/Spanish.
DATE_COLS = ["date", "data", "fecha", "day", "dia", "día"]
PATH_COLS = [
    "page path and screen class", "page path", "landing page",
    "ruta de la pàgina i classe de pantalla", "ruta de la pàgina",
    "camí de la pàgina i classe de pantalla", "camí de la pàgina",
    "pàgina de destinació",
    "ruta de la página y clase de pantalla", "ruta de la página",
    "pagepath", "pagepathplusquerystring",
]
COUNT_COLS = [
    "sessions", "sesiones", "views", "vistes", "visualitzacions", "vistas",
    "screenpageviews", "active users", "usuaris actius", "usuarios activos",
]

# GoatCounter CSV export format, version 2 (see goatcounter exportcsv.go).
GC_HEADER = [
    "2Path", "Title", "Event", "UserAgent", "Browser", "System", "Session",
    "Bot", "Referrer", "Referrer scheme", "Screen size", "Location",
    "FirstVisit", "Date",
]

DATE_FORMATS = ["%Y%m%d", "%Y-%m-%d", "%d/%m/%Y", "%b %d, %Y", "%d %b %Y"]

# Looker Studio exports dates in the language of the report: "5 de març 2025",
# "10 d’oct. 2025", "5 de marzo de 2025". Only the first three letters are
# looked at, so the full names and the abbreviations both work. Catalan and
# Spanish share most of them ("mar" = març/marzo); the rest are listed apart.
MONTH_PREFIXES = {
    "gen": 1, "ene": 1,   # gener / enero
    "feb": 2,
    "mar": 3,             # març / marzo
    "abr": 4,
    "mai": 5, "may": 5,   # maig / mayo
    "jun": 6,
    "jul": 7,
    "ago": 8, "ag": 8,    # agost is abbreviated "ag."
    "set": 9, "sep": 9,   # setembre / septiembre
    "oct": 10,
    "nov": 11,
    "des": 12, "dic": 12,  # desembre / diciembre
}

ROMANCE_DATE_RE = re.compile(
    r"^(\d{1,2})\s*(?:d[e'’´]?\s*)?([^\W\d_]+)\.?\s*(?:de\s+)?(\d{4})$",
    re.UNICODE,
)


def parse_date(value):
    v = value.strip()
    for fmt in DATE_FORMATS:
        try:
            return dt.datetime.strptime(v, fmt).date()
        except ValueError:
            pass
    m = ROMANCE_DATE_RE.match(v.lower())
    if m and m.group(2)[:3] in MONTH_PREFIXES:
        try:
            return dt.date(int(m.group(3)), MONTH_PREFIXES[m.group(2)[:3]], int(m.group(1)))
        except ValueError:
            pass
    raise ValueError(
        f"unrecognised date {value!r} (expected e.g. 20240305, 2024-03-05, "
        f"Mar 5, 2024, 5 de març 2025 or 5 de marzo de 2025)"
    )


def parse_count(value):
    v = value.strip().replace(" ", "").replace(" ", "")
    if v in ("", "-", "(not set)"):
        return 0
    # Thousands separators: "1,234" / "1.234". GA counts are integers.
    v = re.sub(r"[.,](?=\d{3}\b)", "", v)
    return int(float(v.replace(",", ".")))


def normalise_path(value):
    p = value.strip()
    if not p or p.lower() in ("(not set)", "(other)"):
        return None
    if p.startswith("http://") or p.startswith("https://"):
        p = "/" + p.split("/", 3)[3] if p.count("/") >= 3 else "/"
    if not p.startswith("/"):
        p = "/" + p
    return p


def find_col(header, wanted, override, what):
    names = [h.strip().lower() for h in header]
    if override:
        o = override.strip().lower()
        if o in names:
            return names.index(o)
        sys.exit(f"Column {override!r} not found. Columns: {header}")
    for w in wanted:
        if w in names:
            return names.index(w)
    sys.exit(f"Could not find the {what} column. Columns: {header}\n"
             f"Use --{what}-col to name it.")


def read_rows(path):
    """Read the GA4 CSV, skipping the '#' comment block GA4 puts on top."""
    opener = gzip.open if path.endswith(".gz") else open
    with opener(path, "rt", encoding="utf-8-sig", newline="") as fh:
        lines = [l for l in fh if not l.startswith("#") and l.strip()]
    return list(csv.reader(io.StringIO("".join(lines))))


def main():
    ap = argparse.ArgumentParser(description=__doc__,
                                 formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("input", help="GA4 CSV export (date, page path, count)")
    ap.add_argument("output", help="GoatCounter CSV to write (.csv or .csv.gz)")
    ap.add_argument("--date-col", help="name of the date column")
    ap.add_argument("--path-col", help="name of the page path column")
    ap.add_argument("--count-col", help="name of the count column (Sessions recommended)")
    ap.add_argument("--since", help="first day to include, YYYY-MM-DD")
    ap.add_argument("--until", help="last day to include, YYYY-MM-DD "
                                    "(the day BEFORE GoatCounter started counting)")
    ap.add_argument("--factor", type=float, default=1.0,
                    help="multiply every count, e.g. 0.85 to match GoatCounter levels")
    ap.add_argument("--mark", default="Google Analytics (importat)",
                    help="referrer text used to flag imported rows; '' to disable")
    args = ap.parse_args()

    rows = read_rows(args.input)
    if not rows:
        sys.exit("Input file is empty.")
    header, body = rows[0], rows[1:]
    di = find_col(header, DATE_COLS, args.date_col, "date")
    pi = find_col(header, PATH_COLS, args.path_col, "path")
    ci = find_col(header, COUNT_COLS, args.count_col, "count")

    since = dt.date.fromisoformat(args.since) if args.since else None
    until = dt.date.fromisoformat(args.until) if args.until else None

    totals = {}  # (date, path) -> count
    skipped = 0
    for n, row in enumerate(body, start=2):
        if len(row) <= max(di, pi, ci):
            skipped += 1
            continue
        try:
            day = parse_date(row[di])
        except ValueError:
            # Totals / "Grand total" lines and similar.
            skipped += 1
            continue
        path = normalise_path(row[pi])
        if path is None:
            skipped += 1
            continue
        if (since and day < since) or (until and day > until):
            continue
        count = round(parse_count(row[ci]) * args.factor)
        if count > 0:
            totals[(day, path)] = totals.get((day, path), 0) + count

    if not totals:
        sys.exit("No usable rows found. Check the columns and the date range.")

    opener = gzip.open if args.output.endswith(".gz") else open
    written = 0
    with opener(args.output, "wt", encoding="utf-8", newline="") as fh:
        w = csv.writer(fh)
        w.writerow(GC_HEADER)
        for (day, path), count in sorted(totals.items()):
            start = dt.datetime.combine(day, dt.time(0, 0), tzinfo=dt.timezone.utc)
            step = 86400 / count
            for k in range(count):
                written += 1
                ts = start + dt.timedelta(seconds=int(step * k + step / 2))
                w.writerow([
                    path, "", "false", "", "", "",
                    f"{written:032x}",                   # unique session per row
                    "0",                                 # not a bot
                    args.mark, "o" if args.mark else "",  # referrer + scheme "other"
                    "", "",                              # screen size, location
                    "true",                              # counted as a visit
                    ts.strftime("%Y-%m-%dT%H:%M:%SZ"),
                ])

    days = sorted({d for d, _ in totals})
    print(f"Wrote {written} pageviews for {len({p for _, p in totals})} pages, "
          f"{days[0]} → {days[-1]}, to {args.output}"
          + (f" ({skipped} rows skipped)" if skipped else ""))


if __name__ == "__main__":
    main()
