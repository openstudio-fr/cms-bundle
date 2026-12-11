---
paths:
  - "src/**/*Listener.php"
  - "src/**/*Subscriber.php"
  - "thelia-module/**/*Listener.php"
  - "thelia-module/**/*Subscriber.php"
  - "src/Security/**"
  - "src/Symfony/Security/**"
  - "demo/tests/Http/**"
---

# Écouteurs d'événements et accès administrateur : pièges

Déplacés des tableaux de pièges de `.claude/CLAUDE.md`.

- Sur Thelia, `Thelia\Action\HttpException` (priorité 128 sur `kernel.exception`) rend toute exception HTTP en texte : un écouteur du cœur placé plus bas ne voit jamais la sienne (un script reçoit du HTML au lieu de son JSON) → Parade : Priorité au-dessus de 128 (`ForgedWriteResponder`, 130) ; lister l'ordre par `php Thelia debug:event-dispatcher kernel.exception --env=test`
- Un écouteur d'événement (`#[AsEventListener]`) déplacé de l'adaptateur Thelia vers `src/` est chargé par `CoreServices` et devient actif dans l'hôte Symfony, sans route ni service propres à Thelia : `MaintenanceListener` rend un site fermé en 500, `ContentSecurityPolicyListener` demandant la route `cms.csp_report` que seul Thelia déclare → Parade : Lister les écouteurs de chaque lot de déplacement et dire ce qu'ils font dans la démo ; un test démo prouve qu'une réponse ordinaire est inchangée (`demo/tests/Http/MovedListenersTest`)
- `AdministratorAccess::isSignedIn()` ne dit pas la même chose sur les deux hôtes : un administrateur sur Thelia, tout utilisateur du pare-feu sur Symfony (un compte client de l'hôte compris) ; et sur Symfony le jeton n'existe qu'après le pare-feu (`kernel.request` priorité 8) → Parade : « Un administrateur du CMS » = `isSignedIn()` ET le droit `View` sur au moins une ressource de `CmsResources::all()` (`MaintenanceListener`) ; un écouteur qui doit savoir qui est connecté sur Symfony passe sous la priorité 8
