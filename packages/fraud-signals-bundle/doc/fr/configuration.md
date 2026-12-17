<!-- phil-dev source-sha256=4a77c7adf77b673b5522718e5b810fc5e0cf58eba4fc8b4d3614a689883a430a -->
# Configuration

La configuration du bundle se trouve sous `phil_fraud_signals` :

```yaml
# config/packages/phil_fraud_signals.yaml
phil_fraud_signals:
    secret: '%env(FRAUD_SIGNALS_SECRET)%'
    policy:
        review: 30
        hold: 70
        observe: false
        observing: [ip.tor]
    store: cache
    cache_pool: cache.fraud_signals
    lock_factory: lock.factory
    lists_directory: '%kernel.project_dir%/var/fraud-signals'
    signals:
        country_mismatches:
            - { first: billing, second: shipping, weight: 25 }
            - { first: card, second: billing, weight: 25 }
        card_attempts: { enabled: true, threshold: 4, weight: 40 }
        velocity:
            shipping-address: { limit: 3, window: 86400, weight: 30 }
            ip-network: { limit: 10, window: 3600, weight: 20 }
        ip_lists:
            tor: { url: 'https://lists.example/tor-exit-nodes.txt', weight: 10 }
        email_domain_lists:
            disposable: { file: '%kernel.project_dir%/config/disposable-domains.txt', weight: 30 }
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `secret` | `%kernel.secret%` | Le secret qui donne leur clé aux condensés de vélocité, 32 octets au moins. |
| `policy.review` | `30` | Le score, de 1 à 100, à partir duquel une soumission est revue. |
| `policy.hold` | `70` | Le score, de `review` à 100, à partir duquel une soumission est retenue. |
| `policy.observe` | `true` | Chaque signal est seulement observé : la décision reste `accept`, et un avertissement dit ce qu'elle aurait été. Mettez-le à `false` une fois les scores réglés. |
| `policy.observing` | `[]` | Les noms des signaux observés un à un pendant que les autres décident. |
| `store` | `cache` | Où comptent les signaux de vélocité : `cache`, `memory` pour un seul processus, ou l'identifiant d'un service qui implémente `CounterStoreInterface`. |
| `cache_pool` | `cache.app` | Le pool du magasin `cache`. |
| `lock_factory` | `lock.factory` | La fabrique de verrous du magasin `cache` ; aucune quand elle est nulle ou que le service est absent. |
| `lists_directory` | `%kernel.project_dir%/var/fraud-signals` | Où est gardée une liste sans `file`, dans un fichier au nom de son signal, comme `ip.tor.txt`. |
| `http_client` | `http_client` | Le client avec lequel la commande télécharge ; un client propre quand le service est absent. |

## Les signaux

Chaque poids va de 1 à 100 ; les poids de ce que trouvent les signaux s'additionnent en un score, 100 au plus.

| Option | Signal | Ce qu'il trouve |
|---|---|---|
| `country_mismatches` | `country.<first>-<second>` | Deux pays qui diffèrent, parmi `declared`, `billing`, `shipping`, `card` et `ip` ; chaque paire une fois. |
| `card_attempts` | `card.attempts` | `threshold` essais de carte ou plus sur une commande, de 2 à 1 000 ; éteint tant qu'il n'est pas `enabled`. |
| `velocity` | `velocity.<fact>` | Plus de `limit` soumissions qui partagent un fait en `window` secondes, 30 jours au plus ; les faits sont `email`, `shipping-address`, `ip-network` et `payment-fingerprint`. |
| `ip_lists` | `ip.<name>` | Une adresse IP présente sur la liste de ce nom. |
| `email_domain_lists` | `email.<name>` | Une adresse de courriel dont le domaine, ou l'un de ses parents, est sur la liste de ce nom. |

Une liste se nomme de 1 à 32 lettres minuscules, chiffres et traits d'union, et prend :

| Option | Valeur par défaut | Effet |
|---|---|---|
| `url` | `null` | D'où la commande télécharge la liste, en HTTPS ; nulle quand l'application écrit le fichier elle-même. |
| `file` | `null` | Le fichier de la liste ; dans `lists_directory` quand il est nul. |
| `weight` | requis | Le poids du signal. |
| `max_entries` | `200000` | Les entrées que la liste peut contenir, pour abaisser la borne de la bibliothèque. |
