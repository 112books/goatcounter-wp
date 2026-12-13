# Estat del projecte — LinuxBCN Analytics for GoatCounter

**Actualitzat:** 12/12/2026, nit · **Versió publicada:** 1.3.2

Document de traspàs per continuar en una finestra amb aquest projecte obert. Recull on és tot, què
s'ha fet avui i **què queda obert** (hi ha un tema important a mig resoldre).

---

## 1. On és cada cosa

| Què | On |
|---|---|
| Codi del mòdul | `~/Documents/Obsidian/goatcounter-wp` (remot `github.com:112books/goatcounter-wp`) |
| Branca i tag | `main` a `9f3e985`, tag `v1.3.2` |
| Distribució | WordPress.org, slug `linuxbcn-analytics-for-goatcounter` |
| Desplegament | `.github/workflows/deploy-to-wporg.yml` — es dispara amb qualsevol tag `v*` (10up/action-wordpress-plugin-deploy) |
| Fitxers fusionats i pegats | `~/Documents/Obsidian/carrer.cat/patches/goatcounter-wp/` (merge/, any-filter.patch, COM-APLICAR.md) |
| Instal·lat a | carrer.cat (`/home/carrer/www/wp-content/plugins/…`) i favb.cat (`/home/favb/www/…`), tots dos a **1.3.2** |

---

## 2. Què s'ha fet el 12/12

### 2.1 Filtre per any a la pantalla d'Estadístiques (1.3.1)

El mòdul només tenia períodes mòbils. Ara té una fila de pastilles amb **cada any que tingui
visites**, i tota la pantalla (mètriques, gràfic, pàgines, navegadors, països) passa a aquell any
natural. És el que cal per fer les memòries.

- `class-api.php`: `date_range()` entén un any; `get_years()` nou, amb caché de 30 minuts.
- `class-admin.php`: paràmetre `?any=2025`, nav de pastilles, gràfic mensual, títol i rang.

### 2.2 Correcció del valor de recanvi (1.3.2)

Si la consulta dels anys fallava un moment, es desava «només l'any en curs» en caché mitja hora. Ara
el recanvi no es desa mai.

### 2.3 Fusió amb la feina de la sessió paral·lela

El remot tenia 6 commits amb la **pantalla d'importació de Google Analytics** (`class-import.php`,
`assets/import.js`, `post()` a l'API, guies de migració). Es va fer base del remot + el filtre per
any a sobre. Resultat: 1.3.1 i, després, 1.3.2.

---

## 3. ⚠️ Tema obert: l'avís d'actualització no surt

**Símptoma:** un lloc amb la 1.2.2 instal·lada no rep cap avís, ni oferta de la 1.3.2, tot i que
WordPress.org en serveix la 1.3.2.

### Què s'ha comprovat (tot correcte)

| Comprovació | Resultat |
|---|---|
| API d'informació de WordPress.org | `version: 1.3.2`, `last_updated: 2026-12-12 15:42 GMT` |
| Paquet oficial `.zip` | 15 fitxers, inclou `class-import.php` i `assets/`; sintaxi OK amb PHP 8.5 |
| SVN | `trunk/readme.txt` → `Stable tag: 1.3.2`; `tags/1.3.2/goatcounter.php` existeix |
| Workflows | `v1.3.1` i `v1.3.2` acabats amb èxit |
| `wp plugin install … --force` | **Instal·la la 1.3.2 sense problema** |

### Què falla

A l'API d'actualitzacions (`POST /plugins/update-check/1.1/`) el plugin **no hi surt mai**: es va
provar enviant la 1.0.0, la 1.2.2 i la 1.3.1, i en cap cas ofereix res. La resta de plugins del lloc
sí que reben actualitzacions (11 entrades), així que l'endpoint funciona.

**Pista important:** el cos que envia aquest lloc porta el camp `plugins` amb una capa de més:

```
{"plugins":{"404-solution\/404-solution.php":{…}}}
```

WordPress l'hauria d'enviar sense el `{"plugins":…}` exterior. Cal esbrinar si això ve de WordPress
7.1 o d'algun plugin del lloc que toca `http_request_args` (Wordfence n'és el sospitós habitual).
Si el cos va mal format, l'API no pot casar cap plugin i retorna «cap actualització».

### Com continuar

1. Repetir la prova en un **WordPress net** (sense plugins) amb la 1.2.2 instal·lada. Si allà sí que
   surt l'avís, el problema és del lloc, no del plugin.
2. Si també falla en net, revisar a `wordpress.org/plugins/…/advanced/` si la versió publicada hi
   coincideix i, si no, obrir fil a `#plugins` o esperar la regeneració de la caché (fins a 12 h).
3. Mentrestant, la via que **sí que funciona** per actualitzar qualsevol lloc:

```bash
wp plugin install linuxbcn-analytics-for-goatcounter --force
```

---

## 4. Tasca pendent: text de la fitxa de WordPress.org

La descripció de https://wordpress.org/plugins/linuxbcn-analytics-for-goatcounter/#description
està en anglès i és la de la 1.2.x: **no esmenta** ni la importació de Google Analytics ni el filtre
per any.

Què cal fer, en una finestra amb aquest projecte obert:

1. Reescriure `readme.txt` → secció `== Description ==` (i `== Changelog ==` si cal).
2. Traduir-la al català i al castellà. **Atenció:** la fitxa de WordPress.org només publica el
   `readme.txt` en anglès; les traduccions de la pàgina van per GlotPress, no pel readme. Si es vol
   text en català, ha de viure al `README.md` del repositori o a la documentació del producte.
3. Revisar `Tested up to:` (ara diu 7.0; els llocs on corre van amb 7.1.5) i les captures de
   `assets/screenshots/` — n'hi ha quatre i cap ensenya el filtre per any ni la importació.
4. Publicar amb un tag nou (p. ex. `v1.3.3`) perquè el canvi de fitxa surti.

---

## 5. Lliçons apreses (per no repetir-les)

1. **`Stable tag` mana.** Les 1.2.3 a 1.2.6 es van desplegar al SVN però ningú no les va veure mai
   perquè `readme.txt` s'havia quedat a `1.2.2`. Sempre que es publiqui: header `Version`,
   `GCWP_VERSION` i `Stable tag` alhora.
2. **L'API de GoatCounter contesta `202`, no `200`.** Si el client només accepta 200, reintenta.
3. **Cada visita importada necessita una IP diferent**, o GoatCounter les col·lapsa en una.
4. **Límit de peticions**: 500 visites per petició i un sostre per hora. Amb esperes de 60 s va bé.
5. **La importació és idempotent** (es descarten les visites idèntiques): es pot repetir sense por.

---

## 6. Comandes útils

```bash
# versió publicada a WordPress.org
curl -s "https://api.wordpress.org/plugins/info/1.0/linuxbcn-analytics-for-goatcounter.json" \
  | python3 -c "import sys,json; print(json.load(sys.stdin)['version'])"

# estat dels desplegaments
gh run list --repo 112books/goatcounter-wp --limit 3

# actualitzar un lloc (la via que funciona sempre)
wp plugin install linuxbcn-analytics-for-goatcounter --force

# wp-cli als nostres servidors
ssh -i ~/.ssh/id_ed25519 carrer@vl28359.dinaserver.com \
  "/usr/local/bin/php85 -d memory_limit=512M /usr/local/bin/wp --path=/home/carrer/www …"
ssh favb "/usr/local/bin/php85 -d memory_limit=512M /usr/local/bin/wp --path=/home/favb/www …"
```
