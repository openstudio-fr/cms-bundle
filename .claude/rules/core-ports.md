---
paths:
  - "src/**/*.php"
  - "thelia-module/**/*.php"
---

# Ports du cœur (étape 2) : réglages, langues, adresses, purges

Règles déplacées du tableau « Chantier OpenStudioCMS » de `.claude/CLAUDE.md`.

## Ports (étape 2)

Interface du cœur dans `src/` ; adaptateur Thelia sous `thelia-module/` (`Security/TheliaAdministratorAccess.php`, `Settings/ModuleConfigSettingStore.php`, `Locale/TheliaLanguages.php`, `Address/TheliaPageAddresses.php`), aliasé dans `TheliaCMS::configureServices()` ; adaptateur Symfony dans `src/Symfony/` (`OpenStudio\CmsBundle\Symfony\`), chargé par `SymfonyServices::configure()` après `CoreServices` (qui l'exclut), stockage en tables DBAL (`cms_administrator`, `cms_setting`, `cms_address`), valeurs du site par `SiteConfiguration`

## Réglages

Lus par `SettingStore` (réglages du produit, chaînes) et `HostValues` (nom, expéditeur, adresse du site, limite des formulaires) ; jamais `TheliaCMS::getConfigValue()` ni `ConfigQuery` dans un fichier neuf ; défaut, conversion et bornes dans la classe qui lit (`CmsSettings`)

## Langues

Lues par `Locale/Languages` (clé : la locale) ; jamais `Lang`, `LangQuery` ni `LangService` dans un fichier neuf hors écran ; les écrans gardent `edit_language_id` et le `Lang` de `EditLanguage` jusqu'à l'étape 6 ; un seeder joué à l'activation (sans conteneur) lit encore `LangQuery`

## Adresses

Lues et écrites par `Address/PageAddresses` (page + locale ; jamais `RewritingUrlQuery`, `getRewrittenUrl()`, `setRewrittenUrl()` ni `CoreUrls::instance()->retrieve()` pour une page dans un fichier neuf) ; URL absolue par `Address/PageUrls`, lien public par `Address/PublicPageUrls` (accueil sur la racine de sa langue là où `homeIsOnRoot()` le dit : la racine sert la langue ou la langue a son domaine, sinon à sa propre adresse) ; une adresse est en minuscules, sans `/` initial, 255 octets au plus, comparée octet par octet (`AddressForm`) ; les règles de construction restent dans `CmsUrlService`

## Purges

Une donnée gardée un temps puis effacée passe par `Maintenance/MaintenancePurge` (`purgeDue(dryRun)`, le mode essai ne change rien) ; Thelia : l'écouteur de `MAINTENANCE_PURGE` écrit `->line()` du rapport ; Symfony : `openstudio_cms:maintenance:purge` ; la corbeille des pages est une purge du cœur (`Page/TrashPurger`, commande `thelia_cms:pages:purge-trash` gardée), l'écouteur `TrashPurgeListener` reste à Thelia ; le bouton d'édition du site est au cœur (`Front/EditButtonPlaceWriter`) sur le port `Front/EditButtonLinks` (langue et élément du catalogue : Thelia `TheliaEditButtonLinks`, Symfony `SymfonyEditButtonLinks`)
