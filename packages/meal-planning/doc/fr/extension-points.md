<!-- phil-dev source-sha256=8f748bb5f9d0a353781d77ccaf2fd3ac0fc5bf369ec37b092d160202356386b2 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ranger un plan | Gardez `MealPlanJson::encode()` dans une colonne JSON, à côté de l'identifiant de l'événement et du dernier jour que lit la purge |
| Questionner les invités | Bâtissez le formulaire d'après l'`IntakePolicy` du plan, et donnez sa réponse à `Intake::of()` |
| Purger après l'événement | Lancez `isDueForPurge()` selon un horaire, avec l'horloge de l'application, et rangez `purged()` |
| Remettre à un invité ses données | Donnez-lui `intake()` ; effacez-les avec `withoutIntake()` |
| Imprimer les étiquettes d'assiette | Rendez `serviceLabels()` avec les gabarits et la langue de l'application |
| Mettre une recette à l'échelle | Donnez au plat les portions qu'il donne ; la bibliothèque arrondit chaque quantité vers le haut |
| Lire un allergène d'un menu | Prenez la valeur : c'est celle qu'écrit phil/qr-menu |
