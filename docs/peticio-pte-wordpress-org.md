# Publicar la traducció a translate.wordpress.org

Guia perquè la traducció catalana surti també a **translate.wordpress.org** (i el plugin tingui language pack oficial). El que fa servir la gent, però, **ja funciona sense això**: el .mo viatja dins del plugin (vegeu el final).

## Per què cal fer-ho a mà (o amb l'script)

- **GlotPress no té cap API d'escriptura.** No s'hi pot pujar res per SVN, per GitHub ni per cap endpoint: les traduccions només entren pel formulari web *Import translations*, amb una sessió de wordpress.org.
- El .pot del repositori **no es puja**: translate.wordpress.org genera el seu propi .pot a partir del codi de l'SVN.
- Una importació queda en estat **Waiting** fins que un **PTE** (Project Translation Editor) o un **GTE** l'aprova. El **language pack** només es crea quan hi ha **≥ 90 % de cadenes «Current»** a la subprojecció *stable*.
- El rol PTE és **manual**: es demana amb un post a <https://make.wordpress.org/polyglots/>.

## Estat actual (desembre 2026)

| Cosa | Valor |
|---|---|
| Projecte | wp-plugins/linuxbcn-analytics-for-goatcounter (subprojectes dev i stable) |
| Cadenes | 150 (el .po en porta 145: 96,7 %) |
| Català | 0 / 150 |
| Language packs | cap (api.wordpress.org/translations/plugins torna [] ) |

## Pas 1 — Importar el .po (qualsevol usuari registrat)

Amb l'script del repo (cal la cookie de sessió de wordpress.org):

```bash
# 1. Copia la cookie: navegador → translate.wordpress.org (iniciat) → DevTools → Xarxa
#    → qualsevol petició a translate.wordpress.org → capçalera "Cookie" → copiar-la
printf '%s\n' 'wordpress_logged_in_...=...' > ~/.config/wporg-cookie
chmod 600 ~/.config/wporg-cookie

# 2. Importa (per defecte: subprojecte stable, estat waiting)
tools/wporg-import-translations.sh --cookie ~/.config/wporg-cookie
```

Opcions útils:

| Opció | Per a què |
|---|---|
| `--subproject stable\|dev\|both` | Subprojecte on importar (per defecte `stable`, que és el que genera el language pack) |
| `--status waiting\|current` | `waiting` el pot fer qualsevol; `current` (aprovat directament) només amb rol PTE/GTE |
| `--check` | Només comprova que la cookie és vàlida |
| `--dry-run` | Ensenya què enviaria, sense enviar-ho |
| `--po FITXER` | Un altre .po |

La cookie caduca (uns dies) i el login té 2FA: si l'script diu «Sessió no iniciada», copia'n una de nova.
També es pot fer a mà: <https://translate.wordpress.org/projects/wp-plugins/linuxbcn-analytics-for-goatcounter/stable/ca/default/import-translations/>

> **Via GitHub Actions (opcional):** .github/workflows/import-wporg-translations.yml fa el mateix pas amb un *workflow_dispatch*. Cal el secret WPORG_COOKIE amb la cookie. Com que la cookie caduca, és millor llançar-lo a mà quan calgui que no pas automàticament a cada tag.

## Pas 2 — Demanar el rol PTE

Amb les traduccions ja a GlotPress (en *Waiting*), publica una petició a <https://make.wordpress.org/polyglots/> (**New Post**, iniciat com a @linuxbcn). Format segons el manual de Polyglots: el títol, les dades del projecte i una línia per locale que comença amb una «o» (es converteix en casella) i l'etiqueta del locale (#ca), que notifica els GTE del català.

**Text llest per enganxar:**

```text
(Post Title) PTE Request for LinuxBCN Analytics for GoatCounter

Hi!

I am the author of the plugin LinuxBCN Analytics for GoatCounter and I would like to
become a Project Translation Editor for Catalan (#ca), or to have a Catalan GTE review
the pending Catalan translations for the plugin.

The Catalan translation of the plugin is ready (145 strings) and has been imported into
GlotPress as "Waiting". It is the same translation that ships bundled in the plugin, so
having it approved would make the official language pack available as well.

- https://wordpress.org/plugins/linuxbcn-analytics-for-goatcounter/
- https://translate.wordpress.org/projects/wp-plugins/linuxbcn-analytics-for-goatcounter/

Requested PTE:

o #ca – @linuxbcn

If you have any questions, just comment here. Thank you!
```

Notes:

- El guió davant de l'URL és intencionat: evita que el fòrum l'expandeixi i és més fàcil de revisar.
- Deixa una sola línia `o #ca – @linuxbcn` (les que calguin, sempre en un sol post).
- Els revisors són voluntaris: pot trigar dies.
- La variant valenciana (ca_valencia) s'inclou automàticament en assignar PTE per ca.

## Pas 3 — Quan tinguis el rol PTE

Torna a importar amb `--status current` (o aprova les cadenes des del tauler de GlotPress):

```bash
tools/wporg-import-translations.sh --cookie ~/.config/wporg-cookie --status current
```

Amb el 96,7 % de cadenes «Current» (per sobre del 90 % que cal), WordPress.org genera el **language pack** automàticament i el plugin passa a constar com a traduït al directori.

Cada vegada que s'actualitzi el .po (nous strings), n'hi ha prou amb tornar a importar: `--status waiting` si no ets PTE, `--status current` si ho ets.

## Per què el català ja funciona sense translate.wordpress.org

El plugin porta `languages/linuxbcn-analytics-for-goatcounter-ca.mo` dins del ZIP i crida `load_plugin_textdomain()` (goatcounter.php). Com que el ZIP es desplega a l'SVN amb l'acció de GitHub al fer el tag, **qualsevol web amb WordPress en català ja veu la interfície traduïda** sense cap language pack. translate.wordpress.org només afegeix:

- que el directori el mostri com a traduït (i a les cerques en català),
- language packs automàtics (útil sobretot per a altres llengües i actualitzacions),
- la interfície col·laborativa de traducció.

Per tant: si no vols demanar el rol PTE, no passa res; el .mo incrustat continua sent la via de distribució.
