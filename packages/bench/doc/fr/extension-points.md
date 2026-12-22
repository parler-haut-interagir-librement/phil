<!-- phil-dev source-sha256=8ebe8906eddbe6479aca09ed120d0d3262660115f87c16f561ba928b8770205f -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Mesurer ailleurs, comme dans un conteneur | Implémentez `Contract\Worker`, et passez-le à `BenchmarkRunner` |
| Présenter les résultats autrement | Implémentez `Contract\Report`, ou lisez les issues que rend `BenchmarkRunner::run()` |
| Compter les requêtes SQL d'un banc | Implémentez-y `Contract\CountsQueries` |
| Ajouter la commande à une autre application console | Enregistrez-y `Command\RunCommand` |
