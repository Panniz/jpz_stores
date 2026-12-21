# jpz_stores – Pagine negozi

Modulo PrestaShop 9 che crea una pagina per ogni negozio fisico, per la ricerca locale su Google.

- URL multilingua sotto la pagina "Negozi" di PrestaShop: `/it/negozi/jesolo`, `/en/stores/jesolo`, `/de/<url pagina negozi in tedesco>/jesolo`.
  Il prefisso è l'URL della pagina `stores` in *Preferenze > SEO e URL*; lo slug si sceglie per lingua.
- Indirizzo, orari, telefono, email e coordinate vengono dai negozi del back office (*Parametri negozio > Contatti > Negozi*): si mantengono in un posto solo.
- Per ogni negozio, da *Parametri negozio > Contatti > Pagine negozi*: pubblicata sì/no, slug, H1, meta title e description, testo (IT/EN/DE), link alla scheda Google Business, brand trattati, foto con testo alternativo per lingua.
- Dati strutturati JSON-LD `ShoeStore` generati dai dati sopra: indirizzo, coordinate, orari (`openingHoursSpecification`, letti dal testo degli orari tipo `09:00 - 12:30`), telefono, foto, brand, `sameAs` verso la scheda Google, `hasMap`, `parentOrganization`. Il BreadcrumbList lo stampa già il tema.
- `hreflang` con lo slug giusto per ogni lingua; uno slug di un'altra lingua fa 301 all'indirizzo corretto.
- Pagina spenta: 404 per i visitatori, visibile solo dal link "Anteprima" del back office (token HMAC, `noindex`).
- Mappa statica sempre visibile: un'immagine composta sul server con le tessere di OpenStreetMap e un segnaposto sulle coordinate del negozio, salvata in `img/jpz_stores/map-<negozio>-<hash>.png/.webp`. Si crea alla prima visita e si rigenera solo se cambiano le coordinate; se le tessere non si scaricano riprova dopo un'ora e intanto la pagina resta senza mappa. Il visitatore non contatta servizi terzi (niente cookie, niente consenso); il clic apre Google Maps con le indicazioni stradali.
- Foto caricate ridisegnate con GD in 1600 e 800 px, JPEG + WebP, in `img/jpz_stores/`: l'originale non si salva, quindi spariscono EXIF e posizione GPS; la rotazione EXIF dei telefoni viene applicata prima.
- Hook:
  - `displayStorePageLink` (personalizzato): link "Scopri il negozio" da usare nel tema, es. in `templates/cms/stores.tpl`:
    `{hook h='displayStorePageLink' id_store=$store.id name=$store.name}`
  - `displayHome`: blocco "I nostri negozi", spento di default (si attiva dalla pagina del modulo).
  - `gSitemapAppendUrls`: le pagine pubblicate (con le foto) entrano nella sitemap del modulo gsitemap.
  - `actionAfterLoadRoutes`: rotte multilingua.
  - `actionObjectStoreDeleteAfter`: cancellando un negozio si cancellano pagina e foto.

## Strumenti MCP

Se è installato il modulo **PrestaShop MCP Server** (`ps_mcp_server`), il modulo gli aggiunge tre strumenti
(il client li vede come `jpz_stores-list_store_pages` ecc.):

| Strumento | Cosa fa | Scrive? |
|---|---|---|
| `list_store_pages` | Negozi del back office con lo stato della pagina: attiva, slug, H1, se meta, testo, link Google, brand e foto sono compilati, URL pubblico. | No |
| `get_store_page` | Tutti i campi di una pagina in ogni lingua, URL pubblico e di anteprima, brand, foto con didascalie, più indirizzo, telefono e coordinate del negozio (solo lettura). | No |
| `update_store_page` | Modifica `active`, `slug`, `title`, `meta_title`, `meta_description`, `content` (HTML), `google_business_url`, `manufacturers` (sostituisce l'elenco), didascalie e posizione delle foto. | Sì |

- Cambiano solo i campi e le lingue inviati; le lingue si indicano con il codice ISO o l'ID.
- Stesse regole del back office: slug nel formato delle rotte e unico per lingua, lunghezze delle colonne, HTML pulito
  (`Validate::isCleanHtml`), titoli e meta senza HTML, link Google solo `https`, brand esistenti. Prima si valida tutto:
  con un solo valore sbagliato non si salva niente e l'errore li elenca tutti.
- Per attivare una pagina serve l'H1 in ogni lingua attiva.
- Le foto si caricano solo dal back office.

Dopo l'installazione o l'aggiornamento svuotare la cache del server MCP (`.mcp/cache` nel modulo `ps_mcp_server`)
e riconnettere il client. Test: `php modules/jpz_stores/tests/mcp-tools.php <id_negozio>` dentro il container di
sviluppo (scrive sul database e alla fine ripristina la pagina).

## Installazione

Il modulo usa l'autoload di Composer: dopo un `git pull` serve `composer install --no-dev`. Lo zip di release (`command/make-module-release.sh jpz_stores` nel repo del sito) lo include già.

All'installazione crea una pagina **spenta** per ogni negozio attivo, con slug dalla città (`jesolo`, `san-dona-di-piave`, `udine`). La disinstallazione cancella tabelle e foto.

Requisiti: PrestaShop 9.0+, PHP 8.1+, estensione GD (WebP se disponibile).
