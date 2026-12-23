<!-- phil-dev source-sha256=de5aee8b940dd26efd5695586bb4a6ffb2fda9e1bfa92b1df5b14691589908ca -->
# Bancs d'essai

## Écrire un banc

Un banc est une classe dans un fichier nommé `*Bench.php`. Chacune de ses méthodes publiques dont le nom commence par
`bench` est un sujet. La classe n'a aucune interface à implémenter ; son constructeur n'a aucun argument obligatoire.

Huit attributs de `Phil\Bench\Attribute` règlent la mesure d'un sujet. Chacun se met sur la méthode ou sur la classe :
celui de la méthode remplace celui de la classe, qui remplace celui d'une classe parente.

| Attribut | Règle | Défaut |
|---|---|---|
| `Revs(1000)` | Les appels d'une itération ; son temps est divisé par eux | 100 |
| `Iterations(5)` | Les mesures, chacune dans son propre processus | 5 |
| `Warmup(1)` | Les appels faits avant le départ du chronomètre, dans chaque processus | 1 |
| `ParamProviders('sizes')` | Les méthodes qui fournissent les jeux de paramètres | aucune |
| `BeforeMethods('setUp')` | Les méthodes appelées avant l'échauffement | aucune |
| `AfterMethods('tearDown')` | Les méthodes appelées après la mesure | aucune |
| `Groups('doctrine')` | Les groupes que `--group` choisit | aucun |
| `WorkerMode('reset')` | Un seul processus répond à plusieurs requêtes ; voir [Mode *worker*](#mode-worker) | aucun |

Les attributs de méthodes et de groupes prennent plusieurs noms : `#[Groups('ddd', 'doctrine')]`.

Une annotation de PHPBench restée dans un docblock, comme `@Revs(1000)`, est refusée : l'ignorer mesurerait le sujet
avec d'autres réglages que ceux qu'il montre. La configuration commune de Rector de phil/dev-tools écrit ces annotations
en attributs, dans les classes nommées `*Bench`.

### Jeux de paramètres

Un fournisseur est une méthode publique, statique ou non, qui rend un tableau ou un générateur de tableaux, chacun
avec un nom. Le sujet et ses méthodes d'avant et d'après reçoivent le jeu comme seul argument. Avec plusieurs
fournisseurs, le sujet est mesuré avec chaque combinaison de leurs jeux, fusionnés, et nommée `small,cached`.

Chaque processus redemande les jeux au fournisseur au lieu de les recevoir : un jeu peut donc contenir une fermeture
ou une connexion. Un fournisseur donne ainsi les mêmes noms à chaque fois ; une valeur aléatoire prend une graine
fixe.

### Requêtes SQL

Un banc qui implémente `Contract\CountsQueries` donne le nombre de requêtes envoyées depuis sa création. Le compte est lu
avant et après les appels mesurés : les requêtes de la préparation et de l'échauffement n'y sont pas.

```php
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Phil\Bench\Contract\CountsQueries;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\DevTools\Testing\Query\QueryLog;

final class ProductListBench implements CountsQueries
{
    private readonly QueryLog $log;

    private readonly ProductList $products;

    public function __construct()
    {
        $this->log = new QueryLog();
        $configuration = new Configuration()->setMiddlewares([new QueryCountingMiddleware($this->log)]);
        $this->products = new ProductList(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => 'var/bench.db'], $configuration));
    }

    public function benchFirstPage(): void
    {
        $this->products->page(1);
    }

    public function queryCount(): int
    {
        return $this->log->count();
    }
}
```

Le paquet n'apporte aucun *middleware*. L'exemple emploie `QueryCountingMiddleware` et `QueryLog`, de phil/dev-tools ; un
journal du projet compte aussi bien. Le compte a un coût, mesuré avec le sujet.

### Mode *worker*

Sous FrankenPHP en mode *worker*, un seul processus PHP répond à une requête après l'autre. `WorkerMode` mesure un sujet
de cette façon : chaque appel est une requête, et `Revs` dit combien sont mesurées dans chaque processus.

```php
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\WorkerMode;
use RuntimeException;

final class HomePageBench
{
    private readonly TestKernel $kernel;

    public function __construct()
    {
        $this->kernel = new TestKernel();
    }

    #[Revs(200)]
    #[WorkerMode(reset: 'reset', tenants: ['north', 'south'])]
    public function benchHomePage(array $parameters, string $tenant): void
    {
        $page = $this->kernel->get('/', $tenant);

        if (!str_contains($page, $tenant)) {
            throw new RuntimeException('The page of another tenant was served.');
        }
    }

    public function reset(): void
    {
        $this->kernel->resetServices();
    }
}
```

- `reset` nomme la méthode appelée après chaque requête, échauffement compris ; les cycles sont ensuite ramassés. Un
  visiteur n'attend ni l'un ni l'autre, et aucun des deux n'est chronométré.
- Avec `tenants`, les requêtes vont à chaque locataire à tour de rôle, et le sujet reçoit le locataire après son jeu de
  paramètres. L'échauffement sert chaque locataire autant de fois qu'il le dit. Un sujet qui sert les données d'un autre
  locataire lève une exception, comme ci-dessus : un banc qui mesure une mauvaise page ne prouve rien.
- La mémoire retenue est ce qu'une requête laisse dans le processus, en moyenne : au-dessus de zéro avec assez de
  requêtes, quelque chose grossit de l'une à l'autre, et le *worker* finit par manquer de mémoire.

Aucun serveur n'est démarré : le sujet est le code qui répond, sans le réseau. `phil-dev bench:worker`, de phil/dev-tools,
mesure une page servie par FrankenPHP lui-même.

## Comment un sujet est mesuré

Pour chaque itération, un nouveau processus PHP :

1. charge le fichier d'amorçage, puis le fichier du banc, et crée le banc ;
2. appelle les `BeforeMethods`, puis le sujet autant de fois que le dit l'échauffement ;
3. ramasse les cycles perdus et remet à zéro la mémoire de pointe ;
4. lit `hrtime()`, appelle le sujet autant de fois que le dit `Revs`, et relit `hrtime()` ;
5. lit la mémoire de pointe, puis appelle les `AfterMethods`.

Ce que le banc affiche est jeté. Xdebug est éteint dans le processus. Une exception, une erreur fatale, `exit()` ou un
processus qui dépasse son délai n'échoue que ce sujet : la mesure des autres continue, et la commande finit avec le
statut 1.

Le temps comprend la boucle et l'appel, quelques nanosecondes par appel. L'horloge de certaines machines n'avance que
chaque microseconde : donnez à un sujet rapide assez d'appels pour qu'une itération dure une milliseconde ou plus.

En mode *worker*, l'étape 4 lit le chronomètre autour de chaque requête, et additionne les temps des requêtes seules.

## Ce que disent les nombres

| Nombre | Sens |
|---|---|
| Mode | Le temps autour duquel les itérations sont les plus denses, estimé par des noyaux gaussiens comme le fait PHPBench. Un processus lent déplace la moyenne, et presque pas le mode. |
| Écart relatif | L'écart type des itérations, en pourcentage de leur moyenne. |
| Mémoire de pointe | La plus haute pointe des itérations, pendant que le sujet tournait : ce que le banc garde y est compté, une pointe atteinte par sa préparation ne l'est pas. |
| Requêtes (*Queries*) | Les requêtes SQL d'un appel, pour un banc qui les compte. |
| Mémoire retenue (*Retained*) | La mémoire qu'une requête laisse dans le processus, en mode *worker*. |

Quand l'écart relatif dépasse le seuil, la série entière est mesurée de nouveau, jusqu'à `--retries` fois, et la plus
stable est gardée. Un résultat encore au-dessus du seuil est marqué instable : fermez ce qui tourne d'autre sur la
machine, ou augmentez les appels. Seules des séries entières sont remplacées, jamais une itération seule, ce qui
ferait paraître la machine plus calme qu'elle ne l'était.

## La commande

```sh
vendor/bin/phil-bench run [paths...]
```

Les chemins sont des dossiers, où sont cherchés les fichiers `*Bench.php` hors de `vendor` et de `node_modules`, ou des
fichiers ; `tests` par défaut.

| Option | Rôle | Défaut |
|---|---|---|
| `--bootstrap` | Le fichier que chaque processus charge en premier | `vendor/autoload.php` |
| `--filter` | Seulement les sujets dont le nom, avec sa classe et son jeu, contient ce texte, sans égard à la casse | |
| `--group` | Seulement les sujets de ce groupe ; peut se répéter | |
| `--revs`, `--iterations`, `--warmup` | Remplacent les attributs de tous les sujets | |
| `--threshold` | L'écart relatif, en pourcentage, au-dessus duquel une série est mesurée de nouveau | 5 |
| `--retries` | Combien de séries de plus un sujet instable peut prendre | 2 |
| `--timeout` | Les secondes qu'un processus peut prendre | 60 |
| `--ini` | Un réglage de `php.ini` pour chaque processus, écrit `nom=valeur` ; peut se répéter | |
| `--baseline` | Garder les temps comme référence de cette machine | |
| `--compare` | Comparer les temps à cette référence | |
| `--tolerance` | Pour `--compare` : le changement du mode, en pourcentage, qui n'en est pas un | 5 |
| `--storage` | Le dossier des références, à laisser hors du dépôt | `var/bench` |
| `--format` | `table`, un tableau par classe dès qu'elle est mesurée, ou `json` | `table` |

`--revs=1 --iterations=1 --warmup=0` vérifie vite que chaque banc fonctionne encore. En mode *worker*, `--revs` est
porté au nombre de locataires, car il faut une requête à chacun. OPcache est éteint en ligne de commande, sauf si
`php.ini` dit autre chose : `--ini=opcache.enable_cli=1` mesure avec lui.

Le statut est 0 quand chaque sujet a été mesuré, 1 quand l'un d'eux a échoué ou régressé, 2 quand une option est
invalide ou que la référence ne peut pas servir.

## Comparer à une référence

```sh
git switch main && vendor/bin/phil-bench run --baseline
git switch my-branch && vendor/bin/phil-bench run --compare
```

Une mesure de temps appartient à la machine qui l'a prise : la référence est un fichier au nom de la machine. La machine
est reconnue par une empreinte de son nom d'hôte. Un conteneur en a un nouveau à chaque démarrage : nommez-le par la
variable `PHIL_BENCH_MACHINE`.

Chaque ensemble de réglages `--ini` a sa propre référence : donnez à `--compare` les mêmes qu'à `--baseline`. Une
exécution remplace les sujets qu'elle a mesurés, et garde les autres. Quand la version de PHP a changé, `--compare` refuse
la référence, et `--baseline` la remplace en entier : mesurez de nouveau tous les sujets.

Un sujet est plus lent, ou plus rapide, quand deux conditions sont réunies :

1. le test de Mann-Whitney trouve moins d'une chance sur vingt que les deux séries soient aussi éloignées si rien n'avait
   changé. Il compare les rangs des temps, exactement, et ne suppose rien de leur distribution ;
2. le mode a bougé de plus que la tolérance : une machine qui s'est réchauffée entre deux exécutions déplace un peu tous
   les temps.

Trois itérations contre trois ne peuvent rien prouver, quels que soient les temps : `--baseline` et `--compare`
portent à cinq les sujets qui en ont moins. `--iterations` l'emporte quand même ; sous quatre de chaque côté, le
verdict est « too few iterations ». Avec des centaines de sujets, un sur vingt peut passer le test par hasard :
mesurez de nouveau un sujet douteux, avec `--filter` et `--iterations=20`.

Une requête SQL de plus est une régression quels que soient les temps : un compte n'a pas de bruit. Un sujet absent de la
référence est mesuré sans verdict.

## JSON

`--format=json` écrit un seul document sur la sortie standard, à garder à côté d'une décision ou à lire d'un script : la
date, la machine, l'environnement, les unités, et pour chaque sujet ses statistiques, ses temps dans l'ordre des mesures
et sa comparaison. Les échecs sont listés à part. Les erreurs qui empêchent l'exécution vont sur la sortie d'erreur.

## Budgets dans PHPUnit

Une comparaison demande une machine au repos ; un budget est vérifié avec les tests, partout :

```php
use Phil\Bench\PHPUnit\BenchmarkBudgets;
use Phil\Bench\PHPUnit\Budget;
use PHPUnit\Framework\TestCase;

final class ProductListBudgetTest extends TestCase
{
    use BenchmarkBudgets;

    public function testAPageStaysWithinItsBudget(): void
    {
        self::assertWithinBudget(new Budget(queries: 3, peakMemory: 16 * 1024 ** 2), ProductListBench::class, 'benchFirstPage');
    }
}
```

Un `Budget` limite les requêtes SQL d'un appel, la mémoire de pointe en octets, la mémoire qu'une requête retient en
octets, et le temps en millisecondes. Chaque jeu de paramètres du sujet est mesuré dans son propre processus, une
itération, et le message nomme ce qui dépasse. Une limite qui ne peut pas être vérifiée échoue : `queries` demande un banc
qui implémente `CountsQueries`, et `retainedMemory`, un sujet en [mode *worker*](#mode-worker).

Les comptes et la mémoire dépendent peu de la machine. Un temps en dépend : donnez-lui plusieurs fois ce que vous mesurez,
pour attraper un changement d'échelle et non une machine occupée. `RunSettings`, en dernier argument, demande plus
d'itérations. Redéfinissez `benchmarkWorker()` pour d'autres réglages de `php.ini` ou un autre fichier d'amorçage.

## Depuis PHP

```php
use Phil\Bench\BenchmarkFiles;
use Phil\Bench\BenchmarkRunner;
use Phil\Bench\Result;
use Phil\Bench\RunSettings;
use Phil\Bench\Worker\IsolatedWorker;

$runner = new BenchmarkRunner(new IsolatedWorker('vendor/autoload.php'));

foreach ($runner->run(BenchmarkFiles::in(['tests']), new RunSettings(groups: ['doctrine'])) as $outcome) {
    if ($outcome instanceof Result) {
        echo $outcome->variant->name(), ' ', $outcome->series->mode(), " ns\n";
    }
}
```

`Series::times()` donne le temps de chaque itération, dans l'ordre où elles ont été mesurées.
