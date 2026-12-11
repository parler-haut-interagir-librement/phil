<!-- phil-dev source-sha256=567f00c4c6cbfd75009bc2f31843702507dad3c4852a566dff1621a311c0dd2e -->
# Points d'extension

La bibliothèque en est à ses versions `0.x` : les ports, les objets-valeurs et les exceptions peuvent changer dans une
version mineure, ce que dit le journal des changements. Ils sont destinés à être stables à partir de la version `1.0`.

## Ports

| Port | Implémenté par | Rôle |
|---|---|---|
| `Contract\ImportTarget` | l'application ou le bundle qui possède les enregistrements | écrit les lots d'un type, répond aux recherches |
| `Contract\KeyLookup` | les mêmes, à travers `ImportTarget` | dit quelles clés naturelles d'un type existent |
| `Contract\CurrentValues` | les mêmes, au besoin | donne les valeurs des enregistrements que le fichier met à jour, pour montrer leurs changements |
| `Contract\RowSource` | `CsvRowSource`, ou un adaptateur | donne l'en-tête et les lignes d'un fichier, avec leurs lignes physiques |
| `Contract\RowRule` | `DateOrder`, ou l'application | vérifie ensemble les cellules d'une ligne |

## La cible

Une cible écrit un type importable. `existing()` retourne, parmi les clés qu'on lui donne, celles des enregistrements
d'un type qui existent — son propre type pour les créations et les mises à jour, les types des références pour elles.
`write()` crée et met à jour les lignes d'un lot dans leur ordre, et retourne les erreurs des lignes qu'elle a
refusées, par ligne ; leurs mots ne répètent jamais une valeur de la ligne.

```php
use Phil\ImportWizard\Contract\ImportTarget;
use Phil\ImportWizard\Import\Batch;
use Phil\ImportWizard\Plan\CellError;
use Phil\ImportWizard\Plan\NaturalKey;
use Phil\ImportWizard\Plan\RowAction;

final readonly class UnitTarget implements ImportTarget
{
    public function __construct(private UnitRepository $units)
    {
    }

    public function type(): string
    {
        return 'organisational-unit';
    }

    public function existing(string $type, array $keys): array
    {
        $codes = array_map(static fn (NaturalKey $key): string => $key->parts[0], $keys);
        $found = $this->units->existingCodes($codes); // one query for the chunk

        return array_values(array_filter($keys, static fn (NaturalKey $key): bool => \in_array($key->parts[0], $found, true)));
    }

    public function write(Batch $batch): array
    {
        $errors = [];

        foreach ($batch->rows as $row) {
            if ($this->units->isArchived($row->key->parts[0])) {
                $errors[$row->line] = [CellError::refusedByTarget('code', 'the unit is archived')];

                continue;
            }

            RowAction::Create === $row->action
                ? $this->units->create($row->values)
                : $this->units->update($row->key->parts[0], $row->values); // only the columns $row->has()
        }

        $this->units->flush();

        return $errors;
    }
}
```

Une cible qui implémente aussi `CurrentValues` permet à l'essai à blanc de montrer les champs que change chaque mise
à jour. `current()` reçoit des clés de son propre type, celles des enregistrements que le fichier met à jour, et
retourne leurs valeurs par le texte de la clé, puis par colonne ; une colonne qu'elle omet n'est pas comparée, un
enregistrement qu'elle omet ne montre aucun changement.

```php
public function current(string $type, array $keys): array
{
    $values = [];

    foreach ($this->units->byCodes(array_map(static fn (NaturalKey $key): string => $key->parts[0], $keys)) as $unit) {
        $values[new NaturalKey([$unit->code])->toString()] = ['name' => $unit->name, 'parent_code' => $unit->parentCode];
    }

    return $values;
}
```

Une cible écrit un lot dans une seule transaction quand elle le peut. L'importeur l'appelle depuis la requête ou le
*worker* qui confirme l'importation ; une longue importation est confiée à un *worker* par l'application, avec
l'identifiant du fichier stocké et celui de l'empreinte confirmée, jamais avec les lignes.

## Une importation dans un *worker*

L'application confie une longue importation à Messenger en un seul message, avec l'identifiant du fichier stocké et
l'empreinte confirmée. Son *handler* planifie le fichier de nouveau et passe cette empreinte à `Importer::commit()`, qui
refuse un plan qui a changé depuis l'aperçu.

Une cible qui met un message en file pour chaque enregistrement qu'elle écrit — le courriel de bienvenue de chaque
personne créée, par exemple — distribue ceux d'un lot ensemble par le `BatchDispatcher` de Messenger, plutôt qu'un
`dispatch()` par enregistrement : les transports qui envoient plusieurs messages à la fois, Doctrine, Redis, AMQP et
Amazon SQS, font alors une requête par lot. Sur Doctrine et SQLite, 2 500 messages prennent environ 50 ms par lots
contre environ 1 s un à un (`QueueingBench` de `phil/newsletter-bundle`).

