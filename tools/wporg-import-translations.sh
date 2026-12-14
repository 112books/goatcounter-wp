#!/usr/bin/env bash
#
# Importa la traducció catalana (.po) a translate.wordpress.org (GlotPress).
#
# GlotPress no té cap API d'escriptura: l'única manera d'enviar un .po és el
# formulari web "Import translations", que demana una sessió de
# wordpress.org (cookie). Aquest script automatitza aquest pas.
#
# Requisits:
#   - Compte de wordpress.org amb la sessió oberta al navegador.
#   - La cookie de sessió, passada amb --cookie, la variable WPORG_COOKIE o
#     el fitxer ~/.config/wporg-cookie (una sola línia: name=value; name2=value2).
#     Com obtenir-la: navegador → translate.wordpress.org (iniciat) → DevTools
#     → Xarxa → qualsevol petició a translate.wordpress.org → capçalera
#     "Cookie" → copiar-la sencera.
#
# Permisos:
#   --status waiting  (per defecte) qualsevol usuari registrat pot importar
#                     com a "Waiting"; després caldrà que un PTE/GTE ho aprovi.
#   --status current  només si tens el rol PTE/GTE del projecte; en aquest cas
#                     la importació queda aprovada directament.
#
# Ús:
#   WPORG_COOKIE="wordpress_logged_in_...=..." tools/wporg-import-translations.sh
#   tools/wporg-import-translations.sh --cookie ~/.config/wporg-cookie --status current
#   tools/wporg-import-translations.sh --dry-run
#
# Més informació: docs/peticio-pte-wordpress-org.md

set -euo pipefail

SLUG="linuxbcn-analytics-for-goatcounter"
LOCALE="ca"
SET_SLUG="default"
SUBPROJECT="stable"      # stable | dev | both
STATUS="waiting"         # waiting | current
PO=""
COOKIE="${WPORG_COOKIE:-}"
BASE_URL="https://translate.wordpress.org"
DRY_RUN=0
CHECK_ONLY=0
UA="Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36"

usage() {
	sed -n '2,31p' "$0" | sed 's/^# \{0,1\}//'
	exit "${1:-0}"
}

die() { printf '❌ %s\n' "$*" >&2; exit 1; }
say() { printf '%s\n' "$*"; }

while [[ $# -gt 0 ]]; do
	case "$1" in
		--cookie)      COOKIE="${2:-}"; shift 2 ;;
		--cookie=*)    COOKIE="${1#*=}"; shift ;;
		--po|--file)   PO="${2:-}"; shift 2 ;;
		--po=*)        PO="${1#*=}"; shift ;;
		--slug)        SLUG="${2:-}"; shift 2 ;;
		--locale)      LOCALE="${2:-}"; shift 2 ;;
		--set)         SET_SLUG="${2:-}"; shift 2 ;;
		--subproject)  SUBPROJECT="${2:-}"; shift 2 ;;
		--status)      STATUS="${2:-}"; shift 2 ;;
		--base-url)    BASE_URL="${2:-}"; shift 2 ;;
		--dry-run)     DRY_RUN=1; shift ;;
		--check)       CHECK_ONLY=1; shift ;;
		-h|--help)     usage 0 ;;
		*)             die "Opció desconeguda: $1 (fes servir --help)" ;;
	esac
done

[[ "$SUBPROJECT" == "stable" || "$SUBPROJECT" == "dev" || "$SUBPROJECT" == "both" ]] || die "--subproject ha de ser stable, dev o both"
[[ "$STATUS" == "waiting" || "$STATUS" == "current" ]] || die "--status ha de ser waiting o current"
command -v curl >/dev/null || die "Cal curl"
command -v python3 >/dev/null || die "Cal python3"

repo_root="$(cd "$(dirname "$0")/.." && pwd)"
if [[ -z "$PO" ]]; then
	PO="$repo_root/languages/${SLUG}-${LOCALE}.po"
fi
[[ -f "$PO" ]] || die "No trobo el .po: $PO (passa'l amb --po)"

# ── Cookie: pot ser una cadena, un fitxer de text o un cookie jar ──
COOKIE_STRING=""
COOKIE_JAR_IN=""
if [[ -n "$COOKIE" && -f "$COOKIE" ]]; then
	if grep -q $'\t' "$COOKIE"; then
		COOKIE_JAR_IN="$COOKIE"
	else
		COOKIE_STRING="$(tr -d '\n' < "$COOKIE")"
	fi
elif [[ -n "$COOKIE" ]]; then
	COOKIE_STRING="$COOKIE"
fi
[[ -n "$COOKIE_STRING" || -n "$COOKIE_JAR_IN" ]] || die "Falta la cookie de wordpress.org (--cookie, WPORG_COOKIE o ~/.config/wporg-cookie). Vegeu --help."

TMP="$(mktemp -d)"
JAR="$TMP/cookies.txt"
: > "$JAR"
trap 'rm -rf "$TMP"' EXIT

cookie_args=( -b "$JAR" -c "$JAR" )
[[ -n "$COOKIE_STRING" ]] && cookie_args+=( -b "$COOKIE_STRING" )
[[ -n "$COOKIE_JAR_IN" ]] && cookie_args+=( -b "$COOKIE_JAR_IN" )

