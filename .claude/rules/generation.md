---
paths:
  - "src/Generation/**"
  - "thelia-module/Generation/**"
  - "Tests/Contract/Generation/**"
  - "Tests/Support/SessionClosedOnceStreamed.php"
---

# Génération (flux, session) : pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- Une génération en flux (`GenerationStream`) envoie ses en-têtes au premier événement sur un serveur web (`flush()` vide les tampons), jamais en ligne de commande : une session que Symfony a fermée avant la réponse et que le flux relit ensuite ne peut plus s'ouvrir (« headers have already been sent »), la génération finit en « unexpected error » avant tout appel, alors que les tests restent verts (#168, vu sur la démo sous `php -S`) → Parade : `DetachedSession::run()` englobe tout le flux, de `$events->start()` au dernier événement, enregistrement et messages traduits compris (le traducteur de Thelia lit la langue en session, l'enregistrement lit l'administrateur : lus après `run()`, ils cassaient encore en 1.1.1) ; un cas de flux se prouve avec `Tests/Support/SessionClosedOnceStreamed`, qui refuse de démarrer une fois le tampon écrit (`GenerationRunnerContract::testAStreamReadsTheSessionBeforeItWritesAnything`, `AdminScreenTestCase::closeTheSessionOnceStreamed()` pour un écran du module) et derrière un vrai serveur (`StreamedGenerationOverHttpTest`) ; un écran en flux se juge au navigateur sur un hôte servi
