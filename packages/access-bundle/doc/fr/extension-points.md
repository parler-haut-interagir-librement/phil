<!-- phil-dev source-sha256=fe9391a02d3eec1b66b237d987715ee1cbcc2bbbe1d0252db14bcc893fe9d915 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Nommer autrement le membre d'une requête | Implémentez `Application\Contract\CurrentMember` et nommez le service dans `phil_access.current_member` |
| Dire quel membre est un utilisateur, pour `isGrantedForUser()` | Implémentez `Application\Contract\UserMember` sur ce même service |
| Conserver le membre dont on voit le site ailleurs que dans la session | Créez un alias de `Application\Contract\ViewAsStore` vers votre service |
| Ajouter des types ou des relations au modèle | Implémentez `Application\Contract\ModelContributor` ; l'autoconfiguration l'étiquette `phil_access.model_contributor` |
| Permettre de vérifier une entité | Implémentez `Application\Contract\AccessibleItem` |
| Conserver les tuples ailleurs | Créez un alias de `Phil\ResourcePermissions\Contract\TupleStore` vers votre magasin |
| Partitionner les tuples par une couche de locataires à vous | Créez un alias de `Phil\ResourcePermissions\Contract\TupleScope` vers votre portée |
| Lister autrement les locataires que visite `phil:access:purge --all-tenants`, ou pour un magasin à vous | Créez un alias de `Application\Contract\TuplePartitions` vers votre service |
| Effacer une personne de chaque partition d'un magasin à vous | Créez un alias de `Application\Contract\SubjectErasure` vers votre service |
| Laisser un contrôleur changer quelque chose pendant une vue, ou en refuser un qui ne fait que lire | Marquez-le `#[AllowedDuringViewAs]` ou `#[RefusedDuringViewAs]` |
| Refuser un changement hors d'un contrôleur pendant une vue | Appelez `ViewAs::refuseWhileViewing()` |
| Réagir à une adhésion ou à « voir comme ce membre » | Écoutez `MemberJoinedGroup`, `MemberLeftGroup`, `ViewAsStarted`, `ViewAsStopped` |
| Changer la bannière ou le résumé | Remplacez leurs gabarits sous `templates/bundles/PhilAccessBundle/components/` |
| Changer les niveaux, les groupes, la visibilité par défaut, le budget | La [configuration](configuration.md) |
