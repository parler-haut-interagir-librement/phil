<!-- phil-dev source-sha256=4e956051215b7c401c72931b7bb56b17470f0da22f7fdc117c5941cb9a327979 -->
# Points d'extension

Le paquet est en `0.x` : son API n'est stable qu'à partir de sa version 1.0. D'ici là, une version mineure peut la
changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Accepter des archives plus petites ou plus grosses | Passez un `Limits` à `ZipReader` |
| Borner un fichier de plus près | Passez `maxBytes` à `read()` ou à `chunks()` |
| Vérifier un chemin que nomme un manifeste | Appelez `EntryPath::check()` ou `isSafe()` |
| Dire un refus dans la langue d'une personne | Traduisez l'`ArchiveProblem` |

Aucune interface n'est là pour être remplacée : vous donnez une archive, et la bibliothèque donne ses fichiers.
