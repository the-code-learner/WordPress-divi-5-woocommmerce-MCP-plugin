# Scope di prodotto: WordPress / Divi 5 / WooCommerce / Filesystem via MCP

**Stato:** specifica di prodotto aggiornata alle decisioni del proprietario del 9 dicembre 2026; gli elementi non distribuiti restano proposte e non funzionalità disponibili.  
**Baseline verificata:** plugin v1.3.0, commit main 019ff0afdf78cb0c761d85a0472737676abe78f2 (8 dicembre 2026).  
**Ambiente di prova:** il collegamento MCP divi5 restituisce mediumturquoise-starling-563163.hostingersite.com; l'amministrazione mostrata nel browser usa test.italyinsider.net. Versione 1.3.0, 7 plugin e 5 pagine in bozza coincidono, ma l'eventuale alias/clone va verificato prima di operazioni distruttive.

## Decisioni di scope confermate (9 dicembre 2026)

- **Nessuna restrizione di permesso distinta per singolo client OAuth.** OAuth continua a identificare/autenticare l'utente WordPress; ciascun utente può scegliere in dashboard se ereditare tutte le proprie capacità oppure limitarne un sottoinsieme per il plugin MCP. Il profilo di delega è **per utente WordPress**, non per applicazione OAuth.
- **Nessuna approvazione amministrativa aggiuntiva obbligatoria per ogni operazione pericolosa.** Non aggiungere approval token, conferme monouso o un secondo consenso WordPress ad ogni esecuzione. Restano obbligatori permessi WordPress correnti, validazione schema e oggetto, controllo del sito bersaglio, precondizioni/versione, protezioni per segreti e percorsi, backup/rollback quando pertinenti e limiti di rischio tecnici.
- Le PR **#54** (approvazione singola) e **#59** (approvazione obbligatoria del self-updater) **non sono requisiti di prodotto**. I branch che vi dipendono richiederanno rebase o estrazione della parte ancora utile (ad esempio audit e controlli tecnici); non vanno integrati automaticamente come gate obbligatori.
- Manteniamo il **self-updater del plugin** per tutte le installazioni beta/stable sul sito Hostinger: nessun caricamento manuale dello ZIP di sviluppo. Le verifiche CI e l'accettazione Awwwards/Hostinger rimangono obbligatorie per dichiarare una release validata.
- **Browser per screenshot:** motore reale **incluso nel plugin e in esecuzione sullo stesso hosting WordPress**, non browser dell'utente, Cloudflare Browser Rendering o screenshot SaaS. Deve segnalare fedelmente i casi in cui il sistema operativo/hosting impedisce l'esecuzione; totale indipendenza da vincoli OS non è tecnicamente garantibile.

## 0. Visione, requisiti e principio di progettazione

Il prodotto è un centro di controllo remoto WordPress tramite Model Context Protocol: un client autorizzato deve poter ispezionare, creare, modificare, esportare, importare, aggiornare e amministrare WordPress, Divi 5, WooCommerce e i file dell'installazione.

**"Controllo completo" significa copertura funzionale dell'intera installazione WordPress sotto autorizzazioni specifiche; NON significa poter leggere segreti, sovrascrivere codice eseguibile o alterare sistemi di pagamento senza controllo.** Le operazioni privilegiate sono limitate alle capacità effettive dell'utente WordPress delegante e al sito bersaglio, con controlli tecnici, anteprima/diff quando utile e audit; non sono richieste policy di privilegio diverse per ogni client OAuth o conferme amministrative aggiuntive per singola azione. Il plugin non bypassa i permessi del filesystem/hosting.

Criteri di prodotto:
- Stesso contratto per ChatGPT, altri client MCP e adattatori WordPress; formati JSON tipizzati, errori comprensibili, paginazione.
- Read-only discovery completo e attendibile prima di esporre scritture.
- Scritture tramite WordPress APIs (Core, WooCommerce CRUD, Divi runtime, WP_Filesystem, WP_Upgrader), non SQL arbitrario o esecuzione remota di PHP.
- Mutation preview/diff quando utile, idempotency key e checksum/ETag dove opportuno; nessun gate di conferma amministrativa extra obbligatorio per azione.
- Protezioni multiutente/multisito e compatibilità hosting condiviso.
- Feature negotiation: endpoint disponibili solo se componente, permessi, trasporto e sottosistema richiesti sono effettivamente operativi.
- Ogni Ability documentata ha una suite con caso positivo, autorizzazione negativa e caso di errore/ripristino.

