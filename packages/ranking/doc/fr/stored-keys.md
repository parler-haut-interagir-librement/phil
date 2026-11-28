<!-- phil-dev source-sha256=746976deb2c9b46afef15f768188be50df4833454b6c23241c2362f9487f7db6 -->
# Clés stockées

`rank()` trie en mémoire, jusqu'à `maxEntries` de la politique. Une longue liste — tous les fils d'un forum — se trie
mieux par la base de données, sur des clés que l'application stocke à côté de chaque entrée.

## Une clé par tri, dans une colonne

`Ranker::key()` ne dépend que de l'entrée, de la politique et de l'instant donné comme maintenant. L'application calcule
les clés qu'elle offre, les stocke dans des colonnes à virgule flottante munies d'un index, et trie selon elles :

```php
$item->hotKey = $ranker->key(Sort::Hot, $entry, $now);
$item->bestKey = $ranker->key(Sort::Best, $entry, $now);
$item->refreshUntil = $ranker->refreshUntil($entry);
$item->refreshedAt = $now;
```

```sql
SELECT id FROM thread WHERE community_id = :community ORDER BY hot_key DESC, published_at DESC, id ASC LIMIT 25
```

Les mêmes départages que `rank()` — la publication, puis l'identifiant — gardent l'ordre de la base de données et celui
de la bibliothèque identiques.

Controversé, Top, Meilleur, Nouveau et Nouveaux commentaires ne dépendent pas du temps : leurs clés ne changent que
lorsque l'entrée change — un vote, un commentaire. Recalculez-les alors.

## Les périodes en SQL

`Period::since($now)` donne la plus ancienne publication qu'une période garde, ou `null` pour `All` :

```php
$since = Period::Week->since($now);   // WHERE published_at >= :since
```

## Le rafraîchissement par lots

Populaire, Actif et Normalisé baissent avec le temps (`Sort::decays()`), donc leurs clés stockées vieillissent. Une
tâche planifiée les recalcule, mais seulement pour les entrées qui en ont besoin : une clé décroissante vaut 0 à partir
de l'horizon, une semaine après la publication ou après la dernière remontée par défaut, et reste à 0 jusqu'à une
nouvelle remontée.

`Ranker::refreshUntil($entry)` donne cet instant, et `needsRefresh($entry, $refreshedAt)` dit si une clé stockée à
`$refreshedAt` a été calculée avant lui. Stocké à côté des clés, l'instant ramène la tâche à une requête :

```sql
SELECT id FROM thread WHERE refreshed_at < refresh_until
```

Un vote ou un commentaire recalcule aussitôt les clés de son entrée, et un commentaire peut repousser son
`refresh_until`. La fréquence de la tâche fixe la fraîcheur de l'ordre : toutes les quelques minutes suffisent
largement pour une demi-vie de douze heures.
