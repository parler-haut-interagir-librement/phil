<!-- phil-dev source-sha256=5a0458e11ee10cf220248e397630f3759df49fb1566c5f30697f251ee2e1c109 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ajouter une règle du style maison | Écrivez un service `Phil\EasyRead\Contract\RuleInterface` et nommez-le sous `rules.custom` |
| Garder les versions ailleurs | Faites de `Phil\EasyRead\Contract\EasyReadStoreInterface` un alias de votre propre service |
| Écouter le déroulement | Abonnez-vous à `VersionDrafted`, `VersionValidated` et `VersionWithdrawn` de `phil/easy-read`, émis par le service `event_dispatcher` |
| Changer le balisage de la version | Remplacez `templates/bundles/PhilEasyReadBundle/version.html.twig` |
| Changer les mots | Remplacez les clés du domaine de traduction `phil_easy_read` |
| Construire les formulaires autrement | Étendez `DraftType`, `ReviseType`, `JustificationsType` ou `ReviewType` par une extension de type de formulaire |

Une règle ne trouve rien qu'elle ne sait pas lire : une règle du style maison écrite pour le français ne rend aucun
constat pour une autre langue. Son identifiant nomme ses justifications ; `JustificationsType` le montre en libellé,
puisque seules les règles de la bibliothèque ont une traduction.
