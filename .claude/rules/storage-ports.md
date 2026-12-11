---
paths:
  - "**/Propel*Rows.php"
  - "**/Propel*Ledger.php"
  - "src/Symfony/**/Dbal*.php"
  - "Tests/Contract/**/*.php"
  - "Tests/Support/InMemory*.php"
  - "src/**/Storage/*Sql.php"
  - "src/Storage/**"
  - "src/Symfony/Storage/**"
  - "thelia-module/Storage/**"
  - "demo/tests/Storage/**"
  - "src/Page/**"
  - "thelia-module/Page/**"
  - "thelia-module/Content/Editing/**"
---

# Ports de stockage (étape 4) : pièges des adaptateurs et des contrats

- Une lecture qui passe à côté du modèle Propel (`->select([...])`, SQL brut) passe aussi à côté de son garde `&#N;` : une colonne d'un modèle gardé (`EncodesSupplementaryCharacters`) se relit par `SupplementaryCharacters::fromNumericReferences()`, sinon la liste ou l'export montre `&#128512;` là où la fiche montre l'emoji (`PropelSubmissionRows::dataOf()`, `PropelSubmissionRowsTest`).
- La connexion de la base de test de l'hôte Thelia porte les caractères sur quatre octets : retirer le garde d'un modèle ne fait rougir aucun cas (mutation équivalente). Un cas qui prouve le décodage écrit la ligne telle qu'un site la stocke (`UPDATE … SET data = '…&#128512;…'`), puis relit par le port.
- Comparer les textes d'un contrat par `assertSame`, jamais `assertEquals` : ce dernier lit `null` comme `''`, et la mutation « un texte nul relu vide » reste verte.
- Sur Propel, une clé étrangère refuse avec le même SQLSTATE 23000 qu'un index unique : avant de lever l'exception « code déjà pris », relire le code en base (`PropelComponentRows::add()`), sinon une marque refusée par la clé passe pour un doublon.
- Un cas que seul le schéma tient sur Thelia (index unique, clé, longueur de colonne) se voit rouge en sabotant la base `test` (`DROP INDEX`, `ALTER TABLE`), remise ensuite à l'identique : `SHOW CREATE TABLE` avant et après, seul `AUTO_INCREMENT` peut différer.
- Une lecture de liste est une seule instruction, quel que soit le nombre d'ids (`IN (…)`), et son ordre est un `ORDER BY` en SQL sur les deux adaptateurs : un tri en PHP n'a pas l'ordre de la collation (accents, casse). Relever le nombre d'instructions sur `main` avant de toucher une lecture (`CountsStatements`) et le garder égal ou plus bas ; le double trie par `Tests/Support/GeneralCollation` (`utf8mb4_general_ci`).
- Une table que le module ne possède pas (`admin`, `lang`, `module_config_i18n`…) peut être restée en utf8mb3 sur un site venu de Thelia 2 : `COLLATE utf8mb4_…` y est refusé (erreur 1253), et la base de test, en utf8mb4, ne le montre pas. Passer par `CONVERT(col USING utf8mb4)` avant tout `COLLATE` ; le prouver sur une `CREATE TEMPORARY TABLE … CHARACTER SET utf8mb3` (`PropelPageListRowsTest::testTheAuthorsAreReadFromATableOfAccountsKeptInUtf8mb3`).
- Un cas de contrat avec une seule page ou une seule langue ne prouve ni un tri, ni un filtre, ni un regroupement : au moins deux pages et deux langues, écrites dans l'ordre inverse de celui attendu, pour que le mauvais résultat diffère du bon.

## Stockage (étape 4)

Une unité de travail par hôte : `Storage/Transactions` du cœur (`run()`, `afterCommit()` pour purge, journal, fichier), sur `PropelTransactionBoundary` (Thelia) ou `DbalTransactionBoundary` (Symfony) ; un dépôt par agrégat, interface dans `src/`, objets `final readonly`, gestes nommés ; adaptateur Thelia `Propel*` à la racine (seul fichier qui nomme les modèles de l'agrégat), adaptateur Symfony `Dbal*` dans `src/Symfony/`, tables de `TheliaMain.sql` déclarées par `Symfony/Storage/StorageTableListener` avec `CmsTables` (options, TIMESTAMP) ; dates par `StoredTime` (horloge du cœur, fuseau PHP, jamais `NOW()`) ; textes par locale sans repli ; `demo/tests/Storage/StorageSchemaTest` compare chaque table à `TheliaMain.sql` (ajouter les tables du lot à `COMPARED`) ; décisions du 2026-11-22 dans « Decided » du plan

## Pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- CI sous MySQL 8 : une table `TEMPORARY` ne s'ouvre qu'une fois par requête (1137 « Can't reopen table »), MariaDB l'accepte ; une expression récursive relit `lang` à chaque usage → Parade : Un cas qui doit remplacer une table du core la convertit pour de bon, hors transaction, et la remet (`PropelPageReportRowsLangTableTest`) ; jamais de `TEMPORARY` pour une table lue plusieurs fois
- Une date posée par le code avant `save()` (`published_at`) et `updated_at` posé ensuite par le timestampable de Propel : une seconde qui tourne entre les deux date la modification après la publication (page vue « modifiée depuis la publication », test rouge au hasard en CI) → Parade : Poser les deux colonnes au même instant (`Clock::get()->now()`) ; le prouver par `ClockSensitiveTrait::mockTime()` à un instant fixe (`PageStatusSqlTest::testAPageJustPublishedIsNotModifiedSincePublication`)
- `fetchColumn()` sur une requête préparée par la connexion Propel (`Propel::getConnection()->prepare()`) rend `null`, pas `false`, quand il n'y a aucune ligne : une boucle `while (false !== $id = $statement->fetchColumn())` tourne une fois de trop avec un id nul → Parade : Tester l'id lu (`0 < (int) $statement->fetchColumn()`) ; `Tests/Browser/sample-site/seed.php`
- La version d'un brouillon lue sur le modèle Propel peut être celle du début de la requête (pool d'instances) ; et une course entre lecture et écriture ne se montre pas dans un seul processus → Parade : Comparer sous verrou en SQL (`DraftLock::claim()`, `SELECT … FOR UPDATE`) ; prouver une course par deux processus (`DraftRaceTest`, modèle de `SenderBurstTest`)
