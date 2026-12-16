<!-- phil-dev source-sha256=9c79c74478c910f5667751f62e04972a0818713c3f3e70e64e922edab58b8844 -->
# Configuration

La configuration du bundle vit sous `phil_timezone_display` :

```yaml
# config/packages/phil_timezone_display.yaml
phil_timezone_display:
    site_time_zone: America/Toronto
    date_style: medium
    time_style: short
    store: doctrine
    connection: default
    accounts: ~
    current_account: ~
    offer: true
    privacy: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `site_time_zone` | `UTC` | Le fuseau d'une heure pour un visiteur dont le compte n'en a pas, hors d'un événement. Un nom IANA, écrit exactement comme l'écrit la base tz : un décalage, une abréviation ou une autre casse est refusé. |
| `date_style` | `medium` | Ce qu'on écrit de la date : `full`, `long`, `medium`, `short` ou `none`, comme `Intl.DateTimeFormat` nomme son `dateStyle`, pour que le navigateur la réécrive de la même longueur. |
| `time_style` | `short` | Ce qu'on écrit de l'heure, avec les mêmes valeurs. |
| `store` | `doctrine` | Où sont gardés les fuseaux des comptes : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `accounts` | `null` | Le service de l'application qui implémente `AccountTimeZoneStoreInterface`, à la place de `store`. |
| `current_account` | `null` | Le service qui implémente `CurrentAccountInterface` ; l'identifiant de l'utilisateur Symfony quand il est nul. |
| `offer` | `true` | Le formulaire qui propose le fuseau du navigateur, et sa réponse ; `false` n'enregistre ni l'un ni l'autre. |
| `privacy` | `true` | Répond à l'export et à l'effacement de phil/privacy-bundle, quand il est installé. |
