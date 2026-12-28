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

## Pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- TheliaLibrary 2.7.1 : remplacer une image par une vidéo garde la largeur et la hauteur de l'image (`describeFile()` sort tôt quand `getimagesize` échoue) → Parade : `TheliaMediaLibrary::replace()` les remet à null ; `MediaLibraryContract::testReplacingByAVideoAndBackReadsTheDimensionsAgain`
- Base de test de l'hôte : les tables de TheliaLibrary (`library_image_i18n`, `library_tag_i18n`) sont en `latin1_swedish_ci` ; et MariaDB compare en PAD SPACE (`TRIM` d'un texte d'espaces ne change pas une comparaison) → Parade : Titres en ASCII dans les tests de la médiathèque ; un sabotage qui retire un `TRIM` ne prouve rien, viser la condition elle-même
- `Media/Library/SiteMediaLibrary` est un pont statique rempli une fois par processus (`SiteMediaLibraryBoot` sur Thelia, `SiteMediaLibraryFill` sur Symfony) : un test qui dessine une image passe dans la suite entière, rempli par un test précédent, et échoue seul → Parade : Vider le pont au début du test et le faire remplir par le chemin réel (une requête dans la démo : `demo/tests/Content/DocumentDrawingTest`) ; jouer un test neuf seul avant de le croire
- URL d'une image de la médiathèque (`publicUrl()`, `PageImage::url`) : un chemin, pas une adresse → Parade : `absolute_url()` dans tout ce qu'un tiers va chercher (`og:image`, flux, courriel)
