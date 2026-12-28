# TheliaCMS : module Thelia 3 de pages, composants et sections, rédaction par la couche IA du core

Dépôt public `openstudio-fr/cms-bundle` (GitHub) : le bundle à la racine, le module Thelia dans `thelia-module/`, publié par miroir sur `thelia-modules/TheliaCMS`. Pas d'application ; le bundle seul a son `vendor/`.

## Chantier OpenStudioCMS (ce clone)

Ce clone est le futur `openstudio-fr/cms-bundle` : TheliaCMS devient un cœur (`OpenStudio\CmsBundle\`), un adaptateur Thelia et un adaptateur Symfony.

| Point | Règle |
|-------|-------|
| Plan qui fait foi | `docs/plans/standalone-bundle.md` (étapes, contrats des ports, décisions gelées), `docs/plans/standalone-bundle-features.md` (413 fonctions), `docs/adr/bundle/` |
| Remotes | `theliacms` = `thelia-modules/TheliaCMS`, en lecture seule ; `origin` = `openstudio-fr/cms-bundle`, une fois créé |
| TheliaCMS depuis 3.0.0 (miroir) | `main` de TheliaCMS est le miroir de `thelia-module/` : une release du module se prépare ici (branche `chore/release-X.Y.Z`, commit qui monte `thelia-module/Config/module.xml` et transforme `[Unreleased]` de `thelia-module/CHANGELOG.md`, PR, fusion), puis `tools/release/mirror-module.sh <clone de TheliaCMS> <commit fusionné>` sur une branche de TheliaCMS tirée de `main`, commit et PR `chore(release): X.Y.Z, <résumé>` là-bas, revue et fusion par ses mainteneurs ; son « Auto Release » tague, Packagist publie `thelia/cms-module` ; rien ne s'écrit à la main sur `main` de TheliaCMS (le miroir suivant l'effacerait) ; chaque écriture sur TheliaCMS (dépôt d'un tiers) se fait sur la parole du dev ; ses mainteneurs peuvent réécrire la branche d'une PR miroir (commit retiré le 11/12, TheliaCMS#271) : `git fetch`, repartir de sa tête (`git checkout -B <branche> origin/<branche>`), lire leurs commentaires, puis rejouer le miroir par un commit ajouté, sans forcer |
| Fonction neuve | S'écrit sur le cœur, dans ce dépôt |
| `thelia-module/Config/schema.xml`, `thelia-module/Config/TheliaMain.sql`, `thelia-module/Config/update/` | Identiques à TheliaCMS (les fichiers de TheliaCMS sont à la racine : la fusion les retrouve par détection de renommage) |
| Sections de ce fichier héritées de TheliaCMS | Réduites le 11/12 : leurs pièges liés à un dossier sont dans `.claude/rules/` ; une fusion de `2.x` qui touche ce fichier garde la version d'ici et range ce qu'elle apporte (règle du dossier, sinon tableau) |
| Cœur | `src/`, `OpenStudio\CmsBundle\`, services par `CoreServices::configure()` ; il ne nomme ni classe ni constante d'un hôte (`Tests/PHPStan/CoreNamesNoHostClassRule`, liste blanche de bibliothèques) |
| Adaptateur Thelia | `thelia-module/` (Composer `thelia/cms-module`, qui requiert `openstudio/cms-bundle`), `TheliaCMS\` ; il trouve le dossier du bundle par la réflexion sur `OpenStudioCmsBundle`, jamais par `dirname(__DIR__)` ; un fichier passe au cœur quand il n'atteint plus aucune classe ni constante d'hôte, même par un autre fichier |
| Hôte Thelia de test | Dépôt cloné dans `packages/cms-bundle` de l'hôte ; `composer.json` de l'hôte : deux dépôts `path` (`packages/cms-bundle/thelia-module` et `packages/cms-bundle` avec `options.versions` `openstudio/cms-bundle` `1.7.x-dev`), `thelia/cms-module` et `openstudio/cms-bundle` requis en `*@dev`, `autoload-dev` `TheliaCMS\\Tests\\` vers `packages/cms-bundle/thelia-module/Tests/` seul (les contrats et doubles du bundle sont dans son `autoload`), puis `composer update thelia/cms-module openstudio/cms-bundle` (la CI le fait) ; Flex inscrit le bundle dans `config/bundles.php` de l'hôte (recette auto-générée, quel que soit le `type` du paquet), où il reste inerte : sans clé `openstudio_cms:` il n'enregistre rien et le module câble ses services lui-même, rien à retirer |
| Hôte de démonstration | `demo/` (Symfony 7.4, Doctrine, Security, sans Thelia) : `composer update -d demo`, puis `php demo/bin/console lint:container` ; ses tests (`demo/phpunit.dist.xml`) recréent la base de `DATABASE_URL` : dans DDEV, `ddev exec -d /var/www/html/packages/cms-bundle/demo 'DATABASE_URL="mysql://root:root@db:3306/cms_demo_test?serverVersion=10.11.0-MariaDB" vendor/bin/phpunit'` |
| Écart avec TheliaCMS | `bash .github/scripts/theliacms-gap.sh` (job quotidien « Gap with TheliaCMS ») : branches surveillées par `THELIACMS_BRANCHES` (`2.x` seule par défaut depuis la bascule du 09/12 ; `main 2.x` avant), une branche absente est dite telle ; la fusion se fait à la main, suites ensuite |
| Ligne 2.x de TheliaCMS (retour arrière) | Branche `2.x` de TheliaCMS, correctifs seulement : un correctif y monte `<version>` de `Config/module.xml` en `2.N.M` et son `release.yml` (copie du workflow partagé qui ne compare qu'aux tags `2.*`, `auto_release_line.yml`) publie ; le report ici : le job d'écart le signale, `git merge refs/theliacms/2.x` dans une branche (renommages détectés comme pour une version de TheliaCMS ; `module.xml` d'ici gardé), noms passés au cœur, suites, version de correctif du bundle si `src/` change ; un correctif d'ici dont 2.x a besoin part à la main en PR vers `2.x` (fichiers à la racine, noms `TheliaCMS\`) |
| Règles par domaine et pièges liés à un dossier | Dans `.claude/rules/`, chargées au contact de leurs fichiers : `core-ports.md` (ports, réglages, langues, adresses, purges), `media-library.md` (médiathèque), `storage-ports.md` (stockage, pages, brouillons), `front-serving.md` (pages servies, lieux du thème, API de lecture, formulaires, démo), `admin-screens.md` (écrans), `bundle-tests.md` (tests du bundle seul), `event-listeners.md`, `demo-host.md`, `generation.md`, `module-tests.md`, `module-migrations.md` ; une règle ou un piège propre à un dossier s'y ajoute, pas ici |
| Documentation intégrateur | `docs/site/` (MkDocs Material, anglais) décrit l'état de `main` pour qui intègre le bundle ; toute PR qui change une route, un paramètre, une valeur de `SiteConfiguration`, un port, une fonction Twig, un écran servi sur Symfony, une charge utile ou une exigence de l'hôte met à jour la page concernée et `status.md` dans la même PR (table « Which change touches which page » de `docs/site/docs/contributing-to-these-docs.md`) ; `Tests/Unit/Docs/IntegratorDocsTest` exige chaque paramètre, valeur et route nommés sur leur page ; build `--strict` vert (`.github/workflows/docs.yml`, commande dans `docs/site/README.md`) ; les `docs/*.md` hérités de TheliaCMS ne bougent pas |
| Tests de contrat | Un trait par port (`Tests/Contract/<Domaine>/<Port>Contract.php`), joué par un test par adaptateur (Thelia : `Tests/Integration/`, Symfony : `demo/tests/`) et par le double en mémoire de `Tests/Support/` ; chaque cas vu rouge en sabotant l'adaptateur |

### Pièges du chantier

| Piège | Parade |
|-------|--------|
| Une classe du même espace de noms citée seulement dans un type PHPDoc (`list<PageListRow>`) n'a pas de `use` : une lecture des imports la rate | Lire les types des balises PHPDoc ; PHPStan (`class.notFound` sous `src/`) tranche |
| Une constante globale de Thelia (`THELIA_LOCAL_DIR`, `DS`) lie un fichier à l'hôte sans aucun nom de classe | Règle `CoreNamesNoHostClassRule` ; l'hôte de démonstration plante au démarrage |
| Un nom complet écrit avec `\` en tête (`new \TheliaCMS\…`) échappe à un remplacement qui exclut le `\` précédent | Après un renommage scripté, chercher l'ancien nom sous toutes ses formes (simple et double `\`) |
| Une entrée de `phpstan-baseline.neon` écrit `Classe\\Nom\:\:Cas` : le `\` qui suit le nom échappe au remplacement scripté (qui exclut un `\` après le nom), l'entrée garde l'ancien nom et l'erreur revient | Après un déplacement de classe, chercher l'ancien nom dans `phpstan-baseline.neon` et lancer `composer stan` |
| Un fichier déplacé dans `src/` qui calcule un chemin par `dirname(__DIR__)` pointe un niveau trop bas | `dirname(__DIR__, 2)` pour la racine du module (`src/Front/BlockStyles.php`) |
| Ici, une fusion sur `main` ne publie pas le module : son « Auto Release » (`thelia-module/.github/workflows/release.yml`) ne tourne que sur TheliaCMS, après le miroir ; le bundle se publie par `bundle-release.yml` au push d'un tag ; Packagist indexe tout tag du dépôt comme version d'`openstudio/cms-bundle`, même celle d'un tag de TheliaCMS ; il resert une version déjà indexée depuis son cache, et un nom de version supprimé (« Delete version ») ou indexé sur un autre commit n'y sera plus jamais publié (`1.0.0-alpha.1` : GitHub seule, `1.0.0-alpha.2` sur Packagist) | `<version>` du module se monte ici, par la PR de release (une fusion de `2.x` qui la change garde celle d'ici) ; ne jamais pousser un tag de TheliaCMS (`remote.theliacms.tagOpt --no-tags`, `git push` sans `--tags`) ; tant qu'Actions est bloqué, créer la release à la main avec le même script (`bash .github/scripts/release-notes.sh <tag> > notes`, puis `gh release create <tag> --verify-tag --notes-file notes`, `--prerelease` si le tag contient un `-`) ; un tag publié ne se déplace ni ne se repose : une erreur se corrige par la version suivante ; contrôler la publication sur `repo.packagist.org/p2/openstudio/cms-bundle.json` (la page du paquet et `packagist.org/packages/…json` sont en cache CDN et listent les versions supprimées) |
| Tester une branche de TheliaCMS dans le clone de l'hôte (correctif à reporter) : `demo/vendor`, ignoré par git, reste dans l'arbre, et la suite de TheliaCMS charge son `ClassLoader` en double (« Cannot declare class Composer\Autoload\ClassLoader ») | Déplacer `demo/vendor` et `demo/composer.lock` hors du module le temps du test, renommer `var/cache/test` avant et après ; au retour sur `main`, `demo/` est recréé par git : y remettre les deux, pas le dossier entier |
| `SitemapCostTest::testAScheduledPublicationAndAScheduledRemovalShowWithoutAnyWrite` (hérité de TheliaCMS) échoue parfois dans la suite complète : `+2 seconds` puis `sleep(3)`, sans marge pour l'arrondi à la seconde | Relancer ce test seul avant de chercher une régression ; le correctif part sur TheliaCMS, puis arrive ici par la fusion |
| Une version de TheliaCMS fusionnée ici réintroduit des noms que les ports ont retirés : un fichier modifié de part et d'autre est suivi dans `src/` par la détection de renommage et y amène `LangQuery`, `AccessManager`, `SecurityContext`, `TokenProvider`, ou un nom `TheliaCMS\…` d'une classe passée au cœur (gabarits Twig compris, `constant('TheliaCMS\\…')`) ; et `theliacms/main` est ambigu (`refs/theliacms/main` existe aussi) | Après la fusion, chercher ces noms dans les lignes ajoutées (`git diff origin/main -- '*.php' '*.twig'`) et les classes déplacées ; viser `refs/remotes/theliacms/main` ; PHPStan (`class.notFound`) tranche |
| Tous les jobs de CI rouges en quelques secondes, sans aucune étape jouée : GitHub Actions refuse de les démarrer (facturation, limite de dépenses), pas une erreur du code | Lire l'annotation du job (`gh api repos/<dépôt>/check-runs/<id du job>/annotations`) avant de chercher dans le code ; relancer après régularisation (`gh run rerun <run> --failed`) |
| Une signature qui passe d'un `CmsPage` à un id : PHPStan ne voit pas l'appelant qui tient un modèle Propel (`CmsPageQuery::findPk()` rend `mixed`, un `$page` tiré d'un `findOne()` aussi), il reste vert ; J2c1 a trouvé ainsi `TranslationBackfill`, `DeclaresTestKinds`, `KindGuardsTest`, `AdoptPageTest` par la suite d'intégration | Après le changement, chercher l'ancien appel sous toutes ses formes (`grep -rnE "(forPage\|saveContent\|publish)\(\$(page\|model\|zone\|content)"`), puis jouer la suite d'intégration entière ; ne pas conclure d'un PHPStan vert |
| Un test qui attend d'ICU « je ne sais pas nommer ce pays » (`CQ`, Sercq) casse quand l'ICU de la CI le nomme | Un code que l'ISO laisse aux utilisateurs (`QQ`), jamais nommé |
| Tests d'octets des écrans médias et documents rouges sur un hôte DDEV neuf : `data-max-size` et `data-max-video-size` suivent `post_max_size` du php.ini (100 Mo sous DDEV) ; les fixtures attendent 20 Mo, la valeur du script `phpc` de thelia/thelia | Suite d'intégration lancée avec `php -d post_max_size=20M vendor/bin/phpunit …` (ou `ddev composer phpc`), jamais en réenregistrant les fixtures |
| Hôte Thelia de test sur un poste neuf : le clone du bundle hors de l'hôte n'est pas vu du conteneur DDEV | Cloner `thelia/thelia`, y cloner le dépôt dans `packages/cms-bundle`, puis les retouches de `composer.json` de la CI (les deux dépôts `path`, `thelia/cms-module` et `openstudio/cms-bundle` en `*@dev`, l'`autoload-dev` des tests, les thèmes `dev-main as 1.99.0`), `composer update`, `composer test:prepare` ; ces retouches restent locales (`.git/info/exclude`) ; l'hôte suit `thelia/thelia` `main` comme la CI, jamais un commit plus ancien (les thèmes `dev-main` appellent des classes du core récentes : `test:prepare` meurt dans `cache:pool:clear`) ; assets de Flexy absents (500 sur tout aperçu) : `php Thelia importmap:install` et `bin/console tailwind:build` avec `APP_ENV=test` et la liste `env -u DATABASE_* -u MESSENGER_*` des commandes de test (l'environnement dev n'a pas de modèles Propel), puis renommer `var/cache/test` ; hôte existant passé sur un core plus récent : renommer `var/propel/test` et `var/cache/test`, mais aussi `var/propel/dev` et `var/cache/dev` (jamais les supprimer), sinon le back-office de dev répond 500 sur les écrans natifs dont le modèle a changé (classe ou méthode Propel introuvable : `QuoteQuery`, `SearchLogTableMap`, `getOutstanding`) ; ils se reconstruisent à la requête suivante |
| Démo servie derrière le routeur DDEV en https : elle construit les liens d'aperçu depuis le schéma de la requête qu'elle reçoit (http), et la page https refuse de les encadrer (contenu mixte) | Servir la démo en http sur un port exposé par un `.ddev/config.*.yaml` local (`web_extra_exposed_ports`, `web_extra_daemons`), `DEMO_SITE_URL` sur la même adresse ; couper ce démon avant tout test de la démo, même un seul (son amorce vide le dossier `media` qu'il écrit : les images servies répondent 404 ensuite) |

## Stack

| Composant | Version |
|-----------|---------|
| Framework | Thelia 3 (`thelia/core ^3.4.6`, `<thelia>3.4.6</thelia>` dans `Config/module.xml`) |
| PHP | ≥ 8.3 (CI : 8.3, 8.4, 8.5) |
| ORM / front | Propel (`Config/schema.xml`) ; front Flexy/Twig (`templates/frontOffice/flexy`, `templates/front`) ; back-office Twig (`templates/backOffice/default-twig`) |
| Environnement | Aucun dans le dépôt : testé dans un hôte Thelia 3 sous DDEV, dépôt cloné dans `packages/cms-bundle` et monté par Composer (deux dépôts `path`) |
| CI | GitHub Actions : `ci.yml` au push de toute branche (style, `composer validate`, audit, tests sur `thelia/thelia@main` en PHP 8.3 à 8.5, sur Thelia 3.4.6 (plancher) et sur la ligne 3.4, PHPStan), `bundle-release.yml` (release du bundle au push d'un tag), `docs.yml`, `theliacms-gap.yml` ; le module a ses `ci.yml` et `release.yml` dans `thelia-module/.github/`, lus seulement sur TheliaCMS |

## Namespace et fichiers clés

- Racine : bundle `openstudio/cms-bundle` (`OpenStudio\CmsBundle\` → `src/`) ; `thelia-module/` : module `thelia/cms-module` (`TheliaCMS\` → `thelia-module/`), classe module `thelia-module/TheliaCMS.php`
- Schéma : `thelia-module/Config/schema.xml`, `thelia-module/Config/TheliaMain.sql` (install neuve), `thelia-module/Config/update/<version>.sql` (montées)
- Version : `<version>` de `thelia-module/Config/module.xml`
- Doc contributeur : `docs/developing.md` (pièges), `docs/adr/` (décisions), `CHANGELOG.md` (Keep a Changelog, section `[Unreleased]`)

## Commandes

```bash
# Le bundle seul (racine de ce dépôt, son vendor/, aucun paquet Thelia) : composer install
composer test        # phpunit.xml.dist, Tests/Unit sous OpenStudio\CmsBundle\Tests\
composer stan        # phpstan.dist.neon + phpstan-baseline.neon : régénérer après un correctif, jamais y ajouter une erreur neuve
composer cs          # composer cs:fix pour appliquer

# Le module : depuis packages/cms-bundle/thelia-module de l'hôte (outils de l'hôte)
composer stan        # --autoload-file=phpstan-bootstrap.php : la règle du bundle se charge avant le conteneur de PHPStan
composer cs          # composer cs:fix pour appliquer
composer test        # = suite unitaire du module ci-dessous

# Tests : depuis la racine de l'hôte Thelia 3, dans le conteneur DDEV
vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.xml.dist
php bin/test-prepare   # avant la première suite d'intégration
env -u DATABASE_NAME vendor/bin/phpunit -c packages/cms-bundle/thelia-module/phpunit.integration.xml.dist

# Cache du conteneur de test (après service, route, listener ou template modifié)
env -u DATABASE_NAME php Thelia cache:clear --env=test --no-debug
```

## Zones protégées

Ne jamais modifier :
- `vendor/`, `node_modules/` de l'hôte
- `composer.lock` de l'hôte, `.env.local`
- `Model/Base/`, `Model/Map/` (générés par Propel, ignorés par git)
- Un `Config/update/<version>.sql` déjà publié (créer une nouvelle version)

## Skills actifs

- `os:security`, `os-php:php`, `os-php:symfony`
- `thelia:thelia3`, `thelia:propel-thelia`, `thelia:api-platform`, `thelia:symfony-ux`
- `thelia:thelia3-backoffice-twig` (écrans d'administration du module)
- `thelia:thelia3-tooling`, `thelia:ddev` (hôte de test)
- `thelia:code-review-expert`, `thelia:docs-templates`

## Enrichissement auto

`/os:review` et `/os:feature` enrichissent ce fichier (conventions) et `REVIEW.md` (règles de review) quand des patterns projet sont découverts. `/os:capitalize` y verse en fin de session ce qui sert à toute l'équipe : pièges, intégrations externes et leurs runbooks, cartographie d'exploitation, sans compte ni accès ni secret. Ne pas supprimer les entrées ajoutées automatiquement sauf si obsolètes.

## Conventions projet

- Commits en anglais, `type(hors-ticket): …` (dépôt sans ticket GitLab) ; branche `feat/…` ou `fix/…`, PR sur GitHub vers `main`
- Release : le bundle sort sur un tag `X.Y.Z[-pre]` posé sur `main` après un commit qui transforme `[Unreleased]` de `CHANGELOG.md` (racine) en `[X.Y.Z] - AAAA-MM-JJ` (avec ses liens de pied) ; le module sort par branche `chore/release-X.Y.Z` depuis `main`, un commit `chore(release): X.Y.Z, <résumé>` qui monte `<version>` de `thelia-module/Config/module.xml` et transforme `[Unreleased]` de `thelia-module/CHANGELOG.md` en `[X.Y.Z] - AAAA-MM-JJ`, puis PR, fusion, et le miroir vers TheliaCMS (ligne « TheliaCMS depuis 3.0.0 ») ; jamais un numéro de module déjà tagué sur TheliaCMS (`git ls-remote --tags theliacms <version>`)
- Chaque changement visible ajoute son entrée dans `[Unreleased]` du `CHANGELOG.md` racine (bundle) ou de `thelia-module/CHANGELOG.md` (correctif du module), dans le même commit
- Tout appel IA passe par `Thelia\Domain\Ai\AiGatewayInterface` sous un usage `#[AsAiUsage]` du module ; aucun SDK de fournisseur
- Décision d'architecture : un ADR numéroté dans `docs/adr/`

## Pièges connus

Liste complète et parades dans `docs/developing.md` ; pièges liés à un dossier dans `.claude/rules/`.

| Piège | Parade |
|-------|--------|
| Lien symbolique de l'hôte vers un clone hors de l'hôte : non résolu dans le conteneur DDEV | Cloner dans `packages/cms-bundle` de l'hôte (Composer y lie `vendor/` par des liens relatifs) |
| SQL ajouté à un `update/<version>.sql` déjà déployé : jamais rejoué | Nouveau fichier de version + `module.xml` + `TheliaMain.sql`, rejouable (`information_schema`) |
| Modèles Propel gardés tant que le hash correspond | Après `schema.xml` modifié : supprimer `var/propel/dev` et `var/propel/test` de l'hôte |
| `DATABASE_NAME=db` de DDEV branche les tests d'intégration sur la base de dev | `env -u DATABASE_NAME`, et reconstruire `var/cache/test` / `var/propel/test` bâtis sans |
| Twig de test non rechargé : un test passe sur l'ancien gabarit | Écarter `var/cache/test/twig` (ou `touch` + `var/cache/test`) avant les tests |
| `composer cs:fix` lancé dans le clone de l'hôte : la correction reste dans l'hôte | Recopier les fichiers corrigés vers ce dépôt (`cmp` fichier par fichier) avant de committer |
| La CI garde le `upload_max_filesize` par défaut de PHP (2 Mo) : un fichier de test plus lourd est refusé par PHP avant le module | `ini-values` de `setup-php` dans `ci.yml` ; un test qui en dépend se saute, avec sa raison, sous la limite |
| Après une montée de Flexy dans l'hôte (`composer update thelia/flexy`), tout le front répond 500 (asset `@hotwired/stimulus` absent), ou des styles neufs du thème manquent (« Aller au contenu » visible : `var/tailwind/app.built.css` plus ancien que la source) | `php Thelia importmap:install`, `bin/console tailwind:build`, puis `cache:clear` |
| Flexy `main` exige `thelia/core ^3.4`, que Packagist ne publie pas encore : `main` ne peut pas sortir de version installable | Les correctifs pour le core 3.3 partent sur la branche de maintenance `1.3` de Flexy (même schéma que `1.2` ; n'en créer aucune parallèle) : PR vers `1.3`, qui lance la CI du thème sans file de fusion ; puis une PR qui monte `<version>` de `template.xml`, et le tag `1.3.N` sur son commit de fusion. Flexy supprime la branche d'une PR fusionnée. Ne pas forcer `-W`, qui monte le core |
| « Auto Release » de TheliaCMS rouge sur `main` après une fusion sans montée de version (« <version> is still X.Y.Z, already tagged ») : voulu, pas une panne | Rien à réparer : la PR miroir `chore(release): X.Y.Z, …` publie, et la release passe au vert |
| Version du bundle qui porte le nom d'un tag de TheliaCMS : Packagist les a tous indexés une fois (05/12) et ressert l'ancien commit au push du tag (`1.0.0` → le module TheliaCMS 1.0.0 ; sortie corrigée par `1.0.1` ; `1.5.0` le 24/12, corrigée par `1.5.1`) | Avant de choisir un numéro : `git for-each-ref refs/theliacms/tags` ; noms grillés : `1.0.0`, `1.0.0-alpha.1`, `1.5.0`, `1.6.0` à `1.6.2`, `2.4.0` à `2.43.1` ; `Tests/Unit/ReleaseNumberTest` refuse ces noms ; après le tag, comparer la référence de `repo.packagist.org/p2` au commit du tag |
| CI sous MySQL 8, hôte DDEV sous MariaDB : une date à fraction de seconde est arrondie par l'un, tronquée par l'autre (test vert sur l'hôte, rouge une fois sur deux en CI) | Date de test construite à la seconde (`date('Y-m-d H:i:s', …)`) |
| Hôte de test en environnement dev : le profileur Symfony pose ses propres cookies (`main_deauth_profile_token`), le cache partagé du core ne partage donc aucune page ; `curl -I` y montre toujours `private, no-store`, quel que soit le code | Prouver les en-têtes de cache par un test qui passe par tout `kernel.response` (`CoreSharedCacheTest::respondThroughTheKernel`), ou sur un hôte en environnement prod |
| SEOne : la CI refuse une PR sans montée de version (job « Version bump ») ; Flexy (thelia-templates/flexy) fusionne par une file de fusion | Monter `<version>` et le titre du CHANGELOG dans la PR SEOne ; compter environ 15 min pour la file de Flexy |
| La suite de Flexy sur l'hôte (`vendor/bin/phpunit -c templates/frontOffice/flexy/phpunit.xml.dist`) tourne sans debug : après un gabarit du thème modifié, `cache:clear --env=test` vide le conteneur debug et Twig sert encore l'ancien gabarit | `bin/console cache:clear --env=test --no-debug` |
| Deux suites d'intégration en même temps sur l'hôte (ou une suite coupée) : doublons en base de test (`admin-40`, `ROUND-TRIP-REF`), des centaines d'échecs sans rapport avec le code | `php bin/test-prepare`, puis une seule suite à la fois |
| Clone de l'hôte passé d'une branche à une autre quand l'une ajoute un service : le conteneur de test compilé ne se reconstruit pas, toute la suite tombe (plus de mille erreurs, aucune assertion) | Renommer `var/cache/test` de l'hôte (jamais le supprimer), puis relancer la suite |
| Banc de déterminisme en cours sur l'hôte (appels payants pendant une demi-heure par manche) : une copie de code, un `cache:clear` ou une suite fait échouer les appels en vol ; deux manches ensemble se bloquent (une génération par page à la fois) | Rien sur l'hôte pendant une manche ; les manches l'une après l'autre |
| Deux PR ouvertes qui ajoutent chacune une section sous `[Unreleased]` du CHANGELOG : conflit dès que la première est fusionnée, et `gh pr update-branch` échoue alors | Fusionner `main` dans la branche, garder les deux entrées dans l'ordre Added, Changed, Fixed, relancer la suite |
| La base de test n'a ni connexion ni modèle IA, et le juge des fichiers comme la passerelle du core sont des services privés : un test d'intégration n'envoie aucun appel réel (le juge répond `no_model`) | Pour un essai avec un vrai modèle, script jetable dans `var/` de l'hôte, sur le noyau `dev` : récupérer les services du core par réflexion depuis un service public (le contrôleur `ContentController`), puis appeler le service ; les appels s'inscrivent au journal IA de la base de dev |
| Une PR (externe ou d'une autre session) ouverte avant une release peut garder ses entrées de CHANGELOG sous le titre de la version publiée entre-temps : la fusion de `main` passe sans conflit et les y laisse | Avant chaque release, comparer chaque section publiée à son tag : `diff <(git show X.Y.Z:CHANGELOG.md \| sed -n '/^## \[X.Y.Z\]/,/^## \[/p') <(sed -n '/^## \[X.Y.Z\]/,/^## \[/p' CHANGELOG.md)` ; déplacer les entrées sous `[Unreleased]` |
| Deux PR ouvertes qui créent chacune un ADR prennent le même numéro (`docs/adr/0013-…` deux fois) : la fusion de `main` passe sans conflit de fichier, seul `docs/adr/README.md` entre en conflit | À la fusion de `main` dans une branche, `ls docs/adr` : renuméroter l'ADR de la branche, son titre, sa ligne du README et tous ses renvois (`grep -rn "ADR <n>"`) |
| Un contrat de cas du banc changé (`docs/evaluation/components/cases/*.json`) fait changer le verdict des essais enregistrés : `ComponentBenchReplayTest` échoue sur des essais dont le code n'a pas bougé | Rejuger les enregistrements concernés (`Tests/Fixtures/component-bench/<ronde>/<cas>-*.json`, bloc `verdict`) dans le même commit que le contrat, et le dire dans le message |
| Flexy avant 1.3.1 ne livre pas de `config/theliacms.yaml` : sur un hôte en 1.3.0, le catalogue n'offre aucun composant du thème, ni au générateur ni à `cms_component()` | `composer update thelia/flexy` (1.3.1 : quinze composants, `heading_styles`, `product.content`, méta sociales), puis `php Thelia importmap:install`, `bin/console tailwind:build`, `cache:clear` |
| La CI du module installe `thelia/flexy:dev-main` (jobs Thelia `main` et 3.4) et la dernière version publiée de SEOne, de TheliaLibrary et des modules : une PR Flexy fusionnée qui change un `@prop` ou le `theliacms.yaml`, ou une version de SEOne qui ajoute une ligne à un lieu du thème (1.9.0 : une ligne vide en tête de `layout.head.bottom`), rend `main` du module rouge sans aucun commit du module, alors que l'hôte local, sur son `composer.lock`, reste vert | Un test d'écran vise un champ ou une liste par son nom, jamais par un compte, et un test d'octets d'un lieu ne compte pas ce que l'amont y laisse vide (`PlacesWrittenTest::normalized()`) ; CI rouge sans cause dans le diff : comparer les paquets installés par le dernier run vert et par le rouge (lignes `Installing`/`Locking` de `gh run view <id> --log`), puis lire le changement amont ; après la fusion d'une PR Flexy de ce type, relancer la CI du module avant d'enchaîner les fusions |
| Une page de preuve « supprimée » au back-office va à la corbeille (`deleted_at`) ; `thelia_cms:pages:purge-trash` ne l'efface qu'après la durée de rétention | Effacer la page par son id, puis vider la corbeille seulement si elle ne contient que les pages créées pour la preuve |
| Deux sessions sur le dépôt préparent la même release : `chore/release-X.Y.Z` existe déjà sur GitHub, le push est refusé (non fast-forward) | Avant de préparer une release : `gh pr list --search "chore(release)" --state all -L 3` et `git ls-remote --heads origin 'chore/release-*'` ; une PR ouverte : ne pas la doubler |
| Fusionner `main` dans une branche de PR pendant qu'une suite tourne sur le clone de l'hôte : les fichiers changent sous la suite | Faire la fusion dans un `git worktree` hors du clone (`git worktree add <dossier> <branche>`), puis `git worktree remove` ; les tests se jouent dans le clone, une fois la suite finie |
| Une branche de Flexy ou de SEOne à tester sur l'hôte : les deux y sont installés par Composer (`templates/frontOffice/flexy`, `vendor/thelia/modules/SEOne`), qu'on ne modifie pas | Flexy : vérifier que la copie de l'hôte est identique à son tag (`git archive <tag>` extrait à part, puis `diff -rq`), y recopier les fichiers de la branche, tester, puis y remettre les fichiers du tag et retirer ceux ajoutés. SEOne : `git worktree add <hôte>/local/modules/SEOne <branche>` (prime sur `vendor/`), `vendor/bin/phpunit -c phpunit.xml.dist local/modules/SEOne/Tests` comme la CI partagée, puis `git worktree remove`. Dans les deux cas, renommer `var/cache/test` avant la suite et après |
| Flexy n'affiche que le premier niveau du menu `footer` (`Layouts/Footer/Base.html.twig` parcourt `content_slot('footer_links')` sans les enfants), et une entrée sans cible ni libellé dans la langue lue est écartée du menu : un pied de page fait d'intitulés de groupe n'affiche aucun lien, et un site servi en `en_US` perd les entrées libellées en français seulement | Menu `footer` à plat ; une entrée sans cible (intitulé) ou vers une URL porte un libellé dans chaque langue active |
| Un hôte où le site d'exemple a tourné (`Tests/Browser/sample-site/seed.php` désactive Page et TheliaBlocks) : `bin/install` plante ensuite au démarrage (« Page\Model\Base\PageTypeQuery not found »), sur des modèles Propel bâtis sans ces modules ; et le script Composer `demo-database` de l'hôte passe `APP_ENV=test`, donc réinstalle la base de test | Renommer `var/propel/dev` avant `bin/install` ; pour la base de dev, lancer `bin/install` dans le conteneur avec les `DATABASE_*` de l'environnement, pas par ce script |
