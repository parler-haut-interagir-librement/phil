<!-- phil-dev source-sha256=0ff709c3d900559f8f0c0a0754b0fc23bf68f0959b0fbe8dfb91bcefd50278da -->
# Points d'extension

Le paquet en est à `0.x` : ses types ne sont stables qu'à partir de sa version 1.0. D'ici là, une version mineure peut
les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Laisser les gens filtrer sur quelque chose | Déclarer un `Field` dans la `Syntax` |
| Accepter des noms et des valeurs dans une autre langue | `Field::named()` et `Field::spelled()` |
| Lire des étiquettes entre crochets | Donner `labels: true` à `Syntax` |
| Accepter des recherches plus longues ou plus courtes | Donner des `ParserLimits` à `QueryParser` |
| Dire les problèmes dans une autre langue | Traduire les clés du domaine `phil_search_query` |
| Chercher | Lire la `Query` dans votre dépôt de données ou votre moteur de recherche |

La bibliothèque n'a pas de port : elle ne cherche rien, ne garde rien et ne lit aucune horloge. L'instant présent est un
argument. On ne peut pas ajouter de sorte de champ : déclarez un champ de texte, et lisez sa valeur vous-même.
