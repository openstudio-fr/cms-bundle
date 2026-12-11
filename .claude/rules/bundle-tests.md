---
paths:
  - "Tests/**"
  - "thelia-module/Tests/**"
  - ".gitattributes"
---

# Tests du bundle seul (8C2) : espaces de noms, archive, clone

Règles déplacées du tableau « Chantier OpenStudioCMS » de `.claude/CLAUDE.md`.

## Tests du bundle seul (8C2)

`Tests/` sous `OpenStudio\CmsBundle\Tests\` : `Contract` et `Support` dans l'`autoload` (livrés dans l'archive, `.gitattributes`), le reste (`Unit`, `PHPStan`, `Fixtures`) en `autoload-dev` et hors archive ; aucun fichier de `Tests/` ne nomme `Thelia`, `TheliaLibrary`, `Propel` ni `TheliaCMS\` (hors données de règle PHPStan) : ce qui en a besoin est dans `thelia-module/Tests/` sous `TheliaCMS\Tests\` (`Support`, `Unit`, `Integration`) ; la référence du schéma `Tests/Fixtures/storage/TheliaMain.sql` se recopie depuis `thelia-module/Config/TheliaMain.sql` (`SchemaReferenceTest` du module les tient égales) ; `CoreNamesNoHostClassRule` exempte `OpenStudio\CmsBundle\Tests\` ; un test du module qui lit un fichier exclu de l'archive (`Tests/Fixtures`, `docs`…) le lit dans le clone (`thelia-module/Tests/Support/RepositoryFiles`), pas par `BundleFiles` (dossier du paquet installé : vu rouge sur une installation depuis Packagist) ; un test du module qui lit le clone se saute hors du clone (`RepositoryFiles::available()`), et `SchemaReferenceTest` est au bundle (`Tests/Unit/Tools/`)
