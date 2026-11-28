<!-- phil-dev source-sha256=359845442ae59a369bd79bc3eca76e0a45b5d2f9516414cde427ae36ca906292 -->
# Configuration

La configuration du bundle se trouve sous `phil_content_access` ; chaque option a une valeur par défaut :

```yaml
# config/packages/phil_content_access.yaml
phil_content_access:
    cut_type: access-cut
    reserved_selector: .reserved
    max_policy_bytes: 65536
    grants_per_request: 256
    subscriptions: true
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `cut_type` | `access-cut` | Le type du bloc d'un document UJO après lequel le contenu est réservé : une lettre, puis des lettres, des chiffres, `_` ou `-`, 64 octets au plus. |
| `reserved_selector` | `.reserved` | Le sélecteur CSS de l'élément qui contient la partie réservée, nommé dans les propriétés schema.org : 255 octets au plus, sans caractère de contrôle ni `<`. |
| `max_policy_bytes` | `65536` | La plus grande politique, sous sa forme JSON, que le lecteur et la commande acceptent, de 1 024 à 1 048 576 octets. |
| `grants_per_request` | `256` | Le nombre de personnes dont les droits sont gardés pendant la durée d'une requête, de 1 à 100 000 ; au-delà, la lecture la plus ancienne est oubliée en premier. |
| `subscriptions` | `true` | Si les fonctionnalités de phil/commerce-subscription-bundle sont des droits, quand ce bundle est activé. |

Une valeur hors de ces bornes empêche la compilation du conteneur, avec l'option nommée.

## Ce que le bundle lit ailleurs

| Service | Sert à | Sans lui |
|---|---|---|
| `clock` | L'instant de chaque décision et des propriétés schema.org | Le conteneur ne se compile pas : FrameworkBundle le définit |
| `security.token_storage` | Le visiteur connecté | Chaque visiteur est un visiteur anonyme |
| `security.role_hierarchy` | Les rôles qu'un jeton atteint | Les rôles propres au jeton seulement |
| `request_stack` | L'adresse du client de la requête principale | Aucune adresse : aucune institution ne s'ouvre par son réseau |
| `Phil\CommerceSubscriptionBundle\Application\FeatureAccess` | Les fonctionnalités des abonnements | Aucun droit issu des abonnements |

L'adresse du client est celle que Symfony donne derrière les proxies de confiance que l'application déclare
(`framework.trusted_proxies`) ; une application derrière un proxy qu'elle ne déclare pas voit l'adresse du proxy.
