<!-- phil-dev source-sha256=efd0f38008adfe3915989edbf72c6400e2a926783737154085077ca4f9c17602 -->
<!-- phil-dev source-sha256=0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ajouter un module | Déclarez une `ModuleDefinition` dans le bundle qui le fournit, ou une entrée de liste dans la configuration, et donnez-la au `ModuleRegistry`. |
| Choisir les genres d'espaces | Nommez-les dans `SpaceRef` et dans les `kinds` des modules ; la bibliothèque n'en connaît aucun. |
| Choisir les rôles | Nommez-les dans les rôles par défaut des permissions et passez les rôles d'un membre à `SpaceView::allows()`. |
| Garder les espaces ailleurs | Implémentez `Contract\SpaceStoreInterface` comme une comparaison suivie d'une écriture sur la version, et passez-la à `Spaces`. |
| Garder un espace dans une seule colonne | Écrivez-le avec `SpaceStateCodec::encode()` et relisez-le avec `decode()`. |
| Vider un cache ou journaliser un changement | Écoutez `Event\ModuleEnabled`, `ModuleDisabled`, `ModuleConfigured`, `TabsReordered` et `PermissionRolesChanged` sur le répartiteur PSR-14. |
| Attraper toutes les erreurs du paquet | Attrapez `Exception\SpacesExceptionInterface`. |
