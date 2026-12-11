---
paths:
  - "src/Media/**"
  - "src/Symfony/Media/**"
  - "src/Content/ImageSource.php"
  - "src/Content/VideoSource.php"
  - "thelia-module/Media/**"
  - "Tests/Contract/Media/**"
  - "demo/tests/Media/**"
  - "thelia-module/Tests/Integration/Media/**"
---

# Médiathèque (étape 3) : port, adaptateurs, adresses

Règles déplacées du tableau « Chantier OpenStudioCMS » de `.claude/CLAUDE.md`.

## Médiathèque (étape 3)

Port `src/Media/Library/` : `MediaLibrary` (fiches, fichiers, textes par locale, filtres et tri sur une liste d'ids donnée par le cœur), `MediaTags`, `SvgCleaner` ; adresses `/image-library/…` et `/video-library/{id}.mp4` construites par `MediaAddresses` du cœur, identiques dans tout hôte ; adaptateur Thelia `Media/Library/Thelia*` sur TheliaLibrary (jamais modifiée), aliasé dans `TheliaCMS::configureServices()` ; adaptateur Symfony `src/Symfony/Media/` : `DbalMediaLibrary`, `DbalMediaTags` (5 tables `cms_media*`, ajoutées au schéma Doctrine par `MediaTableListener`, recherche sans casse par `LOWER()`), `DomSvgCleaner` (nettoyage propre au bundle, LGPL, écrit depuis `SvgCleanerContract` seul : jamais de code ni de dépendance GPL), variantes par liip/imagine-bundle sous `{media_directory}/variants/{id}/` (100 par image), servies par `MediaController` ; l'hôte enregistre `LiipImagineBundle`, appelle `SymfonyRoutes::configure()` et pose le paramètre requis `openstudio_cms.media_directory` ; contrats `Tests/Contract/Media/` (réception et SVG : adaptateurs seulement, le double ne les joue pas ; variantes et diffusion : Thelia en boîte noire, `.claude/rules/media-tests.md`) ; jamais `TheliaLibrary\` dans le code hors de `Media/Library/Thelia*` (les tests d'intégration de l'hôte Thelia le nomment pour leurs fixtures) ; `ImageSource` et `VideoSource`, statiques, lisent `Media/Library/SiteMediaLibrary` (pont statique, au cœur comme les sections, jusqu'à ce qu'elles reçoivent la médiathèque par injection ; rempli à `TheliaEvents::BOOT` par `SiteMediaLibraryBoot` sur Thelia, à la première requête ou commande par `Symfony/Media/SiteMediaLibraryFill`)
