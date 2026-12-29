---
paths:
  - "src/ImportExport/**"
  - "src/Symfony/ImportExport/**"
  - "thelia-module/ImportExport/**"
  - "Tests/Contract/ImportExport/**"
  - "thelia-module/Tests/Integration/ImportExport/**"
  - "demo/tests/ImportExport/**"
---

# Export et import d'un site

Le format, la vérification avant l'écriture et leurs raisons : `docs/adr/0026-a-site-travels-as-one-file-checked-before-it-is-written.md`.

- La simulation est le vrai import, annulé (`SiteImporter::simulate()` lève `SimulationDone` à la fin de l'unité de travail) : tout ce qu'une étape fait hors de la base (ligne de journal, cache vidé, fichier écrit) survit à l'annulation → Parade : passer par `Transactions::afterCommit()`, y compris dans un écrivain que l'étape appelle (`PageTypeWriter`, `PageTagWriter`), et par `ReceivedFiles` pour un fichier ; le prouver par `ImportSimulationContract`
- `simulate()` se lance hors de toute unité de travail : les lignes d'une unité englobante partiraient avec elle. Un test Thelia de la simulation pose donc `$useTransaction = false` et efface lui-même ce qu'il a écrit (`ImportSimulationTest`)
- Après une annulation, Thelia garde en mémoire les réglages et les lignes lus : `PropelTransactionBoundary::forgetWhatWasRead()` les vide ; un nouveau cache statique alimenté pendant un import s'y ajoute
- Un avertissement du rapport s'écrit en gabarit anglais et valeurs séparées (`ImportReport::warn(gabarit, ...valeurs)`), jamais en phrase assemblée : le gabarit est la clé des deux catalogues → Parade : ajouter la phrase aux catalogues français et anglais, `TransferMessagesCatalogueTest` rougit sinon
