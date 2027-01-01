<!-- phil-dev source-sha256=e8bd752211f6e9b06e93c58b2f648646fc7046b029064036064bd35f7932d84d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Appeler Discord par un autre transport | Donner à `http_client` un service client HTTP de Symfony ; phil/safe-http l'enveloppe toujours |
| Remplacer les deux appels à Discord | Implémenter `Application\Contract\DiscordApi` et en faire un alias |
| Décider comment une identité est liée | Configurer le module `external` de phil/identity-provider-bundle |

## Ce qui reste fermé

- Le flux — l'état, PKCE, une réponse par tentative — n'a aucune option qui l'affaiblisse.
- L'adresse n'est jamais remise comme vérifiée : une application qui s'y fierait laisserait un compte Discord prendre
  un compte qui n'est pas à lui.
- Aucun jeton de Discord n'est conservé.
