---
paths:
  - "**/Propel*Rows.php"
  - "**/Propel*Ledger.php"
  - "src/Symfony/**/Dbal*.php"
  - "Tests/Contract/**/*.php"
  - "Tests/Support/InMemory*.php"
---

# Ports de stockage (étape 4) : pièges des adaptateurs et des contrats

- Une lecture qui passe à côté du modèle Propel (`->select([...])`, SQL brut) passe aussi à côté de son garde `&#N;` : une colonne d'un modèle gardé (`EncodesSupplementaryCharacters`) se relit par `SupplementaryCharacters::fromNumericReferences()`, sinon la liste ou l'export montre `&#128512;` là où la fiche montre l'emoji (`PropelSubmissionRows::dataOf()`, `PropelSubmissionRowsTest`).
- La connexion de la base de test de l'hôte Thelia porte les caractères sur quatre octets : retirer le garde d'un modèle ne fait rougir aucun cas (mutation équivalente). Un cas qui prouve le décodage écrit la ligne telle qu'un site la stocke (`UPDATE … SET data = '…&#128512;…'`), puis relit par le port.
- Comparer les textes d'un contrat par `assertSame`, jamais `assertEquals` : ce dernier lit `null` comme `''`, et la mutation « un texte nul relu vide » reste verte.
- Sur Propel, une clé étrangère refuse avec le même SQLSTATE 23000 qu'un index unique : avant de lever l'exception « code déjà pris », relire le code en base (`PropelComponentRows::add()`), sinon une marque refusée par la clé passe pour un doublon.
- Un cas que seul le schéma tient sur Thelia (index unique, clé, longueur de colonne) se voit rouge en sabotant la base `test` (`DROP INDEX`, `ALTER TABLE`), remise ensuite à l'identique : `SHOW CREATE TABLE` avant et après, seul `AUTO_INCREMENT` peut différer.
