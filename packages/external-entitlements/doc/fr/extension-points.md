<!-- phil-dev source-sha256=887aa9da88fa230c4f32b551a78b464673ae43135cf7f0b7883dc3d5cf9ae519 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les droits | Implémentez `Contract\EntitlementStore` sur la base de données de l'application, une ligne par source, membre et fonction |
| Ajouter une plateforme | Lisez ses documents en `Membership::of()`, avec la clé de la plateforme comme source, et donnez au registre sa `FeatureMap` |
| Annoncer un changement | Agissez sur les valeurs `Change` que rendent `apply()` et `reconcile()` : un mot de bienvenue, un rôle donné ou repris |
| Relier un utilisateur | Gardez l'identifiant de membre de chaque plateforme à côté de l'utilisateur, par exemple d'une connexion avec Patreon ou GitHub, ou `KofiPayment::memberId()` de son adresse confirmée |
| Nommer un soutien Ko-fi | Implémentez `Contract\EmailMembers` sur les comptes et leurs adresses confirmées, et donnez-le à `KofiWebhook` |
| Relire selon un horaire | Appelez `reconcile()` d'une tâche planifiée avec le `members()` de `PatreonMembers`, de `GitHubSponsors` ou d'`OpenCollectiveMembers`, et réessayez sur `SourceUnavailable` |
