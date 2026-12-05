<!-- phil-dev source-sha256=43f1969840d23041e6f97baa8de57d93bed2ae3e89f7d891f0ddd2bbe24820e4 -->
# Configuration

Chaque option de `phil_identity_provider_google`, avec sa valeur par défaut.

```yaml
phil_identity_provider_google:
    enabled: true
    client_id: ~                    # required
    client_secret: ~                # required
    hosted_domains: []
    profile: false
    prompt: select_account
    clock_skew: 60
    attempt_lifetime: 600
    cache_pool: cache.app
    http_client: ~
    clock: clock
    risc:
        enabled: false
        audiences: []
        max_age: 604800
        hold_hijacked: true
        holds_pool: ~
        lock_factory: lock.factory
```

| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `client_id` | obligatoire | L'identifiant client de l'application chez Google, tel que `1234-abc.apps.googleusercontent.com`. |
| `client_secret` | obligatoire | Son secret client, lu dans les secrets de Symfony : `'%env(GOOGLE_CLIENT_SECRET)%'`. Il est envoyé au point de terminaison des jetons de Google par HTTP Basic, et nulle part ailleurs. |
| `hosted_domains` | `[]` | Les domaines Google Workspace acceptés, en minuscules. Vide, tout compte Google se connecte, comptes grand public compris. Avec des domaines, un compte dont la revendication `hd` n'est pas l'un d'eux est refusé ; le paramètre `hd` de la requête d'autorisation est le domaine, ou `*` pour plusieurs, ce qui ne fait que restreindre le sélecteur de comptes de Google. |
| `profile` | `false` | Si le nom de la personne est demandé, avec la portée `profile`, et remis au bundle. Par défaut, seule l'adresse est demandée. |
| `prompt` | `select_account` | Le `prompt` envoyé à Google : `none`, `consent`, `select_account`, ou `default` pour n'en envoyer aucun. |
| `clock_skew` | `60` | Les secondes dont l'horloge de Google peut différer de celle de l'application, de 0 à 300, pour les heures du jeton d'identité. |
| `attempt_lifetime` | `600` | Les secondes pendant lesquelles une connexion attend que Google renvoie la personne, de 60 à 3600. |
| `cache_pool` | `cache.app` | Le bassin de cache des documents de découverte et des clés de Google, et des identifiants des événements de sécurité reçus. |
| `http_client` | aucun | Le client HTTP avec lequel Google est appelé ; phil/safe-http l'enveloppe. Celui de phil/safe-http par défaut. |
| `clock` | `clock` | L'horloge PSR-20 des vérifications de temps. |
| `risc.enabled` | `false` | Si le point de terminaison reçoit les événements de sécurité de Google ; sinon il répond 404. |
| `risc.audiences` | `[]` | Les identifiants client auxquels les événements peuvent être destinés ; l'identifiant client par défaut. |
| `risc.max_age` | `604800` | Les secondes que peut avoir un jeton d'événement de sécurité, de 60 à 30 jours ; son identifiant est gardé aussi longtemps pour refuser un rejeu. |
| `risc.hold_hijacked` | `true` | Si un compte Google désactivé parce qu'il a été détourné ne peut pas se connecter tant que Google ne l'a pas réactivé. |
| `risc.holds_pool` | le bassin de cache | Le bassin PSR-6 des comptes retenus. Il doit conserver ce qu'on lui confie : voir [Cross-Account Protection](risc.md#held-accounts). |
| `risc.lock_factory` | `lock.factory` | La fabrique de verrous qui rend atomique la réservation d'un jeton. Son magasin, comme le bassin de cache, doit être partagé par les serveurs de l'application : voir [Cross-Account Protection](risc.md#ce-que-vérifie-le-point-de-terminaison). |

## Ce qui est mis en cache

| Entrée | Durée de vie |
|---|---|
| Le document de découverte de Google | 24 heures |
| Le document de configuration de la Cross-Account Protection | 24 heures |
| Les clés de Google | Aussi longtemps que le `Cache-Control` de Google le dit, 30 jours au plus, une heure quand il ne dit rien ; relues quand un jeton nomme une clé que le cache ne contient pas, au plus une fois par minute |
| La dernière copie des clés de Google | 24 heures après la fin de leur fraîcheur : servie quand Google ne peut pas être lu, voir [plus bas](#quand-google-ne-peut-pas-être-lu) |
| La dernière copie de chaque document de découverte | 24 heures après la fin de sa fraîcheur : servie quand Google ne peut pas être lu, voir [plus bas](#quand-google-ne-peut-pas-être-lu) |
| L'identifiant d'un jeton d'événement de sécurité reçu | `risc.max_age` |
| Un compte retenu | Jusqu'à ce que Google le réactive |

## Quand Google ne peut pas être lu

Les clés de Google sont gardées deux fois : une fois aussi longtemps que Google les dit fraîches, et une fois de plus
comme dernière copie. Quand il faut relire les clés et que Google ne peut pas l'être — une panne, une coupure du
réseau, une réponse qui n'est pas un jeu de clés —, la dernière copie est servie à leur place, pendant au plus
24 heures après la fin de leur fraîcheur, jamais au-delà. Une copie servie est mise en cache une minute au plus, pour
que Google soit réessayé une fois la minute, et la relecture pour une clé que la copie ne contient pas attend aussi
cette minute. Chaque fois, un avertissement est journalisé et `SigningKeysServedStale` est envoyé (voir les
[points d'extension](extension-points.md#quand-les-clés-de-google-sont-servies-périmées)). Cela vaut pour les
clés de la connexion comme pour celles des événements de sécurité, `StaleSigningKeys` enveloppant le bassin de cache
des deux vérificateurs.

Une clé que Google a mise en service pendant la panne n'est pas dans la copie : les jetons qu'elle signe sont refusés
jusqu'à ce que Google réponde de nouveau, comme avant. Passé les 24 heures, une connexion échoue et le point de
terminaison des événements de sécurité répond `503`, comme quand aucune copie n'a été gardée.

Le document de découverte de Google, et le document de configuration de la Cross-Account Protection, sont gardés de la
même façon par `StaleDiscoveryDocument`, qui enveloppe le bassin de cache des deux `OidcDiscovery` de Symfony : sans
lui, la copie des clés ne servirait à rien une fois que le document qui nomme leur adresse ne pourrait plus être relu.
Un document est gardé une fois qu'`OidcDiscovery` l'a vérifié — son émetteur, ses points de terminaison en HTTPS — et
enregistré ; quand il faut le relire et que Google ne peut pas l'être — une panne, une coupure du réseau, un document
qu'`OidcDiscovery` refuse —, la dernière copie est servie pendant au plus 24 heures après la fin de son jour de
fraîcheur, mise en cache une minute à la fois, et `OidcDiscovery` vérifie de nouveau son émetteur en la lisant. Chaque
fois, un avertissement est journalisé et `DiscoveryDocumentServedStale` est envoyé (voir les
[points d'extension](extension-points.md#quand-un-document-de-découverte-est-servi-périmé)).

