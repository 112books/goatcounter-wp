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
| 5 | Pujar el CSV a **Analytics → Importa** | WordPress |
| 6 | Comprovar les xifres | GoatCounter |
| 7 | Desactivar Site Kit / Google Analytics | WordPress |

L'ordre és important: **primer** comença a comptar GoatCounter, **després** s'importa el passat fins al dia anterior. D'aquesta manera no hi ha cap dia comptat dues vegades ni cap dia buit.

La importació la fa el propi plugin amb el token de l'API que ja tens configurat. No cal terminal, ni Python, ni pujar cap fitxer a goatcounter.com.

---

## Abans de començar

Necessites:

- **Accés a la propietat de Google Analytics 4** del web, com a mínim amb el rol *Lector*. Si fins ara feies servir Site Kit, la propietat és la que surt a *Site Kit → Configuració → Analytics*.
- **Un compte de GoatCounter** amb el web creat. És gratuït per a ús no comercial i webs petits: <https://www.goatcounter.com>.
- **El plugin configurat** (codi de lloc i token API) i activat al web, de manera que ja estigui comptant visites.

**Desactivar Site Kit no esborra res de Google Analytics.** Site Kit només connecta el WordPress amb Google, i les dades es queden a la propietat GA4. Per tant, l'exportació es pot fer abans o després de desactivar-lo. El que **no** s'ha de fer és esborrar la propietat GA4 fins que tinguis l'exportació feta i guardada.

