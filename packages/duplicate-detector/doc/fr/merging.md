<!-- phil-dev source-sha256=42b4a5f667ccf9ada954c93f6fc89030b5fb10f733be04cfa309ac5069739dd9 -->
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
- un champ qu'aucune ne remplit reste null ;
- un champ qu'une fiche a **vidé exprès** reste vide, et devient un conflit quand une autre fiche tient encore une
  valeur.

Chaque `FieldDecision` donne la valeur, la fiche d'où elle vient, et la valeur de chaque fiche, à montrer côte à côte.

## Un champ vidé exprès

Une adresse retirée et une adresse jamais donnée sont toutes deux null, et la fiche plus ancienne tient souvent encore
celle qui a été retirée. Nommez les champs que quelqu'un a vidés, dans le troisième argument de `Record` :

```php
$survivor = new Record('a', ['name' => 'Ana', 'email' => null], cleared: ['email']);
```

Le plan ne propose alors aucune adresse, et attend une personne : il ne reprend jamais l'ancienne valeur de lui-même,
quelle que soit la fiche qui survit. `FieldDecision::$clearedBy` nomme les fiches qui ont vidé le champ, pour montrer
« retiré » plutôt que « non donné », et `$plan->record()->cleared` nomme les champs à garder comme vidés, pour la
prochaine fusion.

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

1. écrit les champs de `$plan->record()` sur la survivante, et lesquels ont été vidés ;
2. réécrit les références aux fiches fusionnées — commentaires, inscriptions, commandes — vers la survivante ;
3. redirige les adresses des fiches fusionnées vers celle de la survivante, par `phil/redirects-bundle` ;
4. consigne les fiches d'origine dans son journal, par `phil/audit-bundle`, pour que la fusion puisse être annulée ;
5. oublie les paires des fiches fusionnées dans les paires écartées.

Le plan tient chaque valeur de chaque fiche, y compris celles qui ont été retirées : gardez-le hors des journaux
techniques, et donnez aux fiches d'origine du journal la même conservation et le même effacement qu'aux fiches
elles-mêmes.

Le plan ne tient ni historique ni permission : qui peut fusionner est la règle de l'application.
