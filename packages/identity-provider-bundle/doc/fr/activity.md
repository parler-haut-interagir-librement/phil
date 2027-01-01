<!-- phil-dev source-sha256=78e7f206fb33f50f136f5ffa439e49e2c8d3b6723fab57201fac7dff722a228c -->
# Activité récente

La page `/account/activity` montre à un compte ce qu'il a traversé ces derniers temps, pour que son titulaire repère
ce qu'il n'a pas fait : les connexions et les tentatives échouées, les appareils et méthodes qui peuvent s'y connecter,
et les changements qu'un intrus ferait en premier. Elle lit les événements que le paquet écrit déjà dans la piste
d'audit ; elle n'enregistre rien de son côté.

## Ce que la page montre

Les événements du compte sur les `activity.days` derniers jours, le plus récent d'abord, au plus `activity.limit`,
chacun avec son groupe, sa date et l'appareil de sa session ; la session courante est marquée. Un lien mène à la page
du compte et, avec le module `sessions`, aux appareils et sessions, pour changer le mot de passe et fermer les autres
sessions.

La page dit où et quand le compte sert, ce qui vaut autant pour quelqu'un devant un ordinateur laissé sans surveillance
que pour son titulaire : elle demande une preuve récente, comme les actions sensibles ([step-up.md](step-up.md)). Passé
`step_up.lifetime` secondes depuis la dernière preuve, elle envoie la personne à `/reauthenticate`, puis la ramène.

| Groupe | Événements |
|---|---|
| Connexion (`sign_in`) | `identity.session.opened`, `identity.session.closed`, `identity.sign_in.failed`, `identity.account.locked`, `identity.sign_in.risky`, `identity.recovery_codes.used`, `identity.second_factor.failed`, `identity.second_factor.locked`, `identity.login_link.sent`, `identity.oidc.token_reuse` |
| Appareil ou méthode (`device`) | `identity.passkey.added`, `identity.passkey.removed`, `identity.totp.enabled`, `identity.totp.disabled`, `identity.phone.verified`, `identity.phone.removed`, `identity.external.linked`, `identity.external.unlinked` |
| Changement sensible (`change`) | `identity.account.registered`, `identity.account.registration_for_known_email`, `identity.account.email_change_requested`, `identity.account.email_changed`, `identity.account.renamed`, `identity.account.state_changed`, `identity.account.unproven_methods_removed`, `identity.address.set`, `identity.address.removed`, `identity.links.revoked`, `identity.password.changed`, `identity.password.reset_requested`, `identity.password.reset`, `identity.recovery_codes.generated`, `identity.consent.granted`, `identity.consent.withdrawn` |

La page laisse de côté les événements sans compte (clients inscrits, clés renouvelées), ceux de routine du
fournisseur (jetons émis à chaque rafraîchissement, jetons révoqués par un client), ceux qui découlent d'un autre
montré (une adresse vérifiée après avoir été posée) et l'effacement du compte. `IdentityEventType::activityKind()` dit
où va chaque événement ; `null` pour un événement laissé de côté.

L'appareil d'un événement vient de l'identifiant de session que l'événement a enregistré : l'appareil de cette session
tant qu'elle est ouverte et, une fois fermée, l'appareil que `identity.session.opened` a enregistré — le nom grossier
de la page des sessions, comme « Firefox on Linux », une famille de navigateur et une famille de système, jamais une
version, une adresse ni l'agent utilisateur lui-même. Un événement d'une session ouverte avant la période que lit la
page, et fermée depuis, s'affiche sans lui.

Les identifiants d'un événement — la session, son appareil, le fournisseur d'un compte lié, le client d'un
consentement — sont lus par le `PayloadReader` de l'application pour `phil/audit-bundle`, l'inverse de son
sérialiseur. Sans lui, `JsonPayloadReader` lit une charge écrite en objet JSON, l'encodage qu'écrivent la plupart des
sérialiseurs canoniques : ses champs scalaires par nom, ses valeurs imbriquées laissées de côté, et rien d'une charge
dans un autre encodage, imbriquée sur plus de deux niveaux ou de plus de 4096 octets. Un événement dont le lecteur ne
peut lire la charge s'affiche avec sa nature et sa date seulement.

## Où elle lit

Avec `activity.log: auto`, la valeur par défaut, la page est active quand les événements sont écrits dans
`phil/audit-bundle` : `audit` à `auto`, et ce bundle enregistré, avant ou après celui-ci, avec son `serializer` réglé :
sans sérialiseur, il n'a pas de piste, rien n'est enregistré et la page reste éteinte, ce que dit le journal du
compilateur du conteneur. `AuditBundleActivityLog` lit alors les lignes du segment `identity` dont l'acteur est le compte, par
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
