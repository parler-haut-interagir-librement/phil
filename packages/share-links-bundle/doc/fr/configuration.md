<!-- phil-dev source-sha256=1484e14d4f32d84380293cad4ed64cb917d9c9953edd6a0e8f3bf87584f30be9 -->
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
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `secret` | `%kernel.secret%` | Le secret dont sont dérivées les clés des jetons et du témoin de mot de passe, chacune pour son usage ; au moins 32 octets. Le changer ferme chaque lien. |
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

Le bundle définit le limiteur `phil_share_links_password` dans FrameworkBundle : une fenêtre glissante de cinq essais
en 15 minutes. Définissez-en un autre sous `framework.rate_limiter` et nommez son service dans
`pages.password_limiter` pour le changer.

## Les tables

| Table | Ce qu'elle garde |
|---|---|
| `phil_share_links` | Une ligne par lien, révoqués et expirés compris : son nom, sa ressource, le hachage à clé de son jeton, son expiration, le hachage de son mot de passe, son seuil d'alerte et sa révocation. |
| `phil_share_link_visits` | Une ligne par lien, jour UTC et empreinte, avec son nombre d'ouvertures. Aucune adresse n'est gardée. |
| `phil_share_link_salts` | Le sel du jour ; la première ouverture d'un jour efface les sels des jours d'avant. |

Les dates sont écrites en UTC, en texte à la microseconde. Sur MySQL et MariaDB, les colonnes de texte prennent la
collation `utf8mb4_bin`.
