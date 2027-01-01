<!-- phil-dev source-sha256=9a93f4c0c2c08b6f2ac8ac5e8826360bb97d9953b6ba5239955352058062fc1b -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Appeler X par un autre transport | Donner à `http_client` un service client HTTP de Symfony ; phil/safe-http l'enveloppe toujours |
| Remplacer les deux appels à X | Implémenter `Application\Contract\XApi` et en faire un alias |
| Décider comment une identité est liée | Configurer le module `external` de phil/identity-provider-bundle |

## Ce qui reste fermé

- Le flux — l'état, PKCE, une réponse par tentative — n'a aucune option qui l'affaiblisse.
- L'adresse n'est jamais remise comme vérifiée : une application qui s'y fierait laisserait un compte X prendre un
  compte qui n'est pas à lui.
- Aucun jeton de X n'est conservé.
