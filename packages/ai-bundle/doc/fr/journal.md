<!-- phil-dev source-sha256=2bf110018eb7778169c4fe68a776678d53011efabf1e353ef89c18e9820bd6f1 -->
# Le journal

## Ce qui est enregistré

Chaque tâche qui a atteint le modèle occupe une ligne de `phil_ai_journal` :

| Colonne | Signification |
|---|---|
| `id` | L'identifiant de la tâche, un UUID v7, qui est aussi celui de la suggestion |
| `kind` | La sorte de tâche |
| `output` | Ce qu'elle a demandé : `text`, `structured`, `image` ou `speech` |
| `subject` | Le sujet à qui la tâche a été facturée, comparé octet par octet |
| `platform`, `model` | L'endroit où elle s'est exécutée |
| `key_source` | `application` ou `user` |
| `outcome` | `running` d'avant l'appel jusqu'à sa fin, puis `succeeded` ou `failed` |
| `input_tokens`, `output_tokens` | Les jetons comptés par la plateforme; 0 pour une tâche en cours ou échouée |
| `cost_micros`, `currency` | Le coût tiré de la liste de prix |
| `started_at`, `duration_ms` | Le début de l'appel, et sa durée |
| `decision`, `decided_at` | `pending`, `accepted`, `edited` ou `rejected`, et le moment de la décision |

Une tâche refusée avant son appel (sorte inconnue, invite manquante, aucune clé, quota atteint) n'est pas journalisée.

La ligne est écrite avant l'appel, et la fin de la tâche s'écrit par-dessus : une ligne qui reste `running` est une tâche
dont le processus est mort. N'exécutez pas une tâche dans une transaction à vous : tant qu'elle n'est pas validée, aucun
autre processus ne voit la ligne, et un effacement la manquerait.

## Ce qui n'est jamais enregistré

L'invite, ses paramètres, la réponse, la clé de la personne, le propriétaire : rien de cela n'atteint le journal, ni
aucun message d'exception du bundle. Ce qu'une personne a écrit et ce qu'un modèle a proposé appartiennent à
l'application, qui les garde avec le texte auquel ils s'appliquent, ou nulle part.

## Coûts

La liste de prix donne à chaque modèle son prix en millionièmes de la devise configurée, par million de jetons lus et
par million de jetons écrits, et par appel pour un modèle qui facture à l'image ou à la requête. Le coût d'une tâche est
arrondi au millionième supérieur. Un modèle sans prix coûte 0, ce qui est utile pour un modèle local. Le journal garde la devise de chaque ligne, et les totaux additionnent les coûts
par devise.

## Totaux

```php
$totals = $tasks->totals('project-42', new DateTimeImmutable('first day of this month midnight'), new DateTimeImmutable('first day of next month midnight'));

$totals->tasks;        // tasks that ended, started in the span
$totals->failed;       // of which failed
$totals->tokens;       // Tokens: input and output
$totals->costs;        // ['USD' => 1234567], micros by currency
$totals->decisions;    // ['pending' => 1, 'accepted' => 7, 'edited' => 3, 'rejected' => 2]
```

La période va de son début inclus à sa fin exclue. Le stockage du journal les additionne : le journal Doctrine
exécute une seule requête groupée par résultat, décision et devise, sur l'index du sujet et du début, quel que soit le
nombre de lignes, et le journal en mémoire additionne ses entrées.

## Effacement

```php
$tasks->erase('project-42');   // how many rows were forgotten
```

Quand le compte ou le projet que nomme un sujet est fermé, `erase()` retire son journal et tout ce que le quota a compté
pour lui : jetons, budget et tâches. Un sujet qui continue retrouverait un quota entier : appelez-le quand le compte ou
le projet ne peut plus rien exécuter.

Une tâche encore en cours quand son sujet est effacé n'écrit plus rien à son nom : sa ligne n'est plus là, ce que sa fin
constate en une seule étape atomique. Sa suggestion est retournée quand même, et décider d'elle lève
`UnknownSuggestion`. Ce qu'elle a dépensé compte encore dans le plafond de l'application.

Avec `phil/privacy-bundle`, le journal et le quota sont son module `ai`, qui exporte et efface ce qui concerne une
personne ([Demandes de vie privée](transparency.md#demandes-de-vie-privée)).

## Les sujets se comparent octet par octet

`Alice`, `alice` et `alice ` sont trois sujets. Sur MySQL et MariaDB, dont les collations par défaut confondent casse et
accents et dont `utf8mb4_bin` complète par des espaces, `Doctrine\ExactSubjectListener` associe `subject` en
`utf8mb4_0900_bin` sur MySQL 8.0.17 et suivants et en `utf8mb4_nopad_bin` sur MariaDB. Les autres plateformes comparent
déjà les chaînes exactement. Une entrée que la base rend pour un autre
sujet n'est jamais listée, exportée ni effacée, quelle que soit la collation ; les totaux, additionnés par la base,
s'en remettent à la seule collation de la colonne.
