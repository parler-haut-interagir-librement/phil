<!-- phil-dev source-sha256=8616f44172dcd2b18b63eafb3e096ae3b779f910b72033189d2060acfa6684f6 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les clés d'accès dans la table de l'application | Implémentez `Contract\CredentialSource` |
| Garder les défis ailleurs que dans la session, comme un cache pour une API sans session | Utilisez `Cache\CacheStore`, ou implémentez `Contract\ChallengeStore` |
| Garder les confirmations dans une base de données, avec un `consume()` atomique | Implémentez `Contract\ConfirmationStore`, ou placez-le sous `Symfony\LockedStore` |
| Décider de la fraîcheur de chaque action | Donnez à chaque `SensitiveAction` son `maxAge` |
| Envoyer la personne à la page de confirmation | Le `re_authentication_entry_point` du pare-feu, celui de l'application |
| Rendre tout le site récemment authentifié après une confirmation | Appelez `Symfony\AuthenticationProofs::record()` |