decode() { python3 -c 'import sys,urllib.parse;print(urllib.parse.unquote(sys.argv[1]))' "$1"; }

# Retorna el valor d'un missatge que GlotPress desa en cookie (_gp_notice_*).
notice_from_jar() {
	local key="$1" line
	line="$(grep -i "_gp_notice_${key}" "$JAR" 2>/dev/null | tail -n1 || true)"
	[[ -z "$line" ]] && { printf ''; return 0; }
	decode "$(printf '%s' "$line" | awk -F'\t' '{print $NF}')"
}

# Llegeix els <input type="hidden"> del formulari (inclou el nonce).
parse_hidden() {
	python3 - "$1" <<'PY'
import re, sys, html
src = open(sys.argv[1], encoding='utf-8', errors='replace').read()
for tag in re.findall(r'<input[^>]*>', src, re.I):
    if not re.search(r'type=["\']?hidden', tag, re.I):
        continue
    name = re.search(r'name=["\']([^"\']+)["\']', tag, re.I)
    value = re.search(r'value=["\']([^"\']*)["\']', tag, re.I)
    if name:
        print('%s=%s' % (name.group(1), html.unescape(value.group(1) if value else '')))
PY
}

import_subproject() {
	local sub="$1"
	local url="${BASE_URL}/projects/wp-plugins/${SLUG}/${sub}/${LOCALE}/${SET_SLUG}/import-translations/"
	say "── ${sub} · ${LOCALE} ─────────────────────────────────────"
	say "URL: $url"

	local meta code redirect
	meta="$(curl -sS -A "$UA" "${cookie_args[@]}" -o "$TMP/page.html" -w '%{http_code} %{redirect_url}' "$url")"
	code="${meta%% *}"
	redirect="${meta#* }"

	case "$code" in
		200) ;;
		429) die "translate.wordpress.org està limitant les peticions (429). Espera uns minuts i torna-ho a provar." ;;
		301|302|303) die "Sessió no iniciada (redirigeix a ${redirect:-login}). La cookie de wordpress.org ha caducat o no és vàlida: copia'n una de nova." ;;
		*) die "Resposta inesperada de translate.wordpress.org (HTTP $code)." ;;
	esac

	if grep -qi 'login.wordpress.org' "$TMP/page.html" 2>/dev/null && ! grep -qi '_gp_route_nonce' "$TMP/page.html"; then
		die "El servidor ha demanat login: la cookie no és vàlida."
	fi

	local hidden=() line
	while IFS= read -r line; do
		[[ -n "$line" ]] && hidden+=("$line")
	done < <(parse_hidden "$TMP/page.html")

	local nonce_found=0 h
	for h in "${hidden[@]:-}"; do
		[[ "$h" == *nonce* ]] && nonce_found=1
	done
	[[ "$nonce_found" -eq 1 ]] || die "No s'ha trobat el nonce del formulari: potser no tens permisos o la pàgina ha canviat."

	say "Sessió vàlida · nonce detectat."

	if [[ "$CHECK_ONLY" -eq 1 ]]; then
		return 0
	fi

	local form_args=()
	for h in "${hidden[@]}"; do
		form_args+=( -F "$h" )
	done

	if [[ "$DRY_RUN" -eq 1 ]]; then
		say "(dry-run) Enviaria $(wc -c < "$PO" | tr -d ' ') bytes de $(basename "$PO") amb status=${STATUS}."
		return 0
	fi

	curl -sS -A "$UA" "${cookie_args[@]}" -L --max-redirs 5 \
		-o "$TMP/result.html" \
		-F "import-file=@${PO};filename=$(basename "$PO");type=text/plain" \
		-F "format=auto" \
		-F "status=${STATUS}" \
		-F "submit=Import" \
		"${form_args[@]}" \
		"$url" || die "Ha fallat la petició d'importació (curl)."

	local success error notice
	success="$(notice_from_jar success)"
	error="$(notice_from_jar error)"
	notice="$(notice_from_jar notice)"

	if [[ -n "$error" ]]; then
		die "GlotPress ha retornat un error: $error"
	fi
	if [[ -n "$success" ]]; then
		say "✅ $success"
		[[ -n "$notice" ]] && say "   Avís: $notice"
	else
		if grep -qiE '[0-9]+ translations? (were|was) added' "$TMP/result.html"; then
			say "✅ Import fet: $(grep -oiE '[0-9]+ translations? (were|was) added' "$TMP/result.html" | head -n1)"
		else
			die "No s'ha pogut confirmar la importació. Revisa la pàgina de resultats o el tauler de GlotPress."
		fi
	fi

	if [[ "$STATUS" == "waiting" ]]; then
		say "   Estat: Waiting. Un PTE/GTE l'ha d'aprovar (o torna a importar amb --status current quan tinguis el rol)."
	fi
}

say "Projecte: wp-plugins/${SLUG} · locale ${LOCALE} · fitxer $(basename "$PO") · estat ${STATUS}"
case "$SUBPROJECT" in
	both)
		import_subproject dev
		import_subproject stable
		;;
	*)
		import_subproject "$SUBPROJECT"
		;;
esac

say "Fet. Comprova-ho a https://translate.wordpress.org/projects/wp-plugins/${SLUG}/"
