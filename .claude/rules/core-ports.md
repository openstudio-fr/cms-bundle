---
paths:
  - "src/**/*.php"
  - "thelia-module/**/*.php"
  - "Tests/Contract/Security/**"
  - "Tests/Contract/Address/**"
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

## Pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- Le jeton CSRF de Symfony change de valeur à chaque `getToken()` (masque anti-BREACH), chaque valeur restant valide : un test qui compare deux jetons remis échoue → Parade : Vérifier qu'un jeton remis plus tôt écrit toujours (`AdministratorAccessContract::testATokenHandedEarlierInTheSessionStaysGenuine`)
- `RewritingUrl::preInsert()` du core réécrit toute adresse neuve (accents translittérés, caractères hors `[a-z0-9-./]` retirés, minuscules) et préfixe l'id de l'objet en cas de collision : l'adresse stockée n'est pas celle écrite → Parade : `TheliaPageAddresses::write()` remet la ligne sur les octets donnés ; un test d'adresse compare ce que `current()` relit (`TheliaPageAddressesTest`)
- Un droit déclaré dans `CmsResources::splitFrom()` reçoit à la montée tout le masque d'accès du droit d'origine : contrôlé sur VIEW, il est accordé à chaque profil qui ne faisait que lire l'origine → Parade : Contrôler un droit dérivé sur l'accès que l'origine exigeait pour ce geste (UPDATE pour publier) ; le prouver par un profil qui n'a que VIEW sur l'origine (`PagePublishRightTest::testTheRightToPublishOnViewOnlyPublishesNothing`)
