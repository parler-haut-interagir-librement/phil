<!-- phil-dev source-sha256=5aa26f5be07ddf4e8fcc90a8de164a491c42b0a2c5b607adb737ac4e11f76624 -->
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
    retention_days: 30
    advertise: true
    user_agent: 'PhilWebmention/0.1'
    timeout: 5.0
    max_bytes: 1048576
    store: doctrine
    connection: default
    comments:
        subjects: null
    privacy:
        subjects: null
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `hosts` | `[]` | Les hôtes du site dont les pages acceptent des mentions, comparés exactement : `example.com` n'est pas `www.example.com`. Aucun n'accepte rien : toute mention est refusée. |
| `trusted_sources` | `[]` | Les domaines dont les mentions sont montrées une fois vérifiées, leurs sous-domaines compris ; celles de tout autre domaine sont retenues pour un modérateur. |
| `approve_all` | `false` | Montre toute mention vérifiée tout de suite, pour un site qui modère après coup. |
| `max_due` | `1000` | Combien de mentions peuvent attendre leur vérification ; au-delà, le point de réception répond `429` avec `Retry-After`. |
| `max_targets` | `50` | Combien de cibles `Sender::sendFor()` prévient, au plus, pour un contenu et sa version précédente. |
| `retention_days` | `30` | Combien de jours, au moins 1, une mention rejetée ou disparue est gardée avant que `phil:webmention:purge` l'efface. |
| `advertise` | `true` | Nomme le point de réception par un en-tête `Link` sur les pages HTML réussies de `hosts`. |
| `user_agent` | `PhilWebmention/0.1` | Le `User-Agent` des lectures et des envois. |
| `timeout` | `5.0` | Combien de secondes, de 0,1 à 60, un autre site peut rester muet ; une lecture entière dure au plus le double. |
| `max_bytes` | `1048576` | Combien d'octets d'une page sont lus, de 1 Kio à 64 Mio ; une page plus longue est lue jusque-là. |
| `store` | `doctrine` | Où les mentions sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `comments.subjects` | `null` | Le service, un `Infrastructure\Comments\CommentSubjects`, qui nomme la ressource d'une page : ses réponses montrées deviennent des commentaires de `phil/comments-bundle`, dont le bundle doit être inscrit. `null` les garde comme mentions. |
| `privacy.subjects` | `null` | Le service, un `Application\Contract\MentionSubjects`, qui donne les adresses de la personne qu'une demande de `phil/privacy-bundle` concerne. `null` lit l'identifiant de la demande comme son adresse. |

Avec `phil/moderation-bundle` inscrit, rien de plus à configurer : une mention retenue attend dans sa file.
