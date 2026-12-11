# Migrar l'històric de Google Analytics a GoatCounter

Guia pas a pas per deixar de fer servir Google Analytics (o Google Site Kit) i passar a **LinuxBCN Analytics for GoatCounter** sense perdre les xifres dels anys anteriors. Així es poden continuar fent informes anuals i comparatives.

*[English version](migrating-from-google-analytics.md)*

> **Les dades importades són aproximades.** Google Analytics només deixa exportar xifres agregades (per exemple, "120 sessions a /contacte el 5 de març"). GoatCounter guarda visites individuals, així que cada sessió es converteix en una visita sintètica repartida al llarg del dia. Es conserven les **visites per pàgina i per dia**. **No** es conserven les hores, els navegadors, els sistemes, les mides de pantalla ni els països.

---

## Resum del procés

| # | Pas | On |
|---|---|---|
| 1 | Activar GoatCounter i deixar-lo comptant | WordPress |
| 2 | Apuntar la data d'inici de GoatCounter | — |
| 3 | Exportar l'històric de GA4 fins al dia anterior | Looker Studio o GA4 |
| 4 | (Opcional) Calcular el factor de calibratge | — |
| 5 | Convertir el CSV al format de GoatCounter | Ordinador (Python) |
| 6 | Importar el fitxer a GoatCounter | goatcounter.com |
| 7 | Comprovar les xifres | GoatCounter |
| 8 | Desactivar Site Kit / Google Analytics | WordPress |

L'ordre és important: **primer** comença a comptar GoatCounter, **després** s'importa el passat fins al dia anterior. D'aquesta manera no hi ha cap dia comptat dues vegades ni cap dia buit.

---

## Abans de començar

Necessites:

- **Accés a la propietat de Google Analytics 4** del web, com a mínim amb el rol *Lector*. Si fins ara feies servir Site Kit, la propietat és la que surt a *Site Kit → Configuració → Analytics*.
- **Un compte de GoatCounter** amb el web creat. És gratuït per a ús no comercial i webs petits: <https://www.goatcounter.com>.
- **Python 3** per executar el conversor. Al macOS i a la majoria de Linux ja hi és. Ho pots comprovar amb `python3 --version`.
- El fitxer [`tools/ga4-to-goatcounter.py`](../tools/ga4-to-goatcounter.py) d'aquest repositori.

**Desactivar Site Kit no esborra res de Google Analytics.** Site Kit només connecta el WordPress amb Google, i les dades es queden a la propietat GA4. Per tant, l'exportació es pot fer abans o després de desactivar-lo. El que **no** s'ha de fer és esborrar la propietat GA4 fins que tinguis l'exportació feta i guardada.

