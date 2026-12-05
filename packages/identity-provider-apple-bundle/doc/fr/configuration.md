<!-- phil-dev source-sha256=40222d27e61e43960a3369e4e69396a46854f32bfc92eea9a611781469b5b29b -->
# Configuration

Chaque option de `phil_identity_provider_apple`, avec sa valeur par défaut.

```yaml
phil_identity_provider_apple:
    # Registers the bundle's services.
    enabled: true
    # The Services ID of the web sign-in at Apple, its client ID. Required.
    services_id: '%env(APPLE_SERVICES_ID)%'
    # The ID of the team at Apple, ten characters. Required.
    team_id: '%env(APPLE_TEAM_ID)%'
    # The ID of the key that signs the client secret, ten characters. Required.
    key_id: '%env(APPLE_KEY_ID)%'
    # The PEM of the team key (.p8), from Symfony secrets; never the key itself.
    team_key: '%env(APPLE_TEAM_KEY)%'
    # The service of a TeamKeyInterface that signs in a KMS or an HSM, in place of team_key.
    team_key_service: null
    # The scopes asked for, among "name" and "email".
    scopes: [name, email]
    # The seconds Apple's clock may differ from the application's, 0 to 300.
    clock_skew: 60
    # The seconds a sign-in waits for Apple to send the person back, 60 to 3600.
    attempt_lifetime: 600
    # The cache pool, shared by the servers, of Apple's discovery document and keys, of the sign-ins waiting and of the
    # notifications received.
    cache_pool: cache.app
    # The HTTP client Apple is called with, wrapped by phil/safe-http; its own by default.
    http_client: null
    # The PSR-20 clock of the time checks.
    clock: clock
    notifications:
        # Whether the endpoint receives Apple's server-to-server notifications.
        enabled: false
        # The identifiers a notification may be meant for, required when the receiver is on: the primary App ID the
        # Services ID is grouped under.
        audiences: []
        # The seconds a notification may be old, 60 to 2592000; its identifier is kept as long.
        max_age: 86400
        # Whether "consent-revoked" also unlinks the Apple ID from its account.
        unlink_on_consent_revoked: false
        # Whether "account-deleted" also unlinks the Apple ID from its account.
        unlink_on_account_deleted: true
        # The lock factory, on a store shared by the servers, that makes the reservation of a notification atomic.
        lock_factory: lock.factory
```

## La clé de l'équipe

Exactement une option parmi `team_key` et `team_key_service` est donnée. `team_key` est fait pour valoir
`%env(APPLE_TEAM_KEY)%`, lu dans les secrets de Symfony quand un secret client est signé : une valeur qui contient
`PRIVATE KEY` — une clé collée dans la configuration — est refusée à la compilation du conteneur, pour que la clé
n'aboutisse jamais dans un fichier versionné ni dans le conteneur compilé. `team_key_service` nomme un service qui
implémente `TeamKeyInterface` ; voir les [points d'extension](extension-points.md).

## Les portées

`name` et `email` sont les seules portées qu'Apple offre à la connexion web. Sans `email`, l'identité ne porte aucune
adresse, et le bundle ne peut ni trouver un compte par elle ni en créer un avec elle. Sans `name`, le champ `user` de
la première réponse d'Apple n'est pas lu.

## Le pool de cache

Le pool doit être partagé par les serveurs : une connexion commencée sur l'un peut recevoir sa réponse sur un autre, et
les clés d'Apple comme les notifications reçues doivent être connues de tous. `cache.app` sur un Redis ou une base de
données suffit ; un pool propre à chaque serveur, comme APCu, casse la connexion derrière un répartiteur de charge.

## Les audiences des notifications

Une notification nomme dans son `aud` l'identifiant auquel elle est destinée. Apple n'inscrit le point d'entrée des
notifications que sur l'App ID principal, et sa documentation montre un identifiant de bundle dans l'`aud`
(`com.mytest.app`), jamais un Services ID : nommez l'App ID principal sous lequel le Services ID est groupé, et le
Services ID à côté si vous le voulez — Apple n'en dit rien, et il ne nuit pas. La liste est exigée quand le récepteur
est activé : une supposition qui tomberait à côté refuserait toutes les notifications, effacements de compte compris,
et laisserait les sessions ouvertes.
