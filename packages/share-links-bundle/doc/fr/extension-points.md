<!-- phil-dev source-sha256=76ab736a4f30b765d2364c871fc7ab6b0bb1f2bbb377d164233e739ea7d3fe20 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Montrer une ressource partagée | Implémentez `Application\Port\SharedPages` et nommez le service dans `pages.renderer` |
| Partager une branche | Implémentez `Phil\ShareLinks\Contract\Hierarchy` et nommez le service dans `hierarchy` |
| Désactiver le partage d'un conteneur | Implémentez `Phil\ShareLinks\Contract\SharingPolicy` et nommez le service dans `policy` |
| Décider qui gère les liens d'une ressource | Écrivez un voteur pour l'attribut `PHIL_SHARE_LINKS_MANAGE` sur une `SharedResource` |
| Avertir le propriétaire d'une alerte | Écoutez `Application\Event\ShareLinkThresholdReached` |
| Limiter autrement les essais de mot de passe | Définissez un limiteur et nommez son service dans `pages.password_limiter` |
| Changer une page | Remplacez son gabarit dans `templates/bundles/PhilShareLinksBundle/`, ou donnez votre `layout` |
| Garder les liens ailleurs | Faites pointer `Phil\ShareLinks\Contract\ShareLinkStore`, `VisitStore` ou `DailySalts` vers votre propre service |
