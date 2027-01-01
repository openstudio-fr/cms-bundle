---
paths:
  - "src/Page/**"
  - "src/Front/**"
  - "src/Theme/**"
  - "src/ReadApi/**"
  - "src/Form/**"
  - "src/Twig/**"
  - "src/Search/**"
  - "src/Address/**"
  - "src/Sitemap/**"
  - "src/Symfony/SymfonyRoutes.php"
  - "src/Symfony/Front/**"
  - "src/Symfony/Theme/**"
  - "src/Symfony/ReadApi/**"
  - "src/Symfony/Form/**"
  - "src/Symfony/Twig/**"
  - "src/Symfony/Address/**"
  - "src/Symfony/Routing/**"
  - "thelia-module/Theme/**"
  - "thelia-module/Search/**"
  - "thelia-module/Form/**"
  - "thelia-module/Front/**"
  - "thelia-module/Seo/**"
  - "thelia-module/Sitemap/**"
  - "thelia-module/Webhook/**"
  - "templates/default-theme/**"
  - "templates/front/**"
  - "thelia-module/templates/frontOffice/**"
  - "Tests/Contract/Front/**"
  - "Tests/Contract/Theme/**"
  - "Tests/Contract/ReadApi/**"
  - "Tests/Contract/Form/**"
  - "thelia-module/Tests/Integration/Front/**"
  - "thelia-module/Tests/Integration/Theme/**"
  - "demo/**"
---

# Servir le site (étape 5) : pages, lieux du thème, API de lecture, formulaires, démo

Règles déplacées du tableau « Chantier OpenStudioCMS » de `.claude/CLAUDE.md`.

## Servir les pages (étape 5E)

Règle d'une page servie dans le cœur (`Page/PageResponder`, `Page/StandInPage`, attributs de requête `Page/ServedPage`), appelée par les écouteurs Thelia et par `Symfony/Front/PageController` ; un contrôleur sans `#[Route]` si Thelia ne doit pas le lire (il parcourt tout le dossier du module) ; hôte Symfony : `SymfonyRoutes::configure()` importe les routes par attribut des contrôleurs du cœur (feuilles de style, polices, documents, icône, rapport de politique, `/cms/embed.js`), le chargeur Twig du bundle (`Symfony/Theme/ThemeLoader`, défini par `SymfonyServices`, sous le chargeur natif) porte les dossiers du thème et `@TheliaCMSModule` : l'hôte n'écrit plus de `twig.paths` et pose les paramètres `openstudio_cms.theme_*` avant ou après `configure()` ; en debug (dev, test), poser `framework.disallow_search_engine_index: false` (défaut = `kernel.debug` : Symfony ajoute sinon `X-Robots-Tag: noindex` à toute réponse sans cet en-tête ; la production n'a pas cet écouteur) ; contrat `Tests/Contract/Front/PageServingContract` joué par les deux hôtes ; accueil d'une langue (5F2) : `Languages::rootServes(locale)` dit si `/` répond dans cette langue (Thelia : toujours, et le 301 de l'adresse de l'accueil vers `/` reste ; Symfony : langue par défaut, ou langue dont le domaine est l'hôte), sinon l'accueil de cette langue est servi sur sa propre adresse, que `PageAlternates` donne au canonical, à hreflang et au sélecteur de langues (`Tests/Contract/Front/HomeAndSwitcherContract`) ; page par défaut sur Symfony : le gabarit `@TheliaCMSModule/front/cmspage.html.twig` sur `templates/default-theme/base.html.twig` (sélecteur `nav.cms-languages` par `cms_page_alternates()`), plus aucun gabarit de page dans la démo ; recherche (8F3) : le cœur déclare `cms.search` sans condition ; l'adaptateur Thelia remet `service('theliacms_settings').isShowcase()` par un décorateur de `routing.loader` (`thelia-module/Search/ShowcaseSearchRoutes.php`), hors vitrine `/search` retombe sur la recherche produits du thème ; sur Symfony `/search` et `/recherche` servent les pages, une route de l'application sur le même chemin passe avant, et ni le bundle ni la démo n'ont `symfony/expression-language`, `CmsSettings` lit `site_mode` comme vitrine par défaut sur Symfony (argument `$defaultSiteMode` posé par `SymfonyServices`), commerce sur Thelia ; fonctions Twig du thème (`Twig/CmsExtension`, `Twig/AiLabelExtension`) dans le cœur, la marque de provenance par le port `Generation/ProvenanceMarks` (`Tests/Contract/Generation/ProvenanceMarksContract`)

## Adresses par langue et cache du plan du site

Une adresse n'est donnée qu'une fois aux robots : `AdvertisedLanguages::oneLanguagePerAddress()` sert l'en-tête (`PageHeads`) et le plan du site (`SitemapUrls`), ne pas réécrire la règle ailleurs (langue par défaut d'abord, rien quand toutes les langues partagent la même adresse). Le sélecteur de langue n'y passe pas.

Sur Thelia, le plan du site a deux caches : celui du bundle (`SitemapCache`, `cache_ttl`, 1 h) vit dans `var/pools` et survit à `cache:clear` ; celui de Flexy (`sitemap_ttl`, 2 h) vit dans `var/cache/<env>/thelia_cache`. Après une montée ou un correctif, l'ancien résultat peut donc rester 3 h : `php bin/console cache:pool:invalidate-tags thelia_cms_sitemap`, puis `php bin/console cache:clear`, avant de conclure que le correctif ne marche pas.

## Lieux du thème (étape 5F1)

