# Configuration

The bundle's configuration lives under `phil_fraud_signals`:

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

| Option | Default | What it does |
|---|---|---|
| `secret` | `%kernel.secret%` | The secret the velocity digests are keyed by, at least 32 bytes. |
| `policy.review` | `30` | The score, 1 to 100, from which a submission is reviewed. |
| `policy.hold` | `70` | The score, from `review` to 100, from which a submission is held. |
| `policy.observe` | `true` | Every signal is only observed: the decision stays `accept`, and a warning says what it would have been. Set it to `false` once the scores are set. |
| `policy.observing` | `[]` | The names of the signals observed one by one while the others decide. |
| `store` | `cache` | Where the velocity signals count: `cache`, `memory` for one process, or the id of a service that implements `CounterStoreInterface`. |
| `cache_pool` | `cache.app` | The pool of the `cache` store. |
| `lock_factory` | `lock.factory` | The lock factory of the `cache` store; none when null or when the service is absent. |
| `lists_directory` | `%kernel.project_dir%/var/fraud-signals` | Where a list without a `file` is kept, in a file named after its signal, such as `ip.tor.txt`. |
| `http_client` | `http_client` | The client the command downloads with; a client of its own when the service is absent. |

## The signals

Each weight is 1 to 100; the weights of what the signals find add up to the score, at most 100.

| Option | Signal | What it finds |
|---|---|---|
| `country_mismatches` | `country.<first>-<second>` | Two countries that differ, among `declared`, `billing`, `shipping`, `card` and `ip`; each pair once. |
| `card_attempts` | `card.attempts` | `threshold` card attempts or more on one order, 2 to 1 000; off until `enabled`. |
| `velocity` | `velocity.<fact>` | More than `limit` submissions sharing one fact within `window` seconds, at most 30 days; the facts are `email`, `shipping-address`, `ip-network` and `payment-fingerprint`. |
| `ip_lists` | `ip.<name>` | An IP address on the list of that name. |
| `email_domain_lists` | `email.<name>` | An email address whose domain, or one of its parents, is on the list of that name. |

A list is named by 1 to 32 lowercase letters, digits and hyphens, and takes:

| Option | Default | What it does |
|---|---|---|
| `url` | `null` | Where the command downloads the list, over HTTPS; null when the application writes the file itself. |
| `file` | `null` | The file of the list; in `lists_directory` when null. |
| `weight` | required | The weight of the signal. |
| `max_entries` | `200000` | The entries the list may hold, to lower the bound of the library. |
