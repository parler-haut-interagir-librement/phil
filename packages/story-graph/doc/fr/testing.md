<!-- phil-dev source-sha256=e1987e48c00fef4484258315381e07147aa28880c7790dd82e7246c18e84a03a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
règle du modèle et chaque refus avec son message, les choix que voit un lecteur — verrouillés, cachés, utilisés, de
repli —, chaque effet, la borne de l'historique, l'adoption d'une lecture d'une révision antérieure, chaque genre de
constat du vérificateur sur des graphes construits pour lui et sur une chaîne de 5 000 nœuds, chaque membre des deux
formes JSON, et Twee lu, écrit et relu. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Les cibles de fuzzing

- `tests/Fuzz/story.php` donne aux lecteurs JSON des valeurs que personne n'a écrites : ils donnent une histoire ou une
  lecture, ou refusent avec une exception de la bibliothèque, sans jamais lever autre chose ni émettre d'avertissement.
  Une histoire qu'ils donnent s'écrit de nouveau avec le même texte, est vérifiée, démarrée et offerte ; une lecture
  s'encode de nouveau en ce qu'elle décode.
- `tests/Fuzz/twee.php` donne au lecteur Twee des sources que personne n'a écrites : il donne une histoire ou refuse, et
  une histoire qu'il donne est vérifiée et, quand l'écrivain l'accepte, écrite en un Twee qui se relit en le même Twee.

Dans le monodépôt, `composer fuzz` les exécute à partir des germes de `tests/Fuzz/corpus/story` et
`tests/Fuzz/corpus/twee`.

## Le banc d'essai

`tests/Benchmark/StoryGraphBench.php` mesure les chemins chauds : mille choix pris à la suite parmi des choix
conditionnés, la lecture encodée et décodée à chaque pas ; la vérification d'une histoire de dix mille nœuds et de
trente mille choix, la plus grande que permettent les limites par défaut ; la lecture de cette histoire depuis sa forme
JSON ; et la lecture d'une source Twee de deux mille passages. Dans le monodépôt, `composer bench` l'exécute.