## 1. Inventario reale delle capacità v1.3.0

| Dominio | Capacità rilevate nel codice | Limitazioni non ancora risolte |
| --- | --- | --- |
| Site identity | get-status con site_url, site_host, wordpress_url, mcp_endpoint e versioni | Mancano site fingerprint immutabile, elenco alias con verifica di identità e blocco cross-site |
| Aggiornamenti plugin MCP | get-update-status/update-self, controllo versione stable/beta, package GitHub verificato | Non aggiorna altri plugin, temi o WordPress Core |
| Divi 5 | discovery runtime, 116 descriptor nel fixture CI, document read/validate/mutate, operazioni native, render e screenshot dipendente dal renderer | 116 descriptor non equivalgono a 116 test Visual Builder; browser E2E e Theme Builder da completare |
| WooCommerce | list/get prodotti read-only, manager authorization, prezzo/SKU/stock | Assenti scritture prodotti, varianti, ordini, coupon, spedizioni, tasse e diagnostica completa |
| Media e file | WordPress/Hostinger possono esporre strumenti media indipendenti | Il nostro plugin non ha un file manager MCP arbitrario né un trasferimento binario end-to-end verso percorsi specifici |
| WordPress amministrazione | WordPress Abilities/Hostinger possono dare alcune API via provider esterni | Il nostro plugin non offre ancora il ciclo completo di installazione, disinstallazione, Core update, cron, backup e ripristino |

L'inventario dovrà essere ri-generabile automaticamente: codice, capacità dichiarate e prove E2E, distinguendo IMPLEMENTATO, TESTATO, PARZIALE e NON DISPONIBILE.

## 2. Identità e sicurezza del collegamento MCP (ID)

- **ID-01** site-describe: URL WordPress, home URL, hostname, percorso REST/MCP, versione WP/PHP/plugin/Divi/Woo, capability matrix.
- **ID-02** site fingerprint stabile derivato da identificatore sito persistente, NON solo dal dominio o dal titolo; restituito come site_id.
- **ID-03** discovery degli alias soltanto quando verificati via WordPress/hosting; distinguere configured_url, request_host e canonical_url, mai dichiarare due URL identici per semplice somiglianza.
- **ID-04** expected_site_id e target_resource_id richiesti per operazioni ad alto rischio, con rifiuto se la destinazione differisce dall'ultima verifica.
- **ID-05** OAuth 2.1/PKCE deve associare la sessione/token MCP all'ID dell'utente WordPress che autorizza la connessione, al client e al sito. Le operazioni girano nel contesto dell'utente delegante, mai in un account amministratore condiviso.
- **ID-06** I permessi MCP **ereditano sempre le capabilities effettive dell'utente WordPress autorizzante**. Le restrizioni configurate dall'utente WordPress nel pannello MCP, la policy del sito/directory e i limiti del server possono solo restringere, non ampliare l'accesso; nessuno scope di permesso separato per client OAuth. Profili MCP come observer o site-operator sono preset restrittivi, NON nuovi ruoli che concedono privilegi WordPress.

### 2.1 Autorizzazione delegata per utente WordPress (P0 vincolante)

Regola formale: **Permesso effettivo = capacità dell'utente WordPress autenticato ∩ restrizioni MCP scelte da quell'utente ∩ autorizzazione sulla risorsa ∩ vincoli sito/directory ∩ limiti runtime/hosting**.

