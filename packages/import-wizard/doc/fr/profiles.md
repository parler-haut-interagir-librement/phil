<!-- phil-dev source-sha256=c858c50845aa591b5528f1a3e12efcb52174c2028f0b73b8e404f779ba14ea0b -->
# Profils

Un `ImportProfile` décrit ce que contient un fichier d'un type importable. C'est une valeur : construite dans le code,
ou relue à partir du JSON qu'elle a écrit.

```php
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\ImportProfile;
use Phil\ImportWizard\Profile\Reference;
use Phil\ImportWizard\Rule\DateOrder;

$profile = new ImportProfile('membership', [
    new Column('email', ColumnType::Email, required: true, aliases: ['courriel', 'e-mail']),
    new Column('club_code', required: true, maxLength: 32, reference: new Reference('club')),
    new Column('level', choices: ['bronze', 'silver', 'gold']),
    new Column('starts_on', ColumnType::Date),
    new Column('ends_on', ColumnType::Date),
], naturalKey: ['email', 'club_code'], rules: [new DateOrder('starts_on', 'ends_on')]);
```

## Types

Le type d'une colonne dit comment une cellule est lue. La cellule est d'abord débarrassée de ses espaces de bordure ;
une cellule vide vaut null.

| Type | Lit | Valeur |
|---|---|---|
| `Text` | n'importe quoi | le texte tel qu'écrit |
| `Integer` | au plus 18 chiffres, un signe facultatif | `int` |
| `Decimal` | des chiffres, un signe et une fraction facultatifs après `.` ou `,` | le texte, avec `.` : aucun chiffre perdu par un nombre à virgule flottante |
| `Boolean` | `1`, `true`, `yes`, `y`, `oui`, `o` et `0`, `false`, `no`, `n`, `non`, quelle que soit la casse | `bool` |
| `Date` | `YYYY-MM-DD`, une date qui existe | `DateTimeImmutable` à minuit UTC |
| `Email` | une adresse d'au plus 254 caractères | l'adresse en minuscules |

## Vérifications

- `required` : une cellule vide est refusée.
- `maxLength` : un texte plus long est refusé, compté en caractères.
- `choices` : une colonne de texte prend l'une des valeurs listées, comparée sans égard à la casse et conservée comme
  listée.
- `reference` : la valeur est la clé naturelle d'un enregistrement du type nommé — voir plus bas.
- `missing` : jusqu'à 32 cellules qui disent que la valeur est inconnue, comparées sans espaces de bordure et sans
  égard à la casse — voir plus bas.

Une colonne a un `header`, celui qu'écrit son gabarit, son nom par défaut, et jusqu'à 32 `aliases`, les autres en-têtes
par lesquels elle est reconnue.

## Valeurs inconnues

Un fournisseur peut écrire `ND` pour une quantité qu'il doit encore confirmer. Les cellules `missing` d'une colonne le
disent pour cette colonne seulement : une colonne `Text` qui n'en a pas garde `ND` comme code de collection, alors que
la quantité de la même ligne est inconnue.

```php
new Column('collection');
new Column('quantity', ColumnType::Integer, missing: ['ND', 'n/a']);
```

Une cellule marquée inconnue est laissée hors des valeurs de la ligne et nommée dans `PlannedRow::$unknown` et
`PreviewLine::$unknown` : l'aperçu affiche « quantité inconnue », et une mise à jour garde la quantité de
l'enregistrement, là où une cellule vide l'effacerait. Une quantité de `0` reste un stock de zéro. Une colonne
obligatoire marquée inconnue est refusée avec `Reason::Unknown`.

## La clé naturelle

La clé naturelle nomme les colonnes obligatoires dont les valeurs identifient un enregistrement. Une ligne dont la clé
correspond à un enregistrement existant met cet enregistrement à jour ; toute autre ligne en crée un. Deux lignes d'un
fichier ayant la même clé ne sont pas écrites toutes les deux : la seconde est refusée, avec la ligne de la première. La
clé de plusieurs colonnes est lue dans l'ordre du profil, ses valeurs en texte — une date en `YYYY-MM-DD`, oui et non
en `1` et `0`.

Une mise à jour porte les colonnes que le fichier met en correspondance, une cellule vide valant null : la cible
efface cette valeur. Les colonnes que le fichier ne met pas en correspondance ne sont pas dans la ligne, et
`PlannedRow::has()` permet de les distinguer, afin que la cible les laisse telles quelles.

## Références

Une colonne dotée d'une `Reference` contient la clé naturelle d'un enregistrement d'un autre type, ou du même type : l'unité
d'une personne, le parent d'une unité. Le planificateur cherche cet enregistrement :

1. dans le fichier, quand la référence vise le type du profil — quelle que soit la ligne, plus haut ou plus bas ;
2. parmi les enregistrements que la cible détient déjà, par `KeyLookup::existing()`.

Une référence introuvable refuse la ligne. Il en va de même d'une ligne qui est son propre parent, d'un cycle de
références — chaque ligne du cycle est refusée, avec la suivante —, et d'une ligne dont l'enregistrement du fichier est
refusé, avec sa ligne. Une référence au type même du profil exige une clé naturelle d'une seule colonne.

