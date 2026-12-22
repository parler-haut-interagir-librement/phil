<!-- phil-dev source-sha256=1096bbbf6c86cfb74e2b68eb8ee7132fe4f92c1f9b8f8689cb801a31ac92d9d4 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Attribute\Revs`, `Attribute\Iterations`, `Attribute\Warmup` | Combien de fois un sujet est appelé et mesuré. |
| `Attribute\ParamProviders`, `Attribute\BeforeMethods`, `Attribute\AfterMethods` | Les méthodes qui fournissent les jeux de paramètres, préparent et nettoient. |
| `Attribute\WorkerMode` | Mesure le sujet comme une page servie par un processus qui dure, pour chaque locataire à tour de rôle. |
| `Attribute\Groups` | Les groupes d'un sujet. |
| `BenchmarkFiles` | Les fichiers `*Bench.php` sous des dossiers ; `in()`. |
| `BenchmarkRunner` | Mesure les fichiers l'un après l'autre et rend chaque issue ; `run()`, `measure()`. |
| `RunSettings` | Ce qu'une exécution choisit, remplace dans les attributs, et accepte comme stable. |
| `Variant` | Un sujet avec un de ses jeux de paramètres, et ses réglages ; `name()`, `with()`. |
| `Result` | La série la plus stable d'une variante, combien il en a fallu, et si elle est stable. |
| `Failure` | Un fichier ou une variante qui n'a pas pu être mesuré, et pourquoi. |
| `Series` | Les itérations d'une variante ; `times()`, `mode()`, `mean()`, `relativeDeviation()`, `peakMemory()`, `queries()`, `retainedMemory()`. |
| `Measurement` | Une itération : ses nanosecondes, ses appels, sa mémoire de pointe, ses requêtes et sa mémoire retenue. |
| `Comparison`, `Verdict` | Une série face à sa référence : le changement du mode, la probabilité, le verdict ; `isRegression()`, `sendsMoreQueries()`. |
| `MannWhitney` | Le test exact sur les rangs de deux listes de temps ; `pValue()`, `lowestPValue()`. |
| `Statistics` | La moyenne, l'écart relatif et le mode d'une liste de temps. |
| `Contract\CountsQueries` | Un banc qui sait combien de requêtes SQL il a envoyées. |
| `Contract\Report` | Présente les issues d'une exécution à mesure qu'elles arrivent. |
| `Contract\Worker` | Liste ce qu'un fichier mesure, et le mesure une fois. |
| `Worker\IsolatedWorker` | Celui qui démarre un processus PHP à chaque appel. |
| `Worker\InProcessWorker` | Celui qui mesure dans le processus courant, pour un débogueur. |
| `PHPUnit\Budget`, `PHPUnit\BenchmarkBudgets` | Ce qu'un appel peut coûter au plus, et le trait qui le vérifie dans un test. |
| `Report\TableReport`, `Report\JsonReport`, `Report\Format` | Les deux rapports, et le nom de chacun. |
| `Report\BaselineStore` | La référence de cette machine ; `save()`, `load()`. |
| `Report\Environment` | La machine, la version de PHP et les réglages d'une exécution ; `current()`. |
| `Command\RunCommand` | La commande `run` de `phil-bench`. |
| `Exception\BenchExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidBaseline` | Une référence absente, illisible, ou d'un autre environnement. |
| `Exception\InvalidBenchmark` | Un banc qui ne peut pas être mesuré tel qu'il est écrit. |
| `Exception\InvalidSetting` | Un réglage hors de ses bornes, ou un chemin qui n'existe pas. |
| `Exception\WorkerFailed` | Un processus fini sans réponse, ou qui a répondu par une erreur. |
