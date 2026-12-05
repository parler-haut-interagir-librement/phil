<!-- phil-dev source-sha256=9737e9ff264580fd63f078cd9933c2b8fecef4b70994534367b92a4d9d328708 -->
# Fusionner

## Le plan

`MergePlanner` prépare la fusion de fiches en une seule qui reste, la **survivante**. La bibliothèque ne l'applique
jamais :

```php
use Phil\DuplicateDetector\Merge\MergePlanner;

$plan = new MergePlanner()->plan($survivor, [$duplicate]);
```

Pour chaque champ qu'une des fiches a, ceux de la survivante d'abord :

- une valeur que les fiches partagent, ou qu'une seule tient, est gardée, avec la fiche d'où elle vient ;
- là où elles tiennent des valeurs différentes, le champ est un **conflit** : la valeur de la survivante est proposée,
  ou la première donnée quand la survivante n'en a pas, jusqu'à ce qu'une personne choisisse ;
- un champ qu'aucune ne remplit reste null.

Chaque `FieldDecision` donne la valeur, la fiche d'où elle vient, et la valeur de chaque fiche, à montrer côte à côte.

## Choix

La personne qui fusionne choisit, pour un champ, la fiche dont la valeur l'emporte :

```php
$plan = $planner->plan($survivor, [$duplicate], ['city' => $duplicate->id]);

$plan->conflicts();  // the fields where the records differ
$plan->unresolved(); // the conflicts nobody chose yet
$plan->isResolved(); // whether every conflict was chosen
$plan->record();     // the survivor as it becomes
```

Un choix peut aussi vider un champ : choisissez une fiche qui ne le remplit pas. Un choix qui nomme un champ qu'aucune
fiche n'a, ou une fiche hors de la fusion, est refusé.

Une fusion prend de 1 à 20 fiches dans la survivante ; `Limits::$merge` change la borne.

## Ce que l'application applique

Le plan garde les **fiches d'origine** entières dans `$plan->originals`, la survivante d'abord. L'application, une fois
le plan approuvé par une personne :

1. écrit les champs de `$plan->record()` sur la survivante ;
2. réécrit les références aux fiches fusionnées — commentaires, inscriptions, commandes — vers la survivante ;
3. redirige les adresses des fiches fusionnées vers celle de la survivante, par `phil/redirects-bundle` ;
4. consigne les fiches d'origine dans son journal, par `phil/audit-bundle`, pour que la fusion puisse être annulée ;
5. oublie les paires des fiches fusionnées dans les paires écartées.

Le plan ne tient ni historique ni permission : qui peut fusionner est la règle de l'application.
