<!-- phil-dev source-sha256=f882ca807b402306d5f4681070a792cdcd40f12e739c15317e1adf3f61d530dd -->
# Import

```php
use Phil\ContentArchive\ArchiveImporter;
use Phil\ContentArchive\Matches;
use Phil\ContentArchive\Outcome;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;

$importer = new ArchiveImporter($targetSite, $identities, $models, $currentContents);
$rules = Rules::defaults()->withKind('author', Strategy::Attach);
$preview = $importer->preview($archive, $rules);

foreach ($preview->having(Outcome::Missing, Outcome::Absent) as $line) {
    // Demandez un enregistrement du site cible : $line->ref, $line->title, $line->pointedBy.
}

$matches = Matches::none()->with(new ItemRef('author', 'ana'), '7');
$report = $importer->import($importer->preview($archive, $rules, $matches));
```

`$targetSite`, `$identities` et `Rules` sont ceux de `phil/content-transfer`. L'aperçu n'écrit rien.

## Résultats

| Résultat | Ce que devient l'élément |
|---|---|
| `Created` | Il est créé. |
| `Updated` | Déjà reçu, il est mis à jour ; `changes` donne les champs qu'un lecteur voit changer. |
| `Unchanged` | Déjà reçu, rien de visible ne change : il est laissé tranquille. |
| `Kept` | Déjà reçu, il reste comme le site cible l'a, selon les règles. |
| `Linked` | C'est un enregistrement du site cible, vers lequel pointent les liens. |
| `Skipped` | Il est laissé de côté, selon les règles. |
| `Missing` | Il devait être rattaché, mais le site cible n'a pas cet enregistrement. |
| `Absent` | Un contenu pointe vers lui, mais il n'est ni dans l'archive ni sur le site cible. |
| `Invalid` | Il est en erreur et reste dehors ; `issues` dit pourquoi. |
| `Unreached` | Il est dans l'archive, mais aucun élément importé n'y mène. |

Pour un élément manquant ou absent, `pointedBy` nomme les contenus dont les liens seront brisés.

`Updated` donne ses changements, et `Unchanged` existe, seulement si l'import reçoit un `CurrentContentsInterface`, qui
lit les contenus du site cible. Un élément média est toujours mis à jour : ses octets ne sont pas comparés. Un élément qui
pointe vers un autre que l'import crée l'est aussi, même sans changement à montrer : ses liens mènent alors au nouvel
enregistrement.

## Associations

`Matches` nomme l'enregistrement du site cible qui tient lieu d'un élément : le compte d'un auteur, un terme, une page que
l'archive ne contient pas. Les liens pointent vers l'enregistrement, qui n'est pas écrit, et l'association est retenue
pour la prochaine archive. Pour une racine de l'archive, l'enregistrement est plutôt mis à jour. Une association avec un
enregistrement qui n'existe pas lance `InvalidConfiguration`.

## Mise en forme perdue

Un contenu lu de son [fichier Markdown retouché](markdown.md#lire-un-fichier-retouché) entre sans ce que Markdown ne sait
pas écrire. `losingFormatting()` donne les contenus que l'import écrirait ainsi, et leurs constats nomment ce qui est
perdu :

```php
foreach ($preview->losingFormatting() as $line) {
    // Nommer le contenu et ses constats : $line->title, $line->issues.
}
```

Dans une page, demandez une confirmation avant `import()`. Dans une commande, un avertissement suffit : `import()` ne
demande rien.

## Après l'aperçu

`import()` exécute l'aperçu tel quel : refaites-le si le site cible a pu changer. Un import arrêté à mi-chemin, dont on
refait l'aperçu et l'exécution, reprend où il en était.

Un élément en erreur est seulement laissé de côté : les éléments placés sous lui sont importés quand même, et pointent vers
un parent qui n'est pas là. Regardez `having(Outcome::Invalid)` avant l'import.
