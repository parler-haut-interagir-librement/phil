<!-- phil-dev source-sha256=bf9b1b0388575ee1da4628f2109b6851304d5609eb705efd226de535728689e1 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les clés d'accès dans la table de l'application | Implémentez `Contract\CredentialSource` |
| Garder les défis ailleurs que dans la session, comme un cache pour une API sans session | Implémentez `Contract\ChallengeStore` |
| Garder les confirmations dans une base de données, avec un `consume()` atomique | Implémentez `Contract\ConfirmationStore`, ou placez-le sous `Symfony\LockedStore` |
| Décider de la fraîcheur de chaque action | Donnez à chaque `SensitiveAction` son `maxAge` |
| Envoyer la personne à la page de confirmation | Le `re_authentication_entry_point` du pare-feu, celui de l'application |
| Rendre tout le site récemment authentifié après une confirmation | Appelez `Symfony\AuthenticationProofs::record()` |