Un lieu (`layout.head.top`, `layout.footer.top`, `product.content`…) s'écrit par un `Theme/Place/PlaceWriter` (balise autoconfigurée) : jamais un `ThemeHookInterface` de plus dans le module, Thelia n'en a qu'un (`Theme/PlacesThemeHook`, qui passe tout lieu écrit au service `PlaceWriters` du cœur) et `Sitemap/SitemapThemeHook` ; l'ordre des écrivains d'un lieu est leur priorité `#[AsTaggedItem(priority: PlaceOrder::…)]`, une seule table dans `Theme/Place/PlaceOrder` (conteneur à renommer après l'avoir changée) ; Symfony : `theme_hook()` (`Symfony/Twig/PlacesExtension`) et la mise en page `templates/default-theme/base.html.twig` ; sur Symfony la typographie du site et `footer_menu_hook` sont des valeurs de configuration (`SiteConfiguration`), pas des réglages écrits ; contrat `Tests/Contract/Theme/PlacesContract`, octets de Thelia gardés par `Tests/Integration/Theme/PlacesWrittenTest` et `Tests/Fixtures/places/nine-places.txt`

## API de lecture (étape 5G1)

Deux routes sur l'hôte Symfony seulement, déclarées par `SymfonyRoutes::configure()` (jamais `#[Route]` : Thelia lit tout le dossier) sous le premier segment réservé `api` : `cms.api.page` (`GET /api/cms/page?path=/chemin`) et `cms.api.menu` (`GET /api/cms/menus/{code}?locale=`) ; contrôleurs minces `Symfony/ReadApi/`, charges utiles construites par le cœur (`ReadApi/PagePayload`, `ReadApi/MenuPayload`, `Page/Head/PageHeadNormalizer` seule forme JSON d'un en-tête, `Settings/SiteStylesheets` écrit une fois les trois feuilles que `SiteStylesPlaceWriter` imprime) ; une adresse se lit par `Symfony/Address/AddressResolution`, appelée par `PageAddressListener` et par l'API ; redirection = 200 avec `status: 301` et `location` dans le corps, jamais d'en-tête `Location` ; `X-Robots-Tag: noindex` sur toute réponse ; ni CORS, ni authentification, ni limite de débit (à l'hôte) ; contrats `Tests/Contract/ReadApi/` (Thelia et démo), cycle HTTP `demo/tests/Front/ReadApiTest` ; le bloc formulaire d'une page est dessiné sur Symfony depuis 5G2 (route `cms.form.submit` importée, source d'éditeur vide sans écran d'administration : `Partial/EditorSource`)

## Envoi d'un formulaire (étape 5G2)

Une règle, `Form/Front/FormSubmission::submit()` (cœur, rend un `SubmissionOutcome` : inconnu, fermé, abandonné en silence, refusé par un champ, refusé par un contrôle, limité, envoyé ; ordre : formulaire, fermeture, piège et tampon, validation, `SubmissionCheckEvent`, limite, tampon dépensé, conservation) ; le contrôleur HTML `Form/Front/CmsFormSubmitController` (cœur, garde son `#[Route]` : Thelia le lit dans le dossier, `SymfonyRoutes` l'importe) en fait le flash et la redirection, le contrôleur JSON `Symfony/ReadApi/FormApiController` (`cms.api.form`, `POST /api/cms/forms/{code}`, jamais de `#[Route]`) les statuts 201/422/410/429/404/400 ; `Form/SubmissionStore` et `Form/SubmissionMailer` sont au cœur sur deux ports : `Form/Mail/MailDelivery` (Thelia : `Form/TheliaMailDelivery` sur `MailerFactory` ; Symfony : `Symfony/Form/SymfonyMailDelivery` sur `MailerInterface` injecté s'il existe, sinon chaque courriel est ignoré et un avertissement écrit au journal pour chacun) et `Form/Mail/SubmissionAnnouncer` (Thelia : `Webhook/SubmissionWebhook` ; Symfony : événement `Form/FormSubmitted`, `Symfony/Form/EventSubmissionAnnouncer`, un écouteur qui échoue ne perd pas le message) ; le lien vers l'écran des réponses n'est construit que si la route `admin.cms.forms.submissions` existe (servie sur Symfony depuis 6B1) ; hôte Symfony : `symfony/mailer` en `suggest`, transport à configurer (la démo : `null://null`, courriels lus par `mailer.message_logger_listener`), textes des messages dans le domaine `theliacms` de l'hôte ; contrat `Tests/Contract/Form/FormSubmissionContract` (Thelia, démo), cycle HTTP `demo/tests/Front/FormSubmitTest`

## Servir la démo (étape 5H)

`demo/public/index.php` est le contrôleur frontal de l'hôte de démonstration : `DATABASE_URL=… APP_ENV=dev DEMO_SITE_URL=http://<hôte>:8099 php -S 0.0.0.0:8099 -t demo/public demo/public/index.php` (le contrôleur frontal est aussi le script routeur : sans lui `php -S` répond 404 à toute feuille de style et image) ; `DEMO_SITE_URL` donne l'adresse du site (liens, canonical, hreflang), `DEMO_TYPOGRAPHY` et `DEMO_FOOTER_MENU` les réglages posés par l'application ; un serveur de démo écrit ses variantes d'image dans `/tmp/openstudio-cms-demo/media`, dossier que vident les tests de la démo : le renommer avant la suite ; preuve d'une page hors Flexy sur Thelia : `Tests/Integration/Front/PageOutsideFlexyTest` (thème nu écrit sous `templates/frontOffice/` par `WritesFrontThemes`, activé par la variable `ACTIVE_FRONT_TEMPLATE`)
