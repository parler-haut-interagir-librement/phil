<!-- phil-dev source-sha256=dde0a5769111f56a7e49aefd2788909d76c93a79596a84f8b4f51e0fbf146714 -->
# Configuration

La configuration du bundle vit sous `phil_activitypub` :

```yaml
# config/packages/phil_activitypub.yaml
phil_activitypub:
    hosts: [example.com]
    local_actors: App\Federation\Actors
    store: doctrine
    connection: default
    key_secret: '%env(ACTIVITYPUB_KEY_SECRET)%'
    delivery: messenger
    delivery_transport: activitypub
    dead_after_days: 7
    fetch_actor: site
    federate_votes: false
    pages:
        actor: site
        notes: App\Federation\PageAnnouncements
    share:
        enabled: true
        layout: 'base.html.twig'
    blocked_instances: [spam.example]
    allowed_instances: []
    signature_max_skew: 300
    user_agent: 'PhilActivitypub/0.1'
    timeout: 5.0
    max_bytes: 1048576
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `hosts` | `[]` | Les hôtes des identifiants du site, `nom@hôte` ; WebFinger ne répond que pour eux. |
| `local_actors` | `null` | Le service, écrit par l'application, qui renvoie les acteurs du site ; sans lui, le bundle n'enregistre aucun service. |
| `store` | `memory` | Où le bundle garde ses données : `memory`, qui les oublie à la fin du processus, ou `doctrine`. |
| `connection` | `default` | La connexion Doctrine DBAL du stockage `doctrine`. |
| `follower_store` | `null` | Où les abonnés sont gardés, quand ce n'est pas avec le reste : `memory`, ou l'identifiant d'un service `FollowerStore`. |
| `key_secret` | `null` | 32 octets en base64 qui scellent les clés privées du `KeyRing` dans le stockage `doctrine`. |
| `delivery` | `immediate` | Comment les activités partent : `immediate`, pendant la requête et sans nouvel essai, `messenger`, ou `memory`, gardées pour les tests d'une application. |
| `delivery_transport` | `null` | Le transport Messenger de la livraison `messenger`, qui en exige un ; il doit être asynchrone. |
| `dead_after_days` | `7` | Après combien de jours de silence, de 1 à 365, un serveur ne reçoit plus qu'un essai par jour, avec la livraison `messenger`. |
| `fetch_actor` | `null` | Le nom de l'acteur qui signe la lecture des autres serveurs, pour ceux qui ne répondent à personne d'autre. |
| `federate_votes` | `false` | Si `Votes` envoie les votes des membres ; tout serveur qui en reçoit un lit qui a voté. |
| `pages.actor` | `null` | Le nom de l'acteur qui annonce les pages de `phil/publishing` ; sans lui, rien n'est annoncé. |
| `pages.notes` | `null` | Le service `PageNotes` qui écrit l'annonce ; sans lui, seule l'adresse est annoncée. |
| `share.enabled` | `false` | Enregistre la page de partage, qui demande Twig, le traducteur, Twig Component et le bundle du kit UX de PHIL. |
| `share.layout` | `@PhilActivitypub/layout.html.twig` | Le gabarit Twig que la page de partage étend, avec les blocs `title` et `content`. |
| `blocked_instances` | `[]` | Les serveurs dont les activités sont refusées et qui ne reçoivent rien, sous-domaines compris : des domaines, comme `spam.example`, accents permis. Une adresse, un port ou un joker est refusé. |
| `allowed_instances` | `[]` | Quand elle est remplie, les seuls serveurs avec lesquels le site fédère, sous-domaines compris, écrits de la même façon. |
| `signature_max_skew` | `300` | De combien de secondes, de 30 à 3600, la date d'une requête signée peut s'écarter de l'horloge. Une requête déjà vue est refusée pendant le double. |
| `user_agent` | `PhilActivitypub/0.1` | Le `User-Agent` des requêtes vers les autres serveurs. |
| `timeout` | `5.0` | Combien de secondes un autre serveur peut rester muet ; une requête entière dure au plus le double. |
| `max_bytes` | `1048576` | Combien d'octets d'un document d'un autre serveur sont lus, et d'une requête à une boîte de réception, au plus ; une activité plus longue ne part pas non plus. |

Le stockage `memory` et la livraison `immediate` permettent à un site d'essayer la fédération. Un site qui garde ses
abonnés règle `store: doctrine`, crée les tables comme le montre l'[installation](installation.md), et règle
`delivery: messenger` avec un transport à lui :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            activitypub: 'doctrine://default?queue_name=activitypub'
```

Faites le secret des clés par `openssl rand -base64 32`, et gardez-le hors du dépôt : avec un autre, les clés ne
s'ouvrent plus.

En débogage, et seulement là, le bundle fédère aussi avec `http://localhost`, sur tout port, pour essayer ensemble deux
sites d'une même machine.