## Règles portant sur une ligne

Une `RowRule` vérifie ensemble les cellules d'une ligne, une fois chaque cellule lue sans erreur. `DateOrder` refuse une
date de fin antérieure à sa date de début, quand les deux sont données. Une application ajoute ses propres règles :
voir les [Points d'extension](extension-points.md#règles).

## La correspondance

Une `ColumnMapping` dit quel en-tête d'un fichier remplit quelle colonne. Le planificateur utilise, dans cet ordre, la
correspondance qu'on lui donne, celle que garde le profil, et une supposition pour chaque colonne obligatoire ou
facultative encore sans correspondance parmi les en-têtes encore libres. La supposition compare chaque en-tête au nom
de la colonne, à son en-tête et à ses alias, après normalisation : minuscules, accents des lettres latines retirés,
tout caractère qui n'est ni une lettre ni un chiffre supprimé — `Nom de famille`, `nom-de-famille` et `NOMDEFAMILLE` se
lisent pareil. Un en-tête remplit une colonne ; le premier en-tête qui correspond l'emporte. Un en-tête sans colonne est
ignoré.

```php
$mapping = $plan->mapping->with('Mail pro', 'email')->without('Notes');
$plan = $planner->plan($source, $profile, $target, $mapping);
```

Une colonne obligatoire qu'aucun en-tête ne remplit arrête le plan avec `MappingIncomplete`, dont `columns` les liste :
la personne qui importe choisit leurs en-têtes, et le fichier est planifié de nouveau.

## Une ligne par enregistrement et par groupe

Certains fournisseurs écrivent une ligne par livre et une colonne par dépôt et par champ : `Québec_stock`,
`Lévis_reserved`, `Lévis_stock`, `Québec_reserved`. Un `Pivot` dans le profil lit un tel fichier comme une ligne par
livre et par dépôt : chaque en-tête est coupé à son dernier séparateur, le groupe va sous l'en-tête du pivot, chaque
champ sous le sien.

```php
use Phil\ImportWizard\Profile\Pivot;

$profile = new ImportProfile('stock', [
    new Column('reference', required: true),
    new Column('warehouse', required: true, aliases: ['Dépôt']),
    new Column('quantity', ColumnType::Integer, aliases: ['stock']),
    new Column('reserved', ColumnType::Integer),
], naturalKey: ['reference', 'warehouse'], pivot: new Pivot('Dépôt', ['stock', 'reserved']));
```

Avec `L17,12,1,4,3` sous les en-têtes ci-dessus, le plan a deux lignes pour L17 : 12 en stock et 3 réservés à Québec,
4 et 1 à Lévis. Les groupes et les champs sont comparés repliés : déplacer les colonnes garde les mêmes associations.
Un groupe dont les cellules sont toutes vides sur une ligne ne donne aucune ligne. Chaque ligne est numérotée de
nouveau ; son `origin` garde la ligne du fichier et le groupe. Un fichier qui a déjà l'en-tête et les champs du pivot —
un fichier de lignes refusées — est lu tel quel.

`PivotedRowSource` refuse un fichier sans en-tête de groupe et de champ, et un en-tête qui n'est pas pivoté mais se lit
comme l'en-tête du pivot ou un champ.

## Le total d'un bordereau

Un `Total` nomme une colonne de nombres entiers et le libellé de la ligne qui en déclare le total, `Total des
exemplaires` au bas d'un bordereau de réception. Cette ligne, trouvée par toute cellule qui se lit comme le libellé,
repliée, n'est ni écrite ni refusée : `ImportPlan::$total`, un `TotalCheck`, compare son nombre à la somme de la
colonne sur les lignes écrites.

```php
use Phil\ImportWizard\Profile\Total;

$profile = new ImportProfile('receipt', $columns, ['reference'], total: new Total('quantity', 'Total des exemplaires'));
$check = $plan->total; // 24 computed, 26 declared: difference() is 2, matches() false
```

Une somme vérifie le fichier entier : chaque quantité peut être valide alors que l'une est fausse. Une deuxième ligne de
total est refusée avec `Reason::SecondTotal` ; une ligne de total dont la cellule n'est pas un nombre entier ne déclare
rien, et `difference()` est null.

## Sérialisation

`toArray()` et `toJson()` écrivent le profil — format, type, colonnes, clé naturelle, règles, correspondance, pivot et
total —, et `fromArray()` et `fromJson()` le relisent à l'identique, en refusant des données de mauvaise forme par
une `InvalidProfile` qui nomme le champ. Le JSON est lu jusqu'à 1 Mio et 16 niveaux de profondeur. Une règle
qu'ajoute une application est relue quand on passe sa classe :

```php
$json = $profile->withMapping($plan->mapping)->toJson();
$profile = ImportProfile::fromJson($json, ruleTypes: [ClubSeasonRule::class]);
```

Un profil garde une correspondance d'en-têtes, jamais une valeur d'un fichier.
