<!-- phil-dev source-sha256=953139e7a4aa9f1f97b0d4af82a30e09ce174fabb29650139122066289257dd5 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Appeler Microsoft par un autre transport | Donner à `http_client` un service client HTTP de Symfony ; phil/safe-http l'enveloppe toujours |
| Décider comment une identité est liée | Configurer le module `external` de phil/identity-provider-bundle |

## Ce qui reste fermé

- Le flux — l'état, le *nonce*, PKCE, les vérifications du jeton d'identité — n'a aucune option qui l'affaiblisse.
- L'adresse n'est jamais remise comme vérifiée : une application qui s'y fierait laisserait un compte Microsoft
  prendre un compte qui n'est pas à lui.
- Aucun jeton de Microsoft n'est conservé.
