<!-- phil-dev source-sha256=1d08f80e2268abc684bf93f68ccd57faee40e24f4f5a304117d36f4d06997ef3 -->
# Installation

```sh
composer require phil/chat-community symfony/http-client
```

Le paquet demande PHP 8.5 ou une version plus récente avec mbstring, symfony/notifier 8.2 et son pont Discord, et une
implémentation de symfony/http-client-contracts.

## L'application Discord

Le site est une application Discord, avec un robot ajouté au serveur.

| Besoin | Pourquoi |
|---|---|
| L'identifiant de l'application, celui du serveur et le jeton du robot | `DiscordAdapter` appelle l'API sous le robot |
| Gérer les rôles, avec le rôle du robot au-dessus des rôles que le site gère | Discord ne laisse un robot donner que les rôles sous le sien |
| Gérer les événements | Refléter les événements |
| La portée OAuth2 `role_connections.write`, et l'URL de vérification des rôles liés de l'application | Pousser les valeurs des rôles liés d'un membre |
| La portée OAuth2 `guilds.join`, demandée seulement à un membre qui a consenti à rejoindre | Ajouter un membre depuis le site |
| Le widget du serveur activé | Lire le widget |
| Un webhook de salon, comme DSN du notifier `discord://TOKEN@default?webhook_id=ID` | Les annonces |

Ne donnez jamais Administrateur au robot : il passe outre toutes les exceptions des salons. La portée `connections`,
qui liste les autres comptes d'un membre, n'est jamais nécessaire.

```yaml
# config/packages/notifier.yaml
framework:
    notifier:
        chatter_transports:
            community: '%env(DISCORD_DSN)%'
```