- L'OAuth risolve l'utente WordPress che ha concesso accesso. Non utilizzare un service account amministratore o l'utente ID 1 come fallback. Ogni sessione mantiene user_id, sito e stato dell'autorizzazione/revoca OAuth. L'identificazione tecnica del client non crea un secondo profilo di permessi obbligatorio.
- Autorizzare usando capabilities WordPress (anche per oggetto specifico), non solo il nome del ruolo: current_user_can('edit_post', post_id), manage_woocommerce, upload_files, install_plugins, update_plugins, update_core. Per multisite applicare capabilities del sito/rete corretti.
- Ricontrollare **ad ogni richiesta**, anche nelle callback PHP e non solo nel permission_callback. Revoca token, eliminazione utente o cambio ruolo devono bloccare le operazioni successive anche se il client è già connesso.
- Consentire a ciascun utente WordPress di impostare il proprio profilo MCP in modalità completa (ereditata) o ridotta, fino al read-only; non è possibile che un editor ottenga tramite MCP privilegi di installazione plugin che non possiede.
- Verificare anche la proprietà dell'oggetto (post di altri autori, pagine, file in directory riservate, dati WooCommerce) oltre alla capability generale.
- Le azioni sensibili usano capability WordPress/risorsa aggiornate, vincoli tecnici, precondizioni, protezioni da duplicati e procedure di ripristino applicabili. Non è richiesta una conferma amministrativa extra per singola operazione.
- Esporre una Ability user-capabilities o permissions-describe con user_id e display name minimizzati, site_id, capability matrix e motivazioni delle restrizioni. Non pubblicare dati privati di altri utenti.
- Consentire connessioni OAuth distinte sullo stesso sito, mantenendo lo **stesso profilo di capacità MCP per utente WordPress**; audit minimo per utente, sito, risorsa e azione senza memorizzare segreti.

| Ruolo WP (indicativo) | Operazioni MCP possibili con le effettive capabilities | Operazioni non consentite senza ulteriori permessi |
| --- | --- | --- |
| Subscriber | Lettura dello stato e delle risorse consentite | Installazioni, file privilegiati, scritture Divi, ordini |
| Author / Editor | Contenuti e layout Divi modificabili dall'utente, media con upload_files | Core/theme/plugin updates, accesso a segreti |
| Shop Manager | Prodotti/stock/ordini secondo capabilities WooCommerce | Core updates, installazioni plugin senza capability aggiuntiva |
| Administrator | Contenuti, sito e operations per cui possiede capabilities WP | Scritture PHP o lettura segreti indiscriminate: richiedono workflow/policy separati |

**Acceptance P0:** testare subscriber, editor, shop manager, admin, custom role e multisite; due connessioni dello stesso utente che condividono il profilo MCP; revoca, retrocessione utente dopo consenso, chiamata diretta alle callback, cross-site, risorsa altrui, admin con delega MCP personale read-only; ogni operazione non autorizzata deve essere negata dal server.

- **ID-07** audit trail con utente WordPress, site_id, action, risorsa, versione prima/dopo, checksum, esito e correlation ID senza salvare segreti; retention configurabile.
- **ID-08 (escluso)** Non realizzare approval token monouso o conferma amministrativa obbligatoria per singola operazione: non è un requisito di prodotto. Usare privilegi WordPress, preflight tecnico, version guard, idempotenza e rollback quando applicabili.
- **ID-09** rate limit, quota per risorsa e sessione, locking, rollback/backup e modalità manutenzione; errori privi di credenziali/stack trace.
- **ID-10** pannello WordPress per configurare il profilo MCP **per utente**, selezionando capacità da ereditare o restringere e, dove opportuno, limiti per famiglia di Abilities, sito e directory. Nessun sistema separato di permessi per client OAuth.

## 3. File manager e trasferimenti universali (FS): requisito strategico P0

**Copertura richiesta:** ispezione di tutte le directory SOTTO la root WordPress (wp-content, plugins, themes, uploads, mu-plugins, wp-admin, wp-includes, file nella root) nei limiti del sistema operativo. Letture/scritture si distinguono per classe di rischio e autorizzazione. Non promettere accesso fuori dalla root del sito.

### 3.1 Abilities proposte

