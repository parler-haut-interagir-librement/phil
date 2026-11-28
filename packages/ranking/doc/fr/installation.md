<!-- phil-dev source-sha256=df8c80acba773779bad8d572f96fdf56444278777db49f22d6ac5339f483ba34 -->
# Installation

```sh
composer require phil/ranking
```

Le paquet exige PHP 8.5 ou une version plus récente, et rien d'autre.

## Une première liste triée

L'application lit ses entrées là où elle les garde — fils, idées, questions, éléments de la feuille de route — et donne
au classeur un `Entry` par élément, avec les signaux qu'elle connaît :

```php
use Phil\Ranking\Entry;
use Phil\Ranking\Ranker;
use Phil\Ranking\RankingPolicy;
use Phil\Ranking\Sort;

$ranker = new Ranker(new RankingPolicy(halfLifeHours: 12.0, bumpWindowHours: 48.0));

$entry = new Entry(
    id: 'idea-17',                           // the application's identifier, 1 to 255 bytes
    upvotes: 25,
    downvotes: 4,
    publishedAt: $idea->publishedAt,
    lastActivityAt: $idea->lastCommentAt,    // null when nobody has answered
    communityMembers: $group->activeMembers, // for the scaled sort; 0 when unknown
);

$ranked = $ranker->rank(Sort::Active, $entries, new DateTimeImmutable());
```

Chaque `Ranked` contient l'entrée, sa clé et sa position à partir de 1. Le tri qu'un membre choisit se lit bien depuis
une chaîne de requête : `Sort::tryFrom($request->query->getString('sort'))` donne `null` pour une valeur inconnue, et
`Period::tryFrom()` fait de même pour la période.

`Ranker` ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un *worker* de longue
durée.

Une liste trop longue pour être triée en mémoire est triée par la base de données, sur des clés que l'application
stocke, comme le décrivent les [clés stockées](stored-keys.md).
