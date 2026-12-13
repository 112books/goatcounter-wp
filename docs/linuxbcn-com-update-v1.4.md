# Actualització projecte linuxbcn.com — v1.4.x

Aplicar als dos fitxers:
- `content/projectes/linuxbcn-analytics-for-goatcounter/index.ca.md`
- `content/projectes/linuxbcn-analytics-for-goatcounter/index.en.md`

## 1. Frontmatter (als dos fitxers)

Canviar:
```
lastmod: "2026-12-12"
```

Per:
```
lastmod: "2026-12-13"
```

---

## 2. Català — reemplaçar la secció "Última actualització"

**Substituir el bloc actual** (que comença amb `## Última actualització: v1.3.2`) **per:**

```markdown
## Última actualització: v1.4.1

- **v1.4.1 — avís a la pàgina de Configuració**: recordatori perquè els usuaris guardin una còpia del codi de lloc i del token API en un lloc segur. Si es perden (per exemple després d'una reinstal·lació), cal regenerar el token a GoatCounter.
- **v1.4.0 — internacionalització completa**: tots els textos de la interfície passen per l'API de traducció de WordPress. El plugin ja es pot traduir des de [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/linuxbcn-analytics-for-goatcounter/). La traducció catalana (143 cadenes) arriba inclosa dins el paquet.
- **v1.3.2**: si la consulta a l'API falla, el filtre d'any ja no es queda encallat en un sol any.
- **v1.3.1 — filtre per any natural**: 2023, 2024, 2025, 2026… Només surten els anys amb visites, i el gràfic, el títol i el rang de dates segueixen l'any triat.
- **v1.3.0 — import des de Google Analytics**: pantalla nova *Analytics → Import* per pujar el CSV de Looker Studio i enviar l'històric a GoatCounter per API, amb les dates originals, lots de 250 visites, barra de progrés i represa si tanques la pestanya. Detecció automàtica de columnes en català, castellà i anglès.

La versió nova ja és al directori de WordPress.org i arriba com a **actualització automàtica** al tauler de WordPress, com qualsevol altre plugin del catàleg: no cal descarregar cap zip ni tocar cap fitxer.
```

---

## 3. Anglès — reemplaçar la secció "Latest update"

**Substituir el bloc actual** (que comença amb `## Latest update: v1.3.2`) **per:**

```markdown
## Latest update: v1.4.1

- **v1.4.1 — Settings page notice**: a reminder for users to keep a copy of their site code and API token in a safe place. If they are lost (for instance after reinstalling the plugin), the API token needs to be regenerated at GoatCounter.
- **v1.4.0 — full internationalisation**: every UI string now goes through WordPress's translation API. The plugin can be translated from [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/linuxbcn-analytics-for-goatcounter/). The Catalan translation (143 strings) ships bundled with the package.
- **v1.3.2**: if the API query fails, the year filter no longer gets stuck on a single year.
- **v1.3.1 — calendar-year filter**: 2023, 2024, 2025, 2026… Only years with visits are listed, and the chart, heading and date range follow the selected year.
- **v1.3.0 — Google Analytics import**: new *Analytics → Import* screen to upload the Looker Studio CSV and send the history to GoatCounter through the API, keeping the original dates, in batches of 250 visits, with a progress bar and resume if the tab is closed. Automatic column detection in Catalan, Spanish and English.

The new version is already in the WordPress.org directory and it arrives as an **automatic update** in the WordPress dashboard, like any other plugin in the catalogue: no ZIP to download and no files to touch.
```

---

## Com aplicar-ho

1. Obre els dos fitxers `index.ca.md` i `index.en.md` del projecte linuxbcn-2026.
2. Actualitza `lastmod` al frontmatter.
3. Reemplaça les seccions "Última actualització" / "Latest update" pels blocs de dalt.
4. Sync amb el teu workflow habitual (`sync-linuxbcn.sh`).