- **FS-01** fs-list / fs-tree: elenco paginato directory, metadata, size, mime, owner accessibile, modified, permessi, symlink flag, filtri e cursori.
- **FS-02** fs-stat / fs-hash: dimensioni, hash SHA-256, tipo, checksum e content revision per concorrenza.
- **FS-03** fs-read-text: lettura UTF-8 limitata e con offset; vietata l'esposizione automatica di credenziali. Separare text e binary.
- **FS-04** fs-read-chunk / fs-download: chunk binari con base64 o resource/blob MCP, offset e checksum; stream o download tokenizzato quando disponibile.
- **FS-05** fs-upload-init, fs-upload-chunk, fs-upload-commit, fs-upload-abort: upload riprendibile, trasferimento chunk base64, session ID, total bytes, expected SHA-256, validazione per singolo chunk, scadenza, quota e staging.
- **FS-06** fs-import-url: server scarica via HTTPS una URL autorizzata, con controllo contenuto, MIME, dimensione, hash e protezione SSRF; mai fetch indiscriminato di URL interne o metadata cloud.
- **FS-07** fs-download-link: URL HTTPS firmata, monouso o scadenza breve, associata a user/site_id/path e autenticazione, senza un profilo di permesso diverso per client OAuth; niente URL pubbliche per file riservati.
- **FS-08** fs-mkdir, fs-copy, fs-move, fs-rename, fs-delete: preview/diff quando utile, controllo privilegi e versioni, no perdita silenziosa e backup/soft-delete quando possibile; nessun secondo approval gate obbligatorio.
- **FS-09** fs-search: ricerca per nome/path e, per file testuali consentiti, contenuto, limiti e mascheramento segreti.
- **FS-10** fs-diff e fs-patch: diff testuale, hash/version guard, scrittura atomica, preflight e backup.
- **FS-11** fs-backup/restore: snapshot per file/cartella, policy di retention, verifica integrità, rollback da errore.
- **FS-12** fs-capabilities: radici visibili, capacità del PHP runtime, WP_Filesystem driver, limiti dimensione, permessi OS, canali trasferimento disponibili.

### 3.2 Trasporti e interop MCP

Supportare tre modalità indipendenti, negoziate:
1. **Base64 inline/chunked** per testo/binario piccolo/medio. Mai assumere che un client ChatGPT possa inoltrare direttamente un allegato arbitrario a una Ability: verificare la capacità effettiva del client/adapter.
2. **Resource/resource_link** MCP per recuperi, download e risorse esposte tramite resources/read con blob base64 o contenuto testuale, dove il client lo supporta.
3. **HTTPS signed upload/download / URL import** per file grandi; chunking e file handle sono preferibili ai blob enormi nella conversazione. Valutare l'estensione sperimentale MCP File Uploads 2026 solo dopo rilevamento feature e stabilizzazione del protocollo, senza dipenderne.
Il termine "openlink" NON è assunto come nome di un trasporto MCP standard; descriverlo nel prodotto come import da URL HTTPS o collegamento firmato di download, a seconda del flusso.

Limiti iniziali configurabili: chunk <= 512 KiB binari, upload <= 25 MiB per file, blocchi più grandi solo se l'hosting dichiara risorse sufficienti; cleanup dei file temporanei anche su timeout/abort.

### 3.3 Policy delle cartelle (non una "API di scrittura PHP illimitata")

| Classe | Esempi | Default | Sblocco |
| --- | --- | --- | --- |
| Media/data | uploads, cartelle dati applicative autorizzate | Read + write con upload_files e percorso consentito | Normali validazioni, quota, hash |
| Customizzazione | temi custom, plugin custom, templates, languages, cache | Read; write tramite staged/diff/backup | Permessi WordPress e verifiche tecniche; preferire package updater |
| Codice eseguibile | .php, .phtml, .phar, mu-plugins, plugin entrypoints, auto-prepend | Nessuna scrittura generica | Solo workflow WordPress dedicati (package install/update, rollback) o modalità manutenzione autorizzata; mai write PHP arbitraria |
| WordPress Core | wp-admin, wp-includes, file runtime | Read metadata e diagnostica; nessuna write arbitraria | Aggiornamento esclusivamente con WP Core Upgrader |
| Segreti/config | wp-config.php, .env, private keys, backups DB, .htaccess, server config | Segreti redatti/non esportabili; nessuna write arbitraria | Operazioni WordPress dedicate con permessi nativi e verifiche hosting, non un generico fs-read |

Contromisure obbligatorie: canonicalizzazione realpath, blocco dot-dot/traversal, NUL, URL-wrapped paths, symlink escape, TOCTOU, atomic rename, controllo ownership e permessi effettivi. Per import-url bloccare private/loopback/link-local IP, redirect a reti interne, DNS rebinding, credenziali in URL e schemi non HTTPS. PHP/JS/HTML potenzialmente eseguibili non devono entrare nella Media Library come upload inconsapevoli.

