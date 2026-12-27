<!-- phil-dev source-sha256=0a587396762a95729875adb598b33770eda4086a1d731f3fdd08b097952dcfec -->
# Champs

Un `Field` a une clé, un type et un libellé, et des options qui conviennent à son type. La clé est faite de lettres
minuscules, de chiffres et de `_`, commence par une lettre et compte 63 caractères au plus : elle nomme la valeur dans
un enregistrement et dans les formules. `and`, `or`, `not`, `true`, `false` et `null` sont refusés comme clés.

| Option | Rôle |
|---|---|
| `required` | Un champ sans valeur est une violation, sauf s'il a une valeur par défaut. |
| `default` | La valeur d'un champ laissé vide, lue selon le type du champ à sa construction. |
| `choices` | Les valeurs d'un champ à choix ou à choix multiple, dans l'ordre d'affichage, chacune une seule fois, de 1 à 1 000. |
| `min`, `max` | Les bornes du type, ci-dessous. |
| `scale` | Les décimales d'un champ décimal et du résultat d'une formule, de 0 à 10 ; 2 par défaut. |
| `formula` | Ce que calcule un champ à formule : voir [Formules](formulas.md). |
| `visibility`, `permission` | Qui voit la valeur : voir [Visibilité](visibility.md). |
| `section` | Le groupe où le champ s'affiche, pour les formulaires de l'application. |
| `shownWhen` | La valeur d'un autre champ qui montre celui-ci : voir [Conditions](#conditions). |
| `removedIn` | La version de l'application qui retire le champ : voir [Champs dépréciés](#champs-dépréciés). |

## Types et valeurs

| Type | Entrée acceptée | Gardé comme | `min` et `max` |
|---|---|---|---|
| `Text` | une chaîne UTF-8 sans saut de ligne ni caractère de contrôle autre que la tabulation | la chaîne | des caractères, 255 au plus par défaut, 65 535 au plus |
| `LongText` | une chaîne UTF-8 ; sauts de ligne et tabulations permis, autres caractères de contrôle refusés | la chaîne | des caractères, 65 535 par défaut, 1 000 000 au plus |
| `Integer` | un entier, ou une chaîne d'au plus 18 chiffres avec un `-` facultatif | un entier | des nombres |
| `Decimal` | une chaîne comme `12.5` ou `-0.25` (au plus 18 chiffres avant le point), un entier ou un flottant fini | une chaîne avec exactement `scale` décimales : `12.50` | des nombres |
| `Boolean` | `true`, `false`, `1`, `0`, `'1'`, `'0'`, `'true'`, `'false'` | un booléen | aucune |
| `Date` | une chaîne `YYYY-MM-DD` d'un jour réel, ou un `DateTimeInterface` | `YYYY-MM-DD` | des dates `YYYY-MM-DD` |
| `Choice` | l'un des choix, comparé exactement | la chaîne | aucune |
| `MultiChoice` | une liste de choix, chacun au plus une fois | la liste, dans l'ordre donné | des nombres de choix |
| `Formula` | rien : une valeur donnée est refusée | le résultat, un entier, un flottant, un booléen ou `null` | aucune |

Un décimal qui a plus de décimales que son échelle est refusé (`too_precise`), sauf si les décimales en trop sont des
zéros : `1.2500` se lit `1.25`. Un zéro négatif se lit zéro. Les dates sont comparées comme des chaînes `YYYY-MM-DD`,
ce qui les trie par jour ; aucun fuseau horaire n'intervient.

## Valeurs manquantes

`null`, `''`, `[]` et une clé omise forment un champ sans valeur : il prend sa valeur par défaut, sinon il vaut `null`,
et un champ obligatoire sans valeur par défaut est une violation `required`. Une valeur par défaut de `''` ou de `[]`
n'est pas une valeur par défaut. Un champ à formule ou secret n'a pas de valeur par défaut.

## Conditions

Un champ qui a une `Condition` n'est montré que si un autre champ de l'ensemble a l'une des valeurs qu'elle nomme :

```php
use Phil\CustomFields\Condition;

$guest = new FieldSet([
    new Field('diet', FieldType::Choice, 'Diet', choices: ['none', 'vegan', 'allergy']),
    new Field('allergy', FieldType::Text, 'Which allergy?', required: true, shownWhen: new Condition('diet', 'allergy')),
]);

$validation = $validator->validate($guest, $input, stored: $entity->fields);
$validation->hidden;                        // ['allergy'] unless the diet is "allergy"
$validation->record()->isShown('allergy');
```

- Les valeurs sont lues comme l'autre champ les lit : `1.5` et `"1.50"` sont donc le même décimal. Pour un choix
  multiple, un seul de ses choix suffit. Un champ sans valeur ne montre rien : une case dont on attend qu'elle soit
  décochée a besoin de son `false`, ou d'une valeur par défaut.
- Un champ caché n'est pas lu. Ce qui est saisi pour lui est ignoré, il n'est jamais une violation, sa valeur est
  `null`, sa valeur par défaut n'est pas prise, et les formules le lisent comme un champ sans valeur. Une formule cachée
  n'est pas calculée.
- Un champ qui dépend d'un champ caché, ou d'un champ dont la valeur est refusée, est caché aussi.
- Donnez dans `stored` les valeurs que l'enregistrement avait, et un champ caché garde la sienne : `stored()` et
  `secrets()` la rendent telle quelle, pour le jour où le champ sera montré de nouveau. Sans elles, la valeur est omise,
  et sauvegarder l'enregistrement la perd.

L'ensemble de champs refuse une condition qui lit un champ inconnu, une formule ou un secret, qui attend une valeur que
l'autre champ n'accepte pas, ou qui dépend d'elle-même, même par d'autres champs. Montrer un champ révèle la valeur dont
il dépend : quand celle-ci est interne ou réservée, le champ a la même visibilité et la même permission, ou est un
secret qui dépend d'un champ interne.

La page montre et cache les champs à mesure que le formulaire est rempli ; le serveur en décide de nouveau à l'envoi.

## Champs dépréciés

`removedIn` nomme la version de l'application qui retire un champ. Le champ fonctionne comme avant, ce qui laisse le
temps de déplacer ses valeurs ; `FieldSet::deprecated()` liste ces champs, pour une migration, une page de réglages ou
un test qui échoue une fois la version sortie :

```php
new Field('fax', FieldType::Text, 'Fax', removedIn: '3.0');
```

La bibliothèque ne compare pas les versions : le texte est à vous. Rendez le champ facultatif, pour que personne n'ait à
remplir une valeur sur le départ.

## Violations

| Code | Quand |
|---|---|
| `required` | Un champ obligatoire sans valeur ni valeur par défaut. |
| `unknown` | Une clé que l'ensemble de champs n'a pas. |
| `invalid` | Une valeur d'un mauvais type ou d'un mauvais format. |
| `too_short`, `too_long` | Moins ou plus de caractères ou de choix que les bornes ; la limite est la borne. |
| `below_minimum`, `above_maximum` | Un nombre ou une date au-delà des bornes ; la limite est la borne. |
| `not_a_choice` | Une valeur qui n'est pas l'un des choix. |
| `duplicate` | Un choix donné deux fois. |
| `too_precise` | Plus de décimales que l'échelle ; la limite est l'échelle. |
| `computed` | Une valeur donnée pour une formule. |

Chaque champ est vérifié et chaque violation est signalée, de sorte qu'un formulaire les montre toutes à la fois.