> Universal Analytics (l'antic GA, amb ID `UA-…`) ja no existeix: Google en va esborrar les dades l'1 de juliol de 2024. Si en tens exportacions antigues en CSV, també les pots importar sempre que tinguin les columnes de data, pàgina i visites.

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

Amb molts anys o moltes pàgines, exporta **un any per fitxer**: canvia l'interval de dates i torna a exportar. Cada fitxer s'importa per separat des del plugin.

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

## 5. Importar des del WordPress

1. Ves a **Analytics → Importa**.
2. **Fitxer CSV**: arrossega o tria el fitxer exportat de Looker Studio (o de GA4). Admet `.csv`, `.txt` i `.csv.gz` de fins a 25 MB.
3. **Últim dia a importar**: el dia anterior a la data d'inici de GoatCounter. És el guarda que evita dies duplicats. Les files posteriors es descarten.
4. **Factor de calibratge** (opcional): el del pas 4. Deixa-ho a `1` si no l'has calculat.
5. **Marca de procedència** (opcional): per defecte `Google Analytics (importat)`. És el text que sortirà com a procedència (*referrer*) de cada visita importada, perquè es vegi quina part ve de la importació.
6. Fes clic a **Analitza el fitxer**. El plugin llegeix el CSV i mostra un resum:

   ```
   Visites a importar    48.211
   Pàgines                  312
   Dies                    1.733
   Període     2022-03-14 → 2026-12-10
   Files saltades              4
   Peticions a l'API         193
   ```

   Les files saltades (*skipped*) són normalment la fila de totals de GA o les pàgines `(not set)`. És normal.
7. Revisa el resum i fes clic a **Importa les visites**.

La importació va per lots de 250 visites i respecta el límit de peticions de l'API (4 per segon). Per a unes 50.000 visites triga **un parell de minuts**. La barra de progrés mostra quantes visites s'han enviat.

**Deixa la pestanya oberta fins que acabi.** Si la tanques o es talla la connexió, no passa res: les visites ja enviades es queden, i en tornar a **Analytics → Importa** veuràs un avís *"Hi ha una importació a mitges"* amb un botó per **reprendre-la** on ho va deixar. No tornis a pujar el fitxer des de zero: les visites enviades es comptarien dues vegades.

Quan acaba, GoatCounter pot trigar fins a 10 segons a mostrar les noves xifres al tauler.

> ⚠️ **No hi ha cap botó per desfer una importació.** L'única manera d'eliminar-la és esborrar **totes** les dades del web, incloses les reals. Per això:
> - fes la importació **poc després d'activar GoatCounter**, quan encara hi ha poques dades reals, o bé
> - fes primer una **prova en un web de proves**. A GoatCounter: *Settings → Sites → Add new site*, importa-hi el mateix fitxer, comprova-ho, i després repeteix-ho al web real.

Si tens diversos fitxers (un per any), importa'ls un darrere l'altre. Cada importació **s'afegeix** a les dades existents: comença pel més antic.

## 6. Comprovar les xifres

1. Al tauler de GoatCounter, tria un mes antic (per exemple, el mateix mes de l'any passat) i compara el total amb GA4. Si has fet servir el factor, multiplica la xifra de GA4 pel factor abans de comparar.
2. A **Referrers** hi ha de sortir "Google Analytics (importat)" als períodes importats.
3. Comprova que el dia del canvi no hi hagi ni un pic doble ni un buit.

El tauler del plugin dins de WordPress mostra com a màxim el darrer any (365 dies). Per a períodes més antics o comparatives interanuals, fes servir el tauler de goatcounter.com, que accepta qualsevol rang.

## 7. Desactivar Site Kit / Google Analytics

1. **WordPress → Plugins →** desactiva **Site Kit by Google**, i esborra'l si vols.
2. Assegura't que no queda cap altre codi de GA al web. Pot venir del tema, d'un plugin de capçalera o de Tag Manager. Mira el codi font de la portada (Ctrl+U o Cmd+Opció+U) i busca `gtag`, `googletagmanager` o `G-`.
3. Si ja no queda cap eina de Google que posi cookies, potser el bàner de cookies ja no cal, o es pot simplificar el text. Revisa-ho segons les altres eines que facis servir.
4. **Guarda els CSV** (els originals de GA4) amb la documentació del web. Són la còpia de seguretat de l'històric. Pots mantenir la propietat GA4 uns mesos com a arxiu abans d'esborrar-la.

---

## Què es conserva i què no

| Dada | Es conserva? | Notes |
|---|---|---|
| Visites per pàgina i per dia | ✅ | Aproximat: sessions de GA4, escalades pel factor si l'has fet servir |
| Totals mensuals / anuals | ✅ | Per a informes i comparatives |
| Pàgines més vistes | ✅ | |
| Hora de la visita | ❌ | Repartida uniformement dins de cada dia (UTC) |
| Procedència | ❌ | Totes apareixen com a "Google Analytics (importat)" |
| Navegadors, sistemes, pantalles | ❌ | |
| Països | ❌ | |
| Títol de la pàgina | ❌ | GoatCounter el treu de les visites noves |

**Redactat suggerit per als informes:**

> *Les xifres anteriors al [data d'inici] provenen de Google Analytics i es van importar a GoatCounter de manera aproximada (sessions per pàgina i dia[, ajustades per un factor de X]). Com que les dues eines mesuren de manera diferent, les comparatives entre aquests períodes són orientatives.*

---

## Problemes freqüents

**"No s'ha trobat la columna de data" (o pàgina / visites).** L'exportació fa servir uns altres noms de columna, per exemple perquè Looker o GA estan en un altre idioma. El missatge llista les columnes que ha trobat. Torna a exportar amb les columnes **Data**, **Ruta de la pàgina i classe de pantalla** i **Sessions**.

**No reconeix les dates.** El plugin accepta dates com `20240305`, `2024-03-05`, `05/03/2024`, `Mar 5, 2024`, `5 de març 2025`, `10 d'oct. 2025` i `5 de marzo de 2025` — en anglès, català i castellà, amb el mes sencer o abreujat, segons l'idioma de l'informe de Looker Studio. Si Looker exporta un altre format, canvia el tipus del camp *Data* a la taula: clica la icona del camp → *Tipus → Data (YYYYMMDD)*.

**"El fitxer supera els 25 MB" o "El fitxer és massa gran per al límit del servidor".** Exporta **un any per fitxer** i importa'ls d'un en un.

**"Totes les files són posteriors a l'últim dia a importar".** La data d'inici de GoatCounter és anterior a totes les dades del CSV. Revisa el camp *Últim dia a importar*.

**"La sessió d'importació ha caducat".** Ha passat més de 24 h des de l'anàlisi, o s'ha esborrat el fitxer temporal. Torna a analitzar el fitxer.

**"GoatCounter ha refusat el lot".** El token API pot haver caducat o no tenir permís per comptar visites. Comprova'l a *Analytics → Configuració*. Les visites ja enviades es mantenen.

**Pàgines duplicades amb i sense barra final (`/contacte` i `/contacte/`).** GoatCounter desa la ruta tal com arriba, i WordPress normalment posa barra final. Si l'exportació de GA no la inclou, les pàgines antigues i les noves sortiran per separat. Revisa les dues versions a GoatCounter.

**Una fila "(other)" a GA4.** GA4 agrupa les pàgines de poc trànsit quan hi ha massa combinacions pàgina/dia. Exporta períodes més curts (un any o un trimestre per fitxer). El plugin salta aquesta fila.

**He importat el mateix fitxer dues vegades.** Les visites estan duplicades. L'única solució és *Clear all existing pageviews* (que també esborra les dades reals) i tornar-ho a importar tot. Per això val la pena provar-ho abans en un web de proves.

---

## Alternativa avançada (línia de comandes)

Si prefereixes generar el fitxer de GoatCounter fora del WordPress (per exemple, per importar-lo manualment a goatcounter.com o per treballar sense connexió), al repositori hi ha el conversor [`tools/ga4-to-goatcounter.py`](../tools/ga4-to-goatcounter.py):

```bash
python3 ga4-to-goatcounter.py export-ga4.csv importacio-goatcounter.csv.gz --until 2026-12-10
```

Genera un CSV en el format d'exportació de GoatCounter, que es pot pujar a *GoatCounter → Settings → Export/import → Import from CSV* (sense marcar *"Clear all existing pageviews"*). Fa la mateixa aproximació que el plugin, però amb dos passos manuals més.