> Universal Analytics (l'antic GA, amb ID `UA-…`) ja no existeix: Google en va esborrar les dades l'1 de juliol de 2024. Si en tens exportacions antigues en CSV, també les pots convertir indicant-ne les columnes (vegeu [Problemes freqüents](#problemes-freqüents)).

---

## 1. Activar GoatCounter

1. Instal·la i activa **LinuxBCN Analytics for GoatCounter** al WordPress.
2. A *Analytics → Configuració*, posa el codi del web i el token de l'API (vegeu el [README](../README.md#configuració)).
3. **Deixa Site Kit actiu de moment.** Durant uns dies els dos sistemes funcionaran alhora. No és cap problema, i aquest període serveix per calibrar (pas 4).

## 2. Apuntar la data d'inici

Apunta el **primer dia complet** en què GoatCounter ha comptat. Per exemple, si l'has activat el 10 de desembre a la tarda, la data d'inici és l'**11 de desembre**.

L'exportació de Google Analytics arribarà fins al **dia anterior** (en aquest exemple, el 10 de desembre).

## 3. Exportar l'històric de Google Analytics 4

Calen tres columnes: **data**, **ruta de la pàgina** i **sessions**.

### Opció A: Looker Studio (recomanada, tot l'històric)

Looker Studio llegeix les dades agregades de GA4. **No està afectat pel període de retenció de dades** de GA4, de manera que pot arribar fins al dia en què es va crear la propietat.

1. Entra a <https://lookerstudio.google.com> amb el compte de Google que té accés a GA4.
2. **Crea → Informe**.
3. A *Afegeix dades a l'informe*, tria el connector **Google Analytics**, selecciona el compte i la propietat del web i fes clic a **Afegeix**.
4. Si Looker ha creat una taula automàticament, selecciona-la. Si no, ves a **Insereix → Taula**.
5. Al panell de la dreta (*Configuració*):
   - **Dimensions:** treu les que hi hagi i afegeix **Data** (*Date*) i **Ruta de la pàgina i classe de pantalla** (*Page path and screen class*).
   - **Mètrica:** treu les que hi hagi i afegeix **Sessions**.
   - **Interval de dates:** *Personalitzat*. Des del dia en què es va crear la propietat GA4 fins al **dia anterior a la data d'inici de GoatCounter**.
6. Fes clic als **tres punts ⋮** de la taula → **Exporta** → **CSV** → *Exporta*.

Amb molts anys o moltes pàgines, exporta **un any per fitxer**: canvia l'interval de dates i torna a exportar. Cada fitxer es converteix i s'importa per separat.

### Opció B: Explora, dins de GA4 (només els últims 2 o 14 mesos)

Les exploracions de GA4 **només veuen les dades dins del període de retenció**. Per defecte són 2 mesos, i com a màxim 14 a la versió gratuïta. Ho pots consultar a *Administració → Recollida i modificació de dades → Retenció de dades*. Fes servir aquesta opció només si l'històric és curt o si ja tens la resta exportada.

1. A GA4, ves a **Explora → Forma lliure**.
2. A *Variables*, importa (+) les dimensions **Data** i **Ruta de la pàgina i classe de pantalla**, i la mètrica **Sessions**.
3. Arrossega les dues dimensions a **Files** i *Sessions* a **Valors**.
4. A *Files → Mostra les files*, posa el màxim. Ajusta l'interval de dates a dalt de tot.
5. Fes clic a la icona **Baixa les dades** (fletxa avall, a dalt a la dreta) → **CSV**.

### Per què Sessions i no Visualitzacions?

GoatCounter compta una **visita** per pàgina i per sessió. Si algú recarrega una pàgina tres vegades, GA4 hi compta 3 visualitzacions, però GoatCounter hi compta 1 visita. La mètrica de GA4 que s'hi assembla més és **Sessions** amb la dimensió de ruta de pàgina. Si fas servir *Visualitzacions* (*Views*), les xifres antigues sortiran més altes que les de GoatCounter.

## 4. (Opcional) Calcular el factor de calibratge

Google Analytics i GoatCounter no donaran mai les mateixes xifres:

- **Bàner de cookies:** si el web feia servir GA amb consentiment, GA només comptava els visitants que acceptaven les cookies. GoatCounter no necessita consentiment i ho compta tot, així que normalment dona **xifres més altes**.
- **Bloquejadors de publicitat:** bloquegen GA molt més sovint que GoatCounter.

Si has tingut tots dos sistemes funcionant alhora uns dies (pas 1), compara un mateix període complet. Per exemple, una setmana:

```
factor = visites a GoatCounter ÷ sessions a GA4
```

Exemple: GoatCounter compta 1.380 visites i GA4 1.000 sessions → `factor = 1.38`.

Amb aquest factor, les xifres importades quedaran a la mateixa escala que les noves, i les comparatives entre anys seran més justes. Si no el calcules, s'importen les xifres de GA tal qual (factor 1). Sigui quin sigui el cas, **deixa'n constància a l'informe**.

## 5. Convertir el CSV

Obre el Terminal a la carpeta on tens el conversor i el CSV exportat:

```bash
python3 ga4-to-goatcounter.py export-ga4.csv importacio-goatcounter.csv.gz --until 2026-12-10
```

- `--until`: l'últim dia que s'importa, és a dir, el **dia anterior** a la data d'inici de GoatCounter. Protegeix contra dies duplicats encara que l'exportació inclogui massa dies.
- `--factor 1.38`: aplica el factor de calibratge del pas 4 (opcional).
- `--since 2023-01-01`: per importar només a partir d'una data (opcional).
- Si el fitxer de sortida acaba en `.gz`, es comprimeix. És recomanable, perquè ocupa molt menys.

El conversor escriu un resum com aquest:

```
Wrote 48211 pageviews for 312 pages, 2022-03-14 → 2026-12-10, to importacio-goatcounter.csv.gz (4 rows skipped)
```

Les files saltades (*skipped*) són normalment la fila de totals de GA o pàgines `(not set)`. És normal.

**Com queden marcades les dades importades:** cada visita importada té com a procedència (*referrer*) el text **"Google Analytics (importat)"**. A GoatCounter es veu clarament quina part de cada període ve de la importació. Si no ho vols, afegeix `--mark ""`.

## 6. Importar a GoatCounter

> ⚠️ **No hi ha cap botó per desfer una importació.** L'única manera d'eliminar-la és esborrar **totes** les dades del web, incloses les reals. Per això:
> - fes la importació **poc després d'activar GoatCounter**, quan encara hi ha poques dades reals, o bé
> - fes primer una **prova en un web de proves**. A GoatCounter: *Settings → Sites → Add new site*, importa-hi el fitxer, comprova-ho i després repeteix-ho al web real.

1. Entra a GoatCounter i ves a **Settings → Export/import**. L'adreça és `https://EL-TEU-CODI.goatcounter.com/settings/export`.
2. A l'apartat **Import from CSV**, tria el fitxer (`.csv` o `.csv.gz`, màxim 500 MB).
3. **NO marquis** *"Clear all existing pageviews"*: esborraria totes les dades actuals.
4. Fes clic a **Start import**.

La importació es fa en segon pla. GoatCounter t'envia un correu quan acaba, amb el nombre de files importades i els errors, si n'hi ha. Les estadístiques poden trigar uns minuts a actualitzar-se.

Si tens diversos fitxers (un per any), importa'ls un rere l'altre. Cada importació s'**afegeix** a les dades que ja hi ha.

> A la mateixa pàgina hi ha l'opció **"Totals from Google Analytics"**. **No és la que necessites:** importa només el total per pàgina, sense dates, i aquestes xifres no surten als gràfics ni als informes. Només serveix per al comptador públic de visites.

## 7. Comprovar les xifres

1. Al tauler de GoatCounter, tria un mes antic (per exemple, el mateix mes de l'any passat) i compara el total amb el de GA4. Si has fet servir `--factor`, multiplica la xifra de GA4 pel factor abans de comparar.
2. A **Referrers** hi ha d'aparèixer "Google Analytics (importat)" en els períodes importats.
3. Comprova que el dia de canvi no tingui un pic doble ni un forat.

El tauler del plugin dins del WordPress mostra com a màxim l'últim any (365 dies). Per a informes de períodes més antics o comparatives entre anys, fes servir el tauler de goatcounter.com, que permet triar qualsevol interval de dates.

## 8. Desactivar Site Kit / Google Analytics

1. **WordPress → Extensions →** desactiva **Site Kit by Google** i, si vols, elimina'l.
2. Comprova que no quedi cap altre codi de GA al web. Pot venir del tema, d'una extensió de capçaleres o de Tag Manager. Mira el codi font de la portada (Ctrl+U o Cmd+Opció+U) i busca `gtag`, `googletagmanager` o `G-`.
3. Si ja no queda cap eina de Google que posi cookies, és possible que el bàner de cookies ja no faci falta, o que se'n pugui simplificar el text. Revisa-ho segons les altres eines que facis servir.
4. **Guarda els CSV exportats** (els originals de GA4 i els convertits) juntament amb la documentació del web. Són la còpia de seguretat de l'històric. La propietat GA4 es pot mantenir uns mesos com a arxiu abans d'esborrar-la.

---

## Què es conserva i què no

| Dada | Es conserva? | Notes |
|---|---|---|
| Visites per pàgina i per dia | ✅ | Aproximades: sessions de GA4, amb el factor de calibratge si l'has aplicat |
| Totals per mes / any | ✅ | Per a informes anuals i comparatives |
| Pàgines més visitades | ✅ | |
| Hora de la visita | ❌ | Repartides uniformement al llarg de cada dia (UTC) |
| Procedència (referrers) | ❌ | Totes surten com a "Google Analytics (importat)" |
| Navegadors, sistemes, pantalles | ❌ | |
| Països | ❌ | |
| Títol de la pàgina | ❌ | GoatCounter l'agafa de les visites noves |

**Text suggerit per als informes:**

> *Les dades anteriors al [data d'inici] provenen de Google Analytics i s'han importat a GoatCounter de manera aproximada (sessions per pàgina i dia[, ajustades amb un factor de X]). Les diferències de metodologia entre totes dues eines fan que les comparatives entre aquests períodes siguin orientatives.*

---

## Problemes freqüents

**"Could not find the date column" (o path / count).** L'exportació té les columnes amb un altre nom, per exemple si l'idioma de Looker o GA és diferent. El missatge mostra els noms que ha trobat. Indica'ls tu mateix:

```bash
python3 ga4-to-goatcounter.py export.csv sortida.csv.gz \
  --date-col "Data" --path-col "Ruta de la pàgina" --count-col "Sessions"
```

**"unrecognised date".** El conversor accepta dates com `20240305`, `2024-03-05`, `05/03/2024`, `Mar 5, 2024`, `5 Mar 2024`, `5 de març 2025` i `5 de marzo de 2025`. És a dir, les dates en anglès, català i castellà que exporta Looker Studio segons l'idioma de l'informe, amb el mes complet o abreujat. Si Looker exporta un altre format, canvia el tipus del camp *Data* a la taula: fes clic a la icona del camp → *Tipus → Data (AAAAMMDD)*.

Els noms de columna també es detecten sols en anglès, català i castellà (*Data*, *Camí de la pàgina i classe de pantalla*, *Sessions*…). Si no els troba, el missatge d'error mostra els noms que ha llegit i els pots indicar amb `--date-col`, `--path-col` i `--count-col`.

**Pàgines duplicades amb i sense barra final (`/contacte` i `/contacte/`).** GoatCounter guarda la ruta tal com arriba, i el WordPress normalment fa servir la barra final. Si l'exportació de GA no la porta, les pàgines antigues i les noves sortiran separades. Revisa les dues versions a GoatCounter.

**Una fila "(other)" a GA4.** GA4 agrupa les pàgines poc visitades quan hi ha moltes combinacions de pàgina i dia. Exporta per períodes més curts (un any o un trimestre per fitxer). El conversor salta aquesta fila.

**El correu de GoatCounter diu que hi ha errors.** Normalment es deuen a files mal formades. Comprova que el fitxer que has pujat és el que ha generat el conversor (el que comença per `2Path,Title,…`) i no l'exportació original de GA.

**He importat dues vegades el mateix fitxer.** Les visites s'han duplicat. L'única solució és *Clear all existing pageviews* (que també esborra les dades reals) i tornar a importar-ho tot. Per això convé fer primer la prova en un web de proves.
