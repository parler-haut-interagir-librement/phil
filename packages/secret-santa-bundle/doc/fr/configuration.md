<!-- phil-dev source-sha256=c0b2bf6cf3d3b5c9d6e0f6c70ad9a4fab982250eb040be2eead49dc1049d8be5 -->
# Configuration

La configuration du bundle vit sous `phil_secret_santa` :

```yaml
# config/packages/phil_secret_santa.yaml
phil_secret_santa:
    store: doctrine
    connection: default
    secret: '%env(SECRET_SANTA_SECRET)%'
    max_questions_per_giver: 20
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où les échanges sont gardés : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `secret` | `%kernel.secret%` | Le secret, de 32 octets ou plus, qui scelle les tirages, adresses, questions et réponses. Le changer les rend illisibles. |
| `max_questions_per_giver` | `20` | Combien de questions un donneur peut poser à son receveur, 1 ou plus. |

Une valeur fautive arrête la construction du conteneur en disant quoi changer ; un secret de moins de 32 octets est
refusé à la première construction du service.