### 3.4 Test di accettazione filesystem

- Caricare un PNG e uno ZIP in uploads/cartella-di-test tramite base64 chunking, con SHA-256 identico a origine e download.
- Import HTTPS da host consentito; rifiuto link verso localhost, rete interna, redirect malevolo, DNS rebind.
- Interruzione upload e ripresa, chunk mancante, checksum errato, rate-limit, quota superata, cleanup temporanei.
- Scrittura file testuale con ETag, diff, backup e rollback; rifiuto update su versione non più corrente.
- Negare ../, symlink fuori WordPress, path assoluti esterni, credenziali, eseguibili in percorso non consentito.
- Dimostrare lettura e diagnostica wp-content, root, wp-admin e wp-includes; modifiche ad aree sensibili soltanto attraverso i workflow protetti.
- Verificare che un utente editor/subscriber non possa accedere a filesystem/secret capabilities anche chiamando direttamente le callback PHP.

## 4. WordPress Core e amministrazione completa (WP): requisito P0/P1

**WP-01 Inventario sito:** WordPress Core, versioni, PHP, DB version, ambiente, multisite, directory, URL/alias, cron, risorse, dischi, stato dei servizi, problemi Site Health. Evitare segreti non necessari.

**WP-02 Plugin management:** list/search/info/install da WordPress.org, import ZIP firmato/controllato, activate/deactivate, update singolo/batch, remove/uninstall, version pin, compatibilità, dependency resolution, aggiornamento stable/beta per plugin compatibili, auto-update config, changelog, preflight, backup e restore. Usare Plugin_Upgrader/WordPress native APIs; distinguere l'updater di questo plugin da quello generale.

**WP-03 Theme management:** list/search/install/update/activate/deactivate via switch, import ZIP, verifica child/parent theme, rollback, update automatici, staging. Proteggere l'unico tema attivo.

**WP-04 Core update:** check/update minor/major, PHP e DB compatibility check, database migrations, backup completo, modo manutenzione, progress/state, health check e recovery. Aggiornamenti massivi con preflight, version guard, capacità WordPress, backup e recupero; nessuna conferma amministrativa aggiuntiva obbligatoria per azione.

**WP-05 Settings/options:** generali, permalink, media, lettura, scrittura, commenti, timezone/lingua, cache, cron, transient, Site Health; allowlist schema e diff. Modifiche a URL canonicali, ruoli e autenticazione sono operazioni ad alto rischio.

**WP-06 Content:** CRUD post/pagine/CPT, revisioni, status, tassonomie, commenti, custom fields registrati, ricerca, batch, preview, publish/unpublish e rollback; preservare blocchi Divi nativi.

**WP-07 Users/roles:** list/read con campi minimi, CRUD per admins autorizzati, assegnazione ruoli con verifica di escalation, session/token revocation, registrazione, audit. Password/segreti mai restituiti.

**WP-08 Media:** upload/import/export immagini, PDF, video, variant sizes, thumbnail, alt/caption, attach/detach, media metadata e deduplication; riutilizzare FS con permessi WordPress e WP media APIs.

**WP-09 Maintenance/ops:** health snapshot, cron inspect/trigger safe, cache purge/status, logs redatti, WP-Cron, WP database maintenance, backups, restore, update progress, lock e task status; nessun comando shell arbitrario per default.

**WP-10 Multisite:** identificazione blog/site ID, network admin, site switching, per-site grants e funzioni esplicitamente compatibili; supporto graduale, non mescolare dati di siti diversi.

**WP-11 Integrations:** WP REST controller e Abilities esistenti, Hosting/caching plugin provider, webhooks, action scheduling. Le funzioni non disponibili non devono essere presentate come implementate.

## 5. Divi 5: editor e gestione visiva completa (D)

