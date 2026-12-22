<!-- phil-dev source-sha256=5646310c48789621ac87476f6c498bbd3b2074b6f211e60c038b91821b490f29 -->
# Configuration

La configuration du bundle se trouve sous `phil_share_links` :

```yaml
# config/packages/phil_share_links.yaml
phil_share_links:
    enabled: true
    secret: '%kernel.secret%'
    store: doctrine
    connection: default
    lifetime: 30
    hierarchy: App\Sharing\DocumentTree
    policy: App\Sharing\SharingSwitch
    layout: 'shared/layout.html.twig'
    pages:
        enabled: true
        renderer: App\Sharing\DocumentPages
        password_limiter: limiter.phil_share_links_password
    management:
        enabled: true
    subscriptions:
        enabled: true
        sender: 'pages@example.com'
        public_origin: 'https://example.com'
        limiter: limiter.phil_share_links_subscription
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `secret` | `%kernel.secret%` | Le secret dont sont dérivées les clés des jetons, du témoin de mot de passe et des abonnements, chacune pour son usage ; au moins 32 octets. Le changer ferme chaque lien et chaque abonnement. |
| `store` | `doctrine` | Où sont gardés les liens, leurs visites et le sel du jour : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `lifetime` | `30` | Combien de jours fonctionne un lien quand son propriétaire ne donne pas d'expiration, de 1 à 3650. |
| `hierarchy` | `null` | Le service des conteneurs au-dessus d'une ressource, une implémentation de `Phil\ShareLinks\Contract\Hierarchy` ; sans lui, aucun lien ne couvre une branche. |
| `policy` | `null` | Le service qui désactive le partage d'une ressource ou d'un conteneur, une implémentation de `Phil\ShareLinks\Contract\SharingPolicy` ; sans lui, le partage est permis partout. |
| `layout` | `@PhilShareLinks/layout.html.twig` | Le gabarit que les pages étendent, qui définit les blocs `title` et `share_links`. |
| `pages.enabled` | `false` | Sert les routes qu'ouvre un lien, son formulaire de mot de passe et les en-têtes d'une page partagée. |
| `pages.renderer` | `null` | Le service qui montre une ressource partagée, une implémentation de `Phil\ShareLinksBundle\Application\Port\SharedPages` ; exigé avec `pages`. |
| `pages.password_limiter` | `limiter.phil_share_links_password` | La fabrique du limiteur du formulaire de mot de passe. |
| `management.enabled` | `false` | Sert la page qui crée, liste et révoque les liens d'une ressource. |
| `subscriptions.enabled` | `false` | Sert l'abonnement d'un lecteur aux changements de ce qu'un lien partage, par courriel avec une double inscription ; demande `pages`. |
| `subscriptions.sender` | `null` | L'adresse d'où partent les courriels des abonnements ; requise avec `subscriptions`. |
| `subscriptions.public_origin` | `null` | L'adresse canonique du site, comme `https://example.com`, où mènent les liens des courriels, quel que soit l'hôte que la requête a nommé. Nulle, elle prend l'hôte de la requête, que `framework.trusted_hosts` doit alors borner : dans l'environnement `prod`, le bundle refuse de démarrer quand ni l'une ni l'autre n'est réglée. `localhost` en mode débogage seulement. |
| `subscriptions.limiter` | `limiter.phil_share_links_subscription` | La fabrique du limiteur du formulaire d'abonnement. |

Le bundle définit le limiteur `phil_share_links_password` dans FrameworkBundle : une fenêtre glissante de cinq essais
en 15 minutes. Il définit aussi `phil_share_links_subscription` : une fenêtre glissante de cinq demandes l'heure.
Définissez-en un autre sous `framework.rate_limiter` et nommez son service dans `pages.password_limiter` ou
`subscriptions.limiter` pour en changer un.

## Les tables

| Table | Ce qu'elle garde |
|---|---|
| `phil_share_links` | Une ligne par lien, révoqués et expirés compris : son nom, sa ressource, le hachage à clé de son jeton, son expiration, le hachage de son mot de passe, son seuil d'alerte et sa révocation. |
| `phil_share_link_visits` | Une ligne par lien, jour UTC et empreinte, avec son nombre d'ouvertures. Aucune adresse n'est gardée. |
| `phil_share_link_salts` | Le sel du jour ; la première ouverture d'un jour efface les sels des jours d'avant. |
| `phil_share_link_subscriptions` | Une ligne par lien et hachage à clé d'une adresse courriel : l'adresse, le hachage à clé du jeton de ses courriels, le jeton et l'adresse du lien scellés, la langue, l'état (`pending`, `confirmed`, `stopped`) et ses dates. |

Les dates sont écrites en UTC, en texte à la microseconde. Sur MySQL et MariaDB, les colonnes de texte prennent la
collation `utf8mb4_bin`.
