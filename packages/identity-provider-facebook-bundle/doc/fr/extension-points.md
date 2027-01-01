<!-- phil-dev source-sha256=6cee82aa1836fedf5e5aa6ee324e0cb9c86e1e792a511630c2b831498ab88e12 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Remplacer les deux appels à Facebook, ou leur transport | Implémenter `Application\Contract\FacebookApi` et en faire un alias |
| Décider comment une identité est liée | Configurer le module `external` de phil/identity-provider-bundle |

## Ce qui reste fermé

- Le flux — l'état, PKCE, une réponse par tentative — n'a aucune option qui l'affaiblisse.
- L'adresse n'est jamais remise comme vérifiée : une application qui s'y fierait laisserait un compte Facebook prendre
  un compte qui n'est pas à lui.
- Le paquet appelle Facebook avec un client à lui, jamais celui de l'application, qui écrirait le secret des adresses
  dans son journal.
- Aucun jeton de Facebook n'est conservé.