- **D-01** runtime registry + schema diff e capability negotiation per la versione Divi attiva, mai una lista fissa come prova di operatività.
- **D-02** pagine e post: create/inspect/diff/validate/mutate, nested layout, section/row/column, tutti i moduli effettivamente supportati, revision token, undo e restore.
- **D-03** moduli: props contenuto/design/advanced, eventi e HTML sicuro, nested children, move/copy/delete, bulk operation, validation e clone.
- **D-04** responsive: desktop/tablet/mobile, breakpoints custom, responsive styles, hover/states, preset e variabili globali solo se il runtime fornisce mapping verificato.
- **D-05** Theme Builder, Divi Library, reusable/global elements, templates per condizioni, dynamic content, Divi/Woo modules.
- **D-06** create/inspect/apply presets e design tokens; import/export layout/preset nel formato ufficiale verificato.
- **D-07** browser E2E Visual Builder: Chromium reale incluso/eseguito nella stessa installazione WordPress sotto test; apertura/salvataggio/riapertura, DOM/computed style dove disponibile, screenshot desktop/tablet/mobile, regressione pixel dove stabile, errori JS/PHP. Nessun servizio browser esterno o cattura tramite il browser dell'utente per la produzione.
- **D-08** pubblicazione distinta dall'editing, con permessi WordPress, diff/preflight e protezioni contro pubblicazioni accidentali; nessun secondo approval obbligatorio.
- **D-09** matrice per modulo: discovered, schema-validated, persist-tested, Visual Builder-tested, frontend-render-tested; "116 scoperti" NON implica full-control.
- **D-10 — Challenge visuale Awwwards:** selezionare casualmente un sito realmente premiato, documentare la selezione, studiarne riferimento desktop/mobile, ricrearlo fedelmente con **soli moduli e impostazioni native Divi 5** (nessun Code module, HTML/CSS/JS custom o shortcode di layout), produrre screenshot sul server WordPress e registrare confronto visivo, differenze e funzionalità native mancanti. Una bozza generica ispirata ai colori del sito o una selezione casuale limitata a pochi esempi curati **non soddisfa da sola** il requisito di replica approfondita.

## 6. WooCommerce: amministrazione negozio completa (W)

- **W-01** prodotti semplici, variabili, variazioni, grouped/external, SKU, categorie/tag/attributi, immagini/gallerie, prezzi, stock, stato, revisioni e bulk.
- **W-02** checkout/catalog display e integrazione con Divi Shop/Woo modules e prodotto dinamico, verifica frontend e responsive.
- **W-03** ordini read/search e status; creazione/modifica/annullamento tramite WooCommerce CRUD con permessi WordPress/WooCommerce, idempotency key, controlli di integrità e audit; senza un secondo approval gate obbligatorio. Protezione PII e masking.
- **W-04** clienti/indirizzi: minimi campi necessari, paginazione, permessi dedicati, niente export massivo automatico; audit e retention privacy.
- **W-05** coupon, tax class/rates, shipping zones/methods, attributi e configurazioni gestiti tramite WooCommerce CRUD e capability checks.
- **W-06** rimborsi e operazioni finanziarie separati dal catalogo, capability WooCommerce appropriata, controlli anti-duplicato e audit; mai acquisire o esporre dati di carta.
- **W-07** subscriptions, bookings, multicurrency e gateway soltanto se plugin provider rilevato e API certificate; stato UNKNOWN se non implementate.
- **W-08** WooCommerce health, Action Scheduler, Woo logs redatti, webhook monitor, import/export con mapping/schema, backup/rollback.

Le Abilities read-only W-01 attuali sono list/get prodotto e richiedono manage_woocommerce; scritture non sono ancora implementate.

## 7. Contratto trasversale delle Abilities

Proposta: mantenere il namespace storico divi5-woocommerce-mcp per compatibilità, raggruppare le nuove capacità per prefisso (wp-, fs-, divi-, woo-, site-, ops-). Ogni Ability deve avere:

- input/output JSON Schema, description coerente, readonly/destructive/idempotent annotations truthful;
- resource ID stabile, expected_site_id, optional dry_run, idempotency_key, expected_revision/hash;
- stato machine-readable (success, code, message, retryable, operation_id, rollback_available) e zero credenziali;
- capability WordPress verificata **sia** in permission_callback **sia** nel percorso esecutivo;
- identità OAuth dell'utente WordPress delegante, capabilities per risorsa rivalutate ad ogni chiamata, profilo MCP per utente e policy sito/directory come restrizioni addizionali, senza approvazione amministrativa per singola azione;
- progress e cancellazione per task lunghi, log e recovery;
- limiti di richiesta/risposta e paginazione per evitare saturazione dei modelli.

