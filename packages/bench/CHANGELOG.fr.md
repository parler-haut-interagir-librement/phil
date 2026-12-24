<!-- phil-dev source-sha256=6baaeda1352320fabc222eb188e23b4cc4523f83dee3928f1403dcef3f11a2ce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/bench` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- La découverte des fichiers `*Bench.php`, et les attributs qui règlent un banc : `Revs`, `Iterations`, `Warmup`,
  `ParamProviders`, `BeforeMethods`, `AfterMethods`, `Groups` et `WorkerMode`. Une annotation de PHPBench restée dans
  un docblock est refusée.
- `IsolatedWorker` : un processus PHP par itération, avec échauffement, `hrtime()` et mémoire de pointe ; une
  exception, une erreur fatale ou un processus qui dépasse son délai n'échoue qu'un sujet.
- `Series` et `Statistics` : le mode des temps, estimé comme le fait PHPBench, leur moyenne et leur écart relatif.
- `BenchmarkRunner` : une nouvelle série entière quand la première est instable, la plus stable étant gardée.
- La commande `phil-bench run`, avec un filtre, des groupes, et des options qui remplacent les attributs ; `--revs`
  laisse une requête à chaque locataire d'un sujet en mode *worker*.
- `Report\TableReport` et `Report\JsonReport` : un tableau par classe, ou un seul document JSON avec `--format=json`.
- `--baseline` et `--compare` : une référence par machine, version de PHP et réglages, comparée par le test exact de
  Mann-Whitney et une tolérance ; une exécution avec d'autres réglages `--ini` ne touche pas à la référence des
  premiers ; les deux portent un sujet à cinq itérations, sans quoi le test ne prouve rien.
- `Contract\CountsQueries` : les requêtes SQL d'un appel, dont la hausse est une régression.
- `WorkerMode` : un seul processus répond à toutes les requêtes, pour chaque locataire à tour de rôle, avec les services
  remis à zéro entre deux ; la mémoire qu'une requête retient est mesurée.
- `PHPUnit\BenchmarkBudgets` et `PHPUnit\Budget` : un test échoue quand un sujet dépasse ses requêtes, sa mémoire ou son
  temps.
