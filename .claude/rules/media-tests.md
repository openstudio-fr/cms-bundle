---
paths:
  - "Tests/Integration/**/*.php"
  - "Tests/Contract/Media/*.php"
  - "Tests/Support/Media*.php"
  - "Tests/Support/InMemoryMedia*.php"
---

# Tests qui écrivent dans la médiathèque

- La transaction d'`IntegrationTestCase` reprend les lignes, pas les fichiers : une image stockée par un test (`MediaLibrary::store()`, un écran d'envoi, un outil d'import) laisse son fichier dans le dossier de TheliaLibrary de l'hôte. Relever les fichiers du dossier au `setUp()` et retirer les nouveaux au `tearDown()` (`Tests/Integration/Generation/ImportImageToolTest.php`) ; prouver la propreté par le compte du dossier avant et après la suite complète.
- Un cas qui ne peut pas échouer ne prouve rien : `getimagesize()` ne lit rien d'une vidéo, donc « une vidéo garde des dimensions nulles à la lecture » reste vert même sans le code testé. Le voir rouge sous sabotage avant de le garder.
- Les contrats de réception et du SVG (`MediaIntakeContract`, `SvgCleanerContract`) ne se jouent que sur les adaptateurs ; le double en mémoire ne joue que les fiches et les étiquettes.
