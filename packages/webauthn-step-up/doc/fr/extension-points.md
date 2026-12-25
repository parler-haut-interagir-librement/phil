<!-- phil-dev source-sha256=7e15bfdc06a079e0786fb76077fe4cdfb85e26803624d02cb5825014fd7c94bb -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les clés d'accès dans la table de l'application | Implémentez `Contract\CredentialSource` |
| Garder les défis ailleurs que dans la session, comme un cache pour une API sans session | Utilisez `Cache\CacheStore`, ou implémentez `Contract\ChallengeStore` |
| Garder les confirmations dans une base de données, avec un `consume()` atomique | Implémentez `Contract\ConfirmationStore`, ou placez-le sous `Symfony\LockedStore` |
| Séparer les connexions d'une API sans session dans `Cache\CacheStore` | Implémentez `Contract\StoreScope` avec l'identifiant stable de la connexion |
| Décider de la fraîcheur de chaque action | Donnez à chaque `SensitiveAction` son `maxAge` |
| Envoyer la personne à la page de confirmation | Le `re_authentication_entry_point` du pare-feu, celui de l'application |
| Rendre tout le site récemment authentifié après une confirmation | Appelez `Symfony\AuthenticationProofs::record()` |
