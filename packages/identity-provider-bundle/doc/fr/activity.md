<!-- phil-dev source-sha256=d6df3c579ebbcf3a5621eb6aa7a150ca54e236446bfce73c23a66984d8480caf -->
# Activité récente

La page `/account/activity` montre à un compte ce qu'il a traversé ces derniers temps, pour que son titulaire repère
ce qu'il n'a pas fait : les connexions et les tentatives échouées, les appareils et méthodes qui peuvent s'y connecter,
et les changements qu'un intrus ferait en premier. Elle lit les événements que le paquet écrit déjà dans la piste
d'audit ; elle n'enregistre rien de son côté.

## Ce que la page montre

Les événements du compte sur les `activity.days` derniers jours, le plus récent d'abord, au plus `activity.limit`,
chacun avec son groupe, sa date et, quand sa session est encore ouverte, l'appareil de cette session ; la session
courante est marquée. Un lien mène à la page du compte et, avec le module `sessions`, aux appareils et sessions, pour
changer le mot de passe et fermer les autres sessions.

| Groupe | Événements |
|---|---|
| Connexion (`sign_in`) | `identity.session.opened`, `identity.session.closed`, `identity.sign_in.failed`, `identity.account.locked`, `identity.sign_in.risky`, `identity.recovery_codes.used`, `identity.login_link.sent`, `identity.oidc.token_reuse` |
| Appareil ou méthode (`device`) | `identity.passkey.added`, `identity.passkey.removed`, `identity.totp.enabled`, `identity.totp.disabled`, `identity.phone.verified`, `identity.phone.removed`, `identity.external.linked`, `identity.external.unlinked` |
| Changement sensible (`change`) | `identity.account.registered`, `identity.account.registration_for_known_email`, `identity.account.email_change_requested`, `identity.account.email_changed`, `identity.account.state_changed`, `identity.address.set`, `identity.address.removed`, `identity.links.revoked`, `identity.password.changed`, `identity.password.reset_requested`, `identity.password.reset`, `identity.recovery_codes.generated`, `identity.consent.granted`, `identity.consent.withdrawn` |

La page laisse de côté les événements sans compte (clients inscrits, clés renouvelées), ceux de routine du
fournisseur (jetons émis à chaque rafraîchissement, jetons révoqués par un client), ceux qui découlent d'un autre
montré (une adresse vérifiée après avoir été posée) et l'effacement du compte. `IdentityEventType::activityKind()` dit
où va chaque événement ; `null` pour un événement laissé de côté.

L'appareil d'un événement vient des sessions ouvertes du compte, par l'identifiant de session que l'événement a
enregistré : la piste ne garde que des identifiants, jamais l'appareil lui-même, si bien qu'un événement d'une session
fermée depuis s'affiche sans lui. Les identifiants d'un événement — la session, le fournisseur d'un compte lié, le
client d'un consentement — ne sont lus que si l'application donne à `phil/audit-bundle` un `PayloadReader`, l'inverse
de son sérialiseur ; sans lui, chaque événement montre seulement sa nature et sa date.

## Où elle lit

Avec `activity.log: auto`, la valeur par défaut, la page est active quand les événements sont écrits dans
`phil/audit-bundle` : `audit` à `auto`, et `AuditTrail` et `AuditLog` de ce paquet inscrits avant le chargement de
celui-ci. `AuditBundleActivityLog` lit alors les lignes du segment `identity` dont l'acteur est le compte, par
`AuditLog`, qui tient chaque lecture au locataire courant.

```yaml
phil_identity_provider:
    activity:
        log: auto     # or none, or the id of an ActivityLog
        days: 90      # how far back, 1 to 3660
        limit: 50     # the most events shown, 1 to 500
```

`activity.log: none` désactive la page : ni route, ni lien depuis la page du compte. Une application qui écrit sa
propre piste par un `AuditRecorder` la relit par `Application\Contract\ActivityLog` et nomme ce service dans
`activity.log`. Sans journal à lire, le module `activity` reste inactif, quelle que soit la configuration des autres.

`RecentActivity` lit le journal à la demande, le plus récent d'abord, et s'arrête dès qu'il tient `activity.limit`
événements ou en a lu 5000 : un compte dont les jetons sont souvent rafraîchis coûte une lecture bornée.

## La suite

Les événements de Symfony Security — une connexion par n'importe quel authentificateur, un changement d'utilisateur —
compléteront la page quand `phil/audit-bundle` les enregistrera lui-même.
