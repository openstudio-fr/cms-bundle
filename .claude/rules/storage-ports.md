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
