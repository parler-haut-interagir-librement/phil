<!-- phil-dev source-sha256=e75cade3d21fbdc7acb787ca21362d99d73c79216c707ca35d8fd8b021428e78 -->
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
    // Ask for a record of the target site: $line->ref, $line->title, $line->pointedBy.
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
| `Held` | Il est sous un élément en erreur, à toute profondeur, et reste dehors avec lui ; `heldBy` est l'élément à corriger. |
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
enregistrement qui n'existe pas lance `InvalidConfiguration`. L'association d'une racine est retenue une fois que le site
a accepté la mise à jour.

Une association est une affirmation de la personne qui importe. Vérifiez qu'elle peut modifier la cible :
`MatchPolicyInterface` est consultée à l'aperçu, puis de nouveau à l'import. Passez la vôtre à l'import, dans
`matchPolicy` ; une association qu'elle refuse lance `InvalidConfiguration`, avant toute écriture. Sans elle, toute
association est acceptée.

## Mise en forme perdue

Un contenu lu de son [fichier Markdown retouché](markdown.md#lire-un-fichier-retouché) entre sans ce que Markdown ne sait
pas écrire. `losingFormatting()` donne les contenus que l'import écrirait ainsi, et leurs constats nomment ce qui est
perdu :

```php
foreach ($preview->losingFormatting() as $line) {
    // Name the content and its issues: $line->title, $line->issues.
}
```

Dans une page, demandez une confirmation avant `import()`. Dans une commande, un avertissement suffit : `import()` ne
demande rien.

## Après l'aperçu

`import()` exécute l'aperçu tel quel : refaites-le si le site cible a pu changer. Un import arrêté à mi-chemin, dont on
refait l'aperçu et l'exécution, reprend où il en était.

Un élément en erreur est laissé de côté, et les éléments placés sous lui sont retenus avec lui, à toute profondeur : une
page n'arrive jamais sans son parent. Corrigez l'élément, puis refaites l'aperçu de l'archive. Nommez les deux avant
l'import :

```php
foreach ($preview->having(Outcome::Held) as $line) {
    // $line->title waits for $preview->line($line->heldBy)->title, whose issues say what to correct.
}
```
