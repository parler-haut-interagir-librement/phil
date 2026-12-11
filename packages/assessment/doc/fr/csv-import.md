<!-- phil-dev source-sha256=971fe2754afa166c616ab4f16e1f66ee2ac03156352669724974ba5d618aad84 -->
# Import CSV

Les questions viennent d'un fichier CSV par phil/import-wizard : une ligne par question, selon son identifiant.
`QuestionImportProfile::profile()` est le profil d'import ; `QuestionImportTarget` écrit les lignes dans la banque.

## Le fichier

| Colonne | En-têtes aussi lus | Contient |
|---|---|---|
| `question_id` | `id`, `identifier`, `question id`, `identifiant`, `code` | l'identifiant, obligatoire |
| `type` | `question type`, `kind`, `type de question` | l'un des neuf types, obligatoire |
| `stem` | `question`, `question text`, `text`, `énoncé`, `texte` | l'énoncé, obligatoire ; le texte à trous d'une question à trous |
| `choices` | `options`, `answers`, `choix`, `réponses`, `pairs`, `items` | les choix, les paires `prémisse = cible`, ou les éléments dans le bon ordre, séparés par `\|` |
| `correct` | `correct answer`, `answer`, `right answer`, `bonne réponse`, `réponse`, `solution` | les bonnes réponses du type, ci-dessous |
| `tolerance` | `margin`, `marge`, `tolérance` | la tolérance d'une question numérique |
| `unit` | `unité`, `units` | l'unité d'une question numérique, un symbole de `Unit` comme `m` ou `kg` |
| `equivalent_units` | `equivalent units`, `unités équivalentes` | oui ou non : une question numérique convertit une réponse dans une autre unité de la même grandeur |
| `draw` | `drawn`, `tirage`, `choix tirés` | combien de choix d'un choix unique chaque tentative montre, deux au moins |
| `partial_credit` | `partial`, `partial credit`, `note partielle`, `crédit partiel` | le crédit partiel, la valeur par défaut du type si vide |
| `case_sensitive` | `case`, `casse`, `sensible à la casse` | oui ou non, pour une réponse courte et les trous |
| `feedback` | `rétroaction`, `commentaire`, `explanation`, `explication` | la rétroaction |
| `stimulus` | `passage`, `shared text`, `texte commun` | l'identifiant du stimulus |
| `tags` | `tag`, `étiquettes`, `étiquette`, `category`, `catégorie` | les étiquettes, séparées par `\|` |

Les choix, les prémisses et les éléments reçoivent les identifiants `1`, `2`, `3`… dans leur ordre, les cibles d'une
question d'appariement de même, dans l'ordre où elles apparaissent la première fois.

| Type | `correct` |
|---|---|
| `single_choice`, `multiple_choice` | les numéros des bons choix, séparés par `\|` : `1` ou `1\|3` |
| `true_false` | `true` ou `false`, `vrai` ou `faux` |
| `short_answer` | les motifs acceptés, séparés par `\|`, chacun valant tous les points ou `pattern=50` pour 50 pour cent |
| `numeric` | le nombre attendu, avec un point ou une virgule |
| `cloze` | les textes de chaque trou dans l'ordre, séparés par `\|`, les variantes d'un trou par `;` : `blue;azure\|Paris` |
| `essay` | les consignes des correcteurs |
| `matching`, `ordering` | rien : la cellule `choices` dit tout |

Un texte qui contient `|` ne peut pas s'écrire dans ce fichier : le format d'échange n'a pas cette limite.

## La simulation et l'import

Le profil porte `QuestionRowRule` : dans la simulation, chaque ligne est lue comme une question, et une ligne que la
banque refuserait est refusée dans l'aperçu avec la cellule fautive et la raison, avant que quoi que ce soit soit écrit.

```php
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\Assessment\Import\QuestionImportTarget;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Import\Importer;
use Phil\ImportWizard\Output\RejectedRowsFile;
use Phil\ImportWizard\Plan\ImportPlanner;

$target = new QuestionImportTarget(new QuestionBank($repository));
$source = CsvRowSource::fromFile($path, limits: QuestionImportProfile::limits());
$plan = new ImportPlanner()->plan($source, QuestionImportProfile::profile(), $target);

// Show $plan->preview() and the refused rows; keep $plan->fingerprint with the confirmation.

$result = new Importer()->commit($plan, $target, $confirmedFingerprint);
$toCorrect = RejectedRowsFile::csv($plan, $result->rejections);
```

Un nouvel identifiant devient la version 1 d'une question ; un identifiant déjà dans la banque devient sa version
suivante — une question corrigée, jamais un changement sur place —, et une ligne qui ne diffère pas de la dernière
version n'ajoute rien. Une ligne dont le type diffère de celui de la question déjà là est refusée par la cible.
`RejectedRowsFile` rend les lignes refusées sous forme de fichier CSV, chacune avec sa ligne et ses erreurs, à corriger
et à importer de nouveau.

## Bornes

`QuestionImportProfile::limits()` donne les bornes d'un fichier de questions : 1 Mio, 500 lignes après l'en-tête et 32
cellules par ligne. Un fichier qui les dépasse est refusé en entier par la source, avant qu'aucune ligne soit planifiée ;
`CsvRowSource::fromFile()` lit 1 Mio et un octet au plus, pour qu'un fichier plus gros ne remplisse jamais la mémoire.
Chaque colonne borne aussi ses cellules : un identifiant de 64 caractères, un énoncé, une rétroaction et une cellule
`correct` de 10 000, une cellule `choices` de 20 000, les étiquettes de 1 500.

Un profil relu depuis JSON nomme la règle : passez `[QuestionRowRule::class]` à `ImportProfile::fromJson()`.
