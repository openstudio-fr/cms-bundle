---
paths:
  - "thelia-module/Config/update/**"
  - "thelia-module/Config/TheliaMain.sql"
  - "thelia-module/Config/schema.xml"
  - "thelia-module/Config/module.xml"
---

# Migrations SQL du module : pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- Colonne du core en utf8mb3 sur une base venue de Thelia 2 (`module_config_i18n.value`) : `COLLATE utf8mb4_bin` refusé (1253), et la version déjà enregistrée si un `ALTER` du même passage a commité → Parade : `CONVERT(col USING utf8mb4) COLLATE utf8mb4_bin` ; tester sur la colonne en utf8mb3 (`EffortFromCoreMigrationTest::valueColumnIn()`) ; rattrapage par une nouvelle version (`2.42.1.sql`)
- Une autre session publie une version pendant qu'une branche prépare sa migration : un `Config/update/<version>.sql` au numéro d'une version déjà taguée n'est jamais joué sur les sites qui l'ont (2.36.0 publiée sans SQL pendant la marche M, migration renommée en 2.37.0) → Parade : Avant de pousser une migration, et à chaque fusion de `main` dans la branche : `git ls-remote --tags origin <version>` ; une version taguée : renommer le fichier, son en-tête et ses mentions (CHANGELOG, plan) au numéro suivant
