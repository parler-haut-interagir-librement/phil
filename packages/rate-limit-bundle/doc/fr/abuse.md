<!-- phil-dev source-sha256=39bdf0df7b11a37bb18bdca9d5b93810b89b35b9da54b97e4084dee1dae475df -->
# Abus

Chaque paquet qui arrête un client tient son propre journal : un 429 ici, un verdict de robot là, une vérification
anti-spam ratée ailleurs. Le canal d'abus commun les rassemble, pour qu'un exploitant voie une attaque à un seul endroit
et qu'une alerte écoute un seul canal.

## Ce qui s'y signale

| Type | Signalé par | Détails |
|---|---|---|
| `rate_limit.refused` | Un limiteur du bundle a refusé une requête ou une soumission | `limiter`, `form` |
| `rate_limit.banned` | Le bannissement progressif a banni une clé | `limiter`, `seconds` |
| `rate_limit.ban_refused` | Une requête d'une clé bannie a été refusée avant le pare-feu | `limiter`, `retry_after` |
| `bot_detection.robot_verdict` | Le `VerdictHandler` de phil/bot-detection-bundle, à qui le rapporteur est donné, a traité un verdict de robot | aucun, ni client ni route |
| `spam_protection.refused` | phil/spam-protection-bundle a refusé une soumission de formulaire | `scope`, `signals`, `score` |
| `standard_webhooks.too_large` | phil/standard-webhooks-bundle a refusé une livraison plus grande que sa limite | aucun |
| `standard_webhooks.malformed` | phil/standard-webhooks-bundle a refusé une livraison mal formée | aucun |
| `standard_webhooks.rejected` | phil/standard-webhooks-bundle a refusé une livraison qu'il n'a pas pu vérifier | `reason` |
| `identity_provider.sign_in_failed` | phil/identity-provider-bundle a compté une connexion ratée à un compte connu | `failures` |
| `identity_provider.account_locked` | phil/identity-provider-bundle a verrouillé un compte après ses connexions ratées | aucun |
| `identity_provider.token_reuse` | phil/identity-provider-bundle a vu un jeton de rafraîchissement servir deux fois | aucun |
| `identity_provider.login_throttled` | Le `login_throttling` d'un pare-feu a refusé une connexion | `firewall` |
| `identity_provider.registration_limited` | phil/identity-provider-bundle a refusé une inscription par ses limites | aucun |

Un limiteur en observation et un limiteur de pénalité en observation ne signalent rien : ils ne refusent rien.

## Ce que contient un signalement

Chaque signalement est distribué comme `Phil\RateLimitBundle\Application\Event\AbuseDetected` et journalisé comme un
avertissement, `Abuse detected: {kind}.`, sur le canal `abuse` de Monolog, avec :

- `kind`, comme ci-dessus ;
- `client`, le réseau de l'adresse du client — `203.0.113.0` pour `203.0.113.7`, `2001:db8:1::` pour une adresse IPv6 —
  avec phil/ip-anonymizer, et `null` sans lui : l'adresse elle-même n'est jamais gardée ;
- `route`, le nom de la route de la requête ;
- les détails du type, jamais une donnée personnelle.

L'adresse est celle que donne `Request::getClientIp()` : derrière un proxy, elle dépend de `framework.trusted_proxies`.

## Une ligne par fenêtre

L'événement est distribué pour chaque signalement. Le journal garde une ligne par type, client et route à chaque
`window`, une minute par défaut : un client qui inonde une route fait une ligne par minute, et une alerte derrière le
canal se déclenche une fois. Les signalements journalisés récemment vivent dans le pool de cache du bundle, ou
`abuse.cache_pool` ; sans pool, chaque signalement est journalisé. Il l'est aussi tant que le pool lève une exception :
un signalement qui ne peut être lu ni gardé ne change jamais la réponse au visiteur. Le pool n'a pas à être partagé par
les serveurs : un pool local journalise un signalement une fois par serveur.

```yaml
phil_rate_limit:
    abuse: { window: '5 minutes', ipv4_prefix: 24, ipv6_prefix: 48 }
```

`abuse: false` éteint le canal.

## Une alerte sur le canal

Le canal est un canal Monolog comme un autre. Un gestionnaire qui envoie les avertissements d'`abuse` dans un salon de
discussion n'a besoin d'aucune déduplication à lui :

```yaml
# config/packages/monolog.yaml
monolog:
    handlers:
        abuse:
            type: slack_webhook
            webhook_url: '%env(SLACK_ABUSE_WEBHOOK)%'
            channels: [abuse]
            level: warning
```

## Signaler depuis un autre paquet

`Phil\RateLimitBundle\Application\AbuseReporter` est un service. Un paquet ou l'application signale un abus avec son
type, la requête quand il y en a une, et ses détails :

```php
$reporter->report('spam_protection.honeypot', $request, ['scope' => 'contact']);
```

Le type s'écrit `<paquet>.<quoi>`, en minuscules. Un signalement fait sans requête n'a ni client ni route.