## 8. Piani di test e definition of done

**Unit/contract:** PHP lint, PHPCS, PHPUnit, JSON Schema, permissions, malicious input, invalid semver, false data discovery, transport boundaries.

**Disposable integration:** WordPress 7.1/7.2, Divi 5.20.1 archive SHA256 pinned, WooCommerce 11.3.1 pinned, clean/upgrade install, private draft, customer fixtures sanitizzati, subscribers denied. PHP versions and MySQL variants to be added with compatibility matrix.

**MCP E2E:** OAuth login/revocation (non approval extra per azione), resource/read e dati binari, chiamate tramite adapter reale (non solo callback), cross-site guard, upload/download file, checksum, precondizioni e rollback.

**Browser E2E:** Playwright on Divi Visual Builder and Woo storefront; persisted edits, frontend rendering, mobile breakpoints, no browser console errors.

**Upgrade E2E:** install previous stable then update to next stable/beta via MCP, verify version/activity/capabilities, recovery from partial updates, multi-plugin batch rollback and safe WordPress Core upgrade.

**Security:** subscriber/shop-manager/admin separation, CSRF/SSRF/ZIP slip/symlinks/traversal, malicious filename, direct callback invocations, file uploads with executables, secrets redaction, path permissions, expiring links, isolamento tra utenti WordPress e siti, limiti runtime e network failures.

**Operational DoD:** complete user-facing docs, error catalog, migration and compatibility plan, logs without PII, meaningful rollback, repeatable CI green, independent review for high-risk features, tested release archive with signature/hash. All smoke claims distinguish "verified" from "discovered".

## 9. Milestone sequence (proposed, no untested release promises)

| Stage | Priority | Deliverable | Exit gate |
| --- | --- | --- | --- |
| M0 — foundations | P0 | Site identity fingerprint/alias validation, capability matrix, admin feature flags, audit e recupero (senza approval gate per azione) | Correct site isolation and negative-auth tests |
| M1 — filesystem transfers | P0 | Upload/download Base64 chunk + signed URL + HTTPS import, list/stat/read/backup/restore for permitted paths | End-to-end binary SHA256 match, traversal/SSRF block, rollback |
| M2 — WordPress package ops | P0 | list/install/update/deactivate/delete plugin/theme + safe Core update, one-at-a-time and controlled batch | Upgrade from known old version, failure recovery, capability e version guards WordPress |
| M3 — WP management | P1 | settings/content/users/roles/media/cron/cache/backups/site health, multisite later | Capability matrix + version/diff/backup protections |
| M4 — Divi full builder acceptance | P1 | Browser Chromium nello stesso WordPress, challenge Awwwards da riferimento casuale, replica con soli moduli nativi, screenshot e confronto visuale, responsive, Theme Builder, Library, preset e moduli verificati | Matrice per modulo, screenshot reali desktop/mobile, confronto fedeltà e round-trip Visual Builder |
| M5 — Woo admin and sales | P1/P2 | catalog writes/variations, order/search, checkout, tax/shipping/coupon, privacy controls | Tests for pricing accuracy, stock consistency and PII minimization |
| M6 — operations/release | continuous | Security audits, benchmark, API versioning, migration, docs, stable/beta package and runbooks | CI + end-to-end + recovery gates all green |

## 10. Decisioni aperte e fuori scope predefinito

- "OpenLink" needs concrete clarification if it is a named external tool/protocol; for this scope it means signed HTTPS link or HTTPS URL import, NOT a new standard assumed to exist.
- True universal filesystem reach depends on PHP process privileges, host permissions and any configured WP_Filesystem credentials; no bypass of server ownership is planned.
- Core directories/config secrets protected by elevated workflows; raw arbitrary PHP execution, shell/SSH terminal, raw unrestricted SQL, arbitrary outbound requests and secret dumps are NOT enabled by default.
- All actions on test.italyinsider.net require first proving that the existing divi5 MCP connection and browser domain identify the same WordPress installation. Corresponding content and installed version alone do not prove alias identity.
- No live deployment, production update or destructive cleanup is authorized by this document. Every implementation stage should be developed on a feature branch, tested in disposable WordPress and merged through reviewed PRs.
- Existing Abilities and 1.3.0 stable/beta update semantics remain backwards compatible.
