<!-- phil-dev source-sha256=df7ab1aeaa40689c7d6179f1922868d361b8c34710203be16452a945208052cd -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les liens | Implémentez `Contract\ShareLinkStore` sur la base de données de l'application, avec un index unique sur `tokenHash` ; n'effacez jamais une ligne, le propriétaire voit ce qui a été partagé |
| Refaire le hachage d'un mot de passe | Implémentez `Contract\RenewsPasswordHash` sur le magasin des liens : un seul `UPDATE` du hachage, là où la ligne porte encore l'actuel |
| Compter les visites | Implémentez `Contract\VisitStore` : un compteur par lien, et les paires distinctes de jour et d'empreinte |
| Garder les sels quotidiens | Implémentez `Contract\DailySalts` dans un cache ou une table, et effacez les sels des jours passés |
| Partager une branche | Implémentez `Contract\Hierarchy` sur l'arbre de documents, de pages ou de collections de l'application |
| Désactiver le partage d'un conteneur | Implémentez `Contract\SharingPolicy` et passez-la à `ShareLinks` |
| Avertir le propriétaire d'une alerte | Implémentez `Contract\ThresholdListener`, par exemple avec phil/notifications-bundle |