```php
use Symfony\Component\Messenger\BatchDispatcher;

public function write(Batch $batch): array
{
    [$created, $errors] = $this->people->write($batch->rows);
    new BatchDispatcher($this->bus)->dispatch(array_map(static fn (string $id): WelcomePerson => new WelcomePerson($id), $created));

    return $errors;
}
```

Pour les *workers* :

- Donnez aux importations un transport à elles, à part des messages courts qu'une personne attend : une importation de
  20 000 lignes occupe son *worker* pendant des minutes.
- Pour mener plus d'importations à la fois, lancez plusieurs *workers* sur ce transport plutôt que
  `messenger:consume --concurrency`. Dans Symfony 8.2.0, le processus parent de `--concurrency` attend un enfant occupé
  à chacun de ses vidages, de sorte qu'un *handler* de plus de 15 secondes environ le gèle jusqu'à sa fin
  (symfony/symfony#68459) ; et les messages d'un *handler* qui travaille par lots vont tous au même enfant, qui n'y
  gagne rien.
- Fixez `--time-limit` plus long que l'importation la plus lente : un *worker* le vérifie entre les messages, jamais
  pendant l'un d'eux.

```sh
php bin/console messenger:consume import --time-limit=3600
```

### Une importation traitée deux fois

Messenger livre un message au moins une fois. Un *worker* arrêté pendant une importation n'acquitte jamais son message,
qui passe à un autre *worker* : sur Doctrine et Redis une fois `redeliver_timeout` écoulé, tout de suite sur RabbitMQ.
Une importation plus longue que `redeliver_timeout` est même confiée à un second *worker* pendant que le premier
l'écrit encore. `Importer::commit()` vérifie le plan, pas s'il a déjà été écrit : le *handler* du message d'importation
s'en garde donc :

- fixez le `redeliver_timeout` du transport des importations au-dessus de la plus longue importation ;
- prenez un verrou de `symfony/lock` nommé d'après l'importation, sans attente, pour qu'un doublon qui tourne en même
  temps n'écrive rien, avec une durée de vie au-dessus de la plus longue importation ;
- marquez l'importation faite une fois confirmée, et vérifiez la marque d'abord, pour qu'un message livré de nouveau
  plus tard n'écrive rien non plus ; une cible qui écrit chaque enregistrement sous un identifiant tiré de la ligne
  supporte le reste.

```php
use Symfony\Component\Lock\LockFactory;

public function __invoke(RunImport $message): void
{
    $lock = $this->locks->createLock('import.'.$message->importId, 3600.0);

    if (!$lock->acquire()) {
        return; // another worker runs this import
    }

    try {
        if ($this->imports->isDone($message->importId)) {
            return;
        }

        $result = $this->importer->commit($this->plans->of($message->importId), $this->target, $message->fingerprint);
        $this->imports->done($message->importId, $result);
    } finally {
        $lock->release();
    }
}
```

## Les cibles à écrire

Ces cibles appartiennent aux bundles qui possèdent les enregistrements, et s'écrivent là :

- **Cours** — les personnes (`LmsProfiles::people()`) et les inscriptions (`LmsProfiles::enrolments()`) : `existing()`
  répond aux clés `person` et `course` ; `write()` crée les comptes des personnes et leurs inscriptions, avec le rôle
  et les dates.
- **Organisations** — les unités (`LmsProfiles::organisationalUnits()`) : `existing()` répond aux clés
  `organisational-unit` ; `write()` crée et déplace les unités, un parent toujours écrit dans un lot antérieur à celui
  de ses enfants ; le `unit_code` d'une personne reçoit sa réponse des mêmes clés.

- **Questions** — les questions d'une évaluation et d'un sondage : leurs profils et leurs cibles sont écrits dans les
  paquets qui les possèdent, comme le dit [Fichiers de questions](question-files.md).

## Sources

`CsvRowSource` lit le CSV, `SpreadsheetRowSource` une feuille d'un classeur XLSX ou ODS ; `StackedRowSource` lit
plusieurs sources comme une seule et `PivotedRowSource` une source d'une colonne par groupe et par champ. Un adaptateur
lit tout autre format — des lignes venues d'une API — en implémentant `RowSource` : `headers()` retourne les cellules
d'en-tête sans espaces de bordure, `rows()` les `SourceRow` qui suivent, chacune avec la ligne physique que la
personne cherchera, lignes vides comprises, dans l'ordre. Le planificateur lit les lignes une seule fois.

## Règles

Une règle implémente `RowRule` : `check()` reçoit les valeurs d'une ligne par colonne — null pour une cellule vide — et
retourne ses `CellError` ; `name()`, `toArray()` et `fromArray()` la sérialisent avec le profil. Un profil relu avec
`ImportProfile::fromArray($data, ruleTypes: [MyRule::class])` la connaît.

## Options

- `Column` : type, obligatoire, en-tête, alias, longueur, choix, référence, marques d'inconnu.
- `ImportProfile` : type, colonnes, clé naturelle, règles, correspondance, pivot, total.
- `CsvDialect` : délimiteur, guillemet, encodage, marque d'ordre des octets, protection des formules.
- `SourceLimits` : octets, lignes, cellules par ligne, cellules du fichier.
- `Importer` : la taille d'un lot.
