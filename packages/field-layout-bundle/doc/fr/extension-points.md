<!-- phil-dev source-sha256=cb82ebbc91a246cfb46d74925b954a742d40e1b5819b4345914f17c24008ae3f -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner des mises en page d'une table, d'un concepteur ou d'une importation | Implémentez `LayoutSourceInterface` ; l'autoconfiguration l'étiquette `phil_field_layout.layout_source`. Voir [Mises en page](layouts.md#les-sources-propres-à-lapplication). |
| Donner des variables de contexte | Implémentez `ContextProviderInterface` ; l'autoconfiguration l'étiquette `phil_field_layout.context_provider`. Voir [Contexte](context.md#fournisseurs). |
| Accorder une variable de contexte par Symfony Security | Nommez son attribut sous `permissions`. |
| Changer le balisage | Surchargez `phil_field_layout_widget` ou `phil_field_layout_entry_row` dans un thème de formulaire de l'application. |
| Réagir aux verrouillages dans le navigateur | Écoutez `phil--field-layout-bundle--lock:change`. |
| Garder les fichiers décodés ailleurs | Nommez un autre pool de cache sous `cache`. |
