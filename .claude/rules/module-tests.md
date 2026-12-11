---
paths:
  - "thelia-module/Tests/**"
  - "thelia-module/Hook/CmsDashboardHook.php"
---

# Tests du module sur l'hôte Thelia : pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- L'alias d'un port (`AdministratorAccess` → `TheliaAdministratorAccess`) est inliné dans les services qui le demandent : le conteneur de test ne le connaît plus (« private and nothing references it ») → Parade : Dans un test d'intégration, prendre l'adaptateur par sa classe concrète
- Test qui change les langues de la boutique : `Lang::getDefaultLanguage()` et `Lang::getActiveLangs()` gardent une valeur statique que le rollback de la transaction ne remet pas (`core/lib/Thelia/Model/Lang.php`) → Parade : `Lang::resetDefaultLanguageCache()` et `Lang::resetActiveLangsCache()` après la mise en place et au `tearDown()` (`Tests/Integration/Locale/TheliaLanguagesTest.php`) ; une langue désactivée (`setActive(0)`) reste aussi dans le pool d'instances de `Lang`, qu'un test suivant du même processus relit périmé : `LangTableMap::clearInstancePool()` au `tearDown()` (`Tests/Integration/Content/ComponentScreenContractTest.php`)
- Un test du module qui nomme une classe de `openstudio/ux-showcase-bundle` (en `suggest`) : rouge sur les jobs Thelia plancher (3.4.2) et 3.4 de la CI de TheliaCMS, qui ne l'installent pas (présente sur les jobs `main` et sur l'hôte local) → Parade : Sauter le cas sans elle (`interface_exists()`, `ToolkitLinkTest::access()`, `ShowcaseLibraryContractTest`) ; le prouver en retirant son espace de noms au chargeur de Composer (`$loader->setPsr4('OpenStudio\\UxShowcaseBundle\\', [])` dans un `--bootstrap` jetable)
- Un test qui lit un composant de Flexy (`dev-main` en CI) casse quand le composant change en amont → Parade : Le test lit un composant de ses fixtures (`Tests/Fixtures/theme-components/`, `ThemeComponentUndocumentedTest`)
- Test qui compte les requêtes : le pool d'instances de Propel et la mémoire d'adresses du core cachent la requête posée par page → Parade : `forgetWhatWasRead()` du trait `CountsStatements` avant chaque mesure
- Base de test sans adresse de boutique (`store_email` vide) : tout courriel échoue sur l'expéditeur, et `SubmissionMailer` journalise sans lever → Parade : Écrire `store_email` dans le `setUp()` ; lire les envois par `mailer.message_logger_listener` (`FormSubmissionTest`)
- `IntegrationTestCase` enveloppe chaque test dans une transaction (`$useTransaction = true`) : un test qui vérifie qu'un effet suit un commit en comparant le niveau de transaction à zéro ne voit jamais le commit → Parade : Comparer `ConnectionWrapper::getNestedTransactionCount()` à sa valeur avant l'appel (`Tests/Integration/Content/ContentSideEffectsTest.php`)
- Réponse en flux (`StreamedResponse`, export des réponses) dans un test : `$client->getResponse()->getContent()` rend `false` → Parade : Lire `$client->getInternalResponse()->getContent()` (`SubmissionExportFileTest`)
- Le bloc du module sur l'accueil du back-office (`Hook/CmsDashboardHook.php`) ne s'affiche qu'en mode vitrine : un test qui cherche ses éléments sur `/admin` trouve une page sans eux → Parade : Passer `CmsSettings::SITE_MODE` à `SiteMode::Showcase` le temps de la requête et le remettre ensuite (`StaleTranslationTest::dashboard()`)
- Test d'intégration : après un écran du back-office, le noyau de test garde les gabarits du back-office devant ceux du thème ; une page du site demandée ensuite (aperçu, front) sort dans la mise en page du back-office, sans les hooks du thème → Parade : Demander cette page en premier dans le test (`SiteComponentScreenTest::testThePreviewLinksTheScriptOfTheVideosAsTheSiteDoes`)
- Base de test installée avant un droit neuf : la ressource n'existe pas, et `EditorProfileSeeder` (qui parcourt `resource`) ne l'accorde pas ; `restrictedAdmin()` la crée, lui, sans titre → Parade : Jouer `TheliaCMS::update($v, $v)` dans le test avant le seeder (`PagePublishRightTest::testTheSeededEditorProfilePublishes`)
