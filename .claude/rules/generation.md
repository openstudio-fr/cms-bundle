---
paths:
  - "src/Generation/**"
  - "thelia-module/Generation/**"
  - "Tests/Contract/Generation/**"
  - "Tests/Support/SessionClosedOnceStreamed.php"
---

# Génération (flux, session) : pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- Une génération en flux (`GenerationStream`) envoie ses en-têtes au premier événement sur un serveur web (`flush()` vide les tampons), jamais en ligne de commande : une session que Symfony a fermée avant la réponse et que le flux relit ensuite ne peut plus s'ouvrir (« headers have already been sent »), la génération finit en « unexpected error » avant tout appel, alors que les tests restent verts (#168, vu sur la démo sous `php -S`) → Parade : Lire la session avant le premier événement (`DetachedSession::run()` englobe `$events->start()`) ; un cas de flux se prouve avec `Tests/Support/SessionClosedOnceStreamed`, qui refuse de démarrer une fois le tampon écrit (`GenerationRunnerContract::testAStreamReadsTheSessionBeforeItWritesAnything`) ; un écran en flux se juge au navigateur sur un hôte servi
