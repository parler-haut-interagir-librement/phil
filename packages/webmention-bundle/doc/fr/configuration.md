<!-- phil-dev source-sha256=e49afb4ac8c7cb79a0f31e6dae1a46bc2c12d9b48e1b5aa754549b17b83cb005 -->
# Configuration

La configuration du bundle vit sous `phil_webmention` :

```yaml
# config/packages/phil_webmention.yaml
phil_webmention:
    enabled: true
    hosts: [example.com, www.example.com]
    trusted_sources: [friend.example]
    approve_all: false
    max_due: 1000
    max_targets: 50
    advertise: true
    user_agent: 'PhilWebmention/0.1'
    timeout: 5.0
    max_bytes: 1048576
    store: doctrine
    connection: default
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `hosts` | `[]` | Les hôtes du site dont les pages acceptent des mentions, comparés exactement : `example.com` n'est pas `www.example.com`. Aucun n'accepte rien : toute mention est refusée. |
| `trusted_sources` | `[]` | Les domaines dont les mentions sont montrées une fois vérifiées, leurs sous-domaines compris ; celles de tout autre domaine sont retenues pour un modérateur. |
| `approve_all` | `false` | Montre toute mention vérifiée tout de suite, pour un site qui modère après coup. |
| `max_due` | `1000` | Combien de mentions peuvent attendre leur vérification ; au-delà, le point de réception répond `429` avec `Retry-After`. |
| `max_targets` | `50` | Combien de cibles `Sender::sendFor()` prévient, au plus, pour un contenu et sa version précédente. |
| `advertise` | `true` | Nomme le point de réception par un en-tête `Link` sur les pages HTML réussies de `hosts`. |
| `user_agent` | `PhilWebmention/0.1` | Le `User-Agent` des lectures et des envois. |
| `timeout` | `5.0` | Combien de secondes, de 0,1 à 60, un autre site peut rester muet ; une lecture entière dure au plus le double. |
| `max_bytes` | `1048576` | Combien d'octets d'une page sont lus, de 1 Kio à 64 Mio ; une page plus longue est lue jusque-là. |
| `store` | `doctrine` | Où les mentions sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
