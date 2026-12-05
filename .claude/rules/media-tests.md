---
paths:
  - "thelia-module/Tests/Integration/**/*.php"
  - "Tests/Contract/Media/*.php"
  - "Tests/Support/Media*.php"
  - "Tests/Support/InMemoryMedia*.php"
  - "Tests/Support/Mp4Videos.php"
  - "Tests/Support/QuickTimeVideos.php"
  - "thelia-module/Tests/Support/Mp4VideoRows.php"
  - "thelia-module/Tests/Support/QuickTimeLibrary.php"
---

# Tests qui écrivent dans la médiathèque

- La transaction d'`IntegrationTestCase` reprend les lignes, pas les fichiers : une image stockée par un test (`MediaLibrary::store()`, un écran d'envoi, un outil d'import) laisse son fichier dans le dossier de TheliaLibrary de l'hôte. Relever les fichiers du dossier au `setUp()` et retirer les nouveaux au `tearDown()` (`thelia-module/Tests/Integration/Generation/ImportImageToolTest.php`) ; prouver la propreté par le compte du dossier avant et après la suite complète.
- Un cas qui ne peut pas échouer ne prouve rien : `getimagesize()` ne lit rien d'une vidéo, donc « une vidéo garde des dimensions nulles à la lecture » reste vert même sans le code testé. Le voir rouge sous sabotage avant de le garder.
- Les contrats de réception et du SVG (`MediaIntakeContract`, `SvgCleanerContract`) ne se jouent que sur les adaptateurs ; le double en mémoire ne joue que les fiches et les étiquettes.
- Sur Thelia, une variante demandée par un test (`/image-library/…`) est stockée par TheliaLibrary dans `public/image-library/{id}/` de l'hôte, hors de la transaction : la retirer au `tearDown()` comme les fichiers sources (`TheliaMediaVariantsTest`), et compter ce dossier avant et après la suite.
- Les contrats des variantes et de la diffusion (`MediaVariantsContract`, `MediaServingContract`) se jouent sur Thelia en boîte noire : on ne lit ni ne modifie TheliaLibrary (GPL). Un cas s'y voit rouge en sabotant l'environnement du test (écouteur `kernel.response`, variantes stockées, fichier source), pas le code de la bibliothèque.
- Hors contrat parce que Thelia s'écarte d'IIIF ou du plan : le résultat d'un seul côté (`w,`, `,h` : carré sur Thelia, ratio gardé sur Symfony), `jp2` (500 sous GD), le type MIME d'une vidéo QuickTime ou WebM (servie en `video/mp4` par Thelia). Ne pas les y ajouter sans décision.
