<!-- phil-dev source-sha256=3a48b0609a6ede222096f1a7265d1ac34a5758365ff80781f1aae7372a392c95 -->
# Gabarits

Avec Twig, deux fonctions lisent les champs personnalisés d'un enregistrement :

| Fonction | Donne |
|---|---|
| `custom_field_set(schema, categories = [], chosen = [])` | Le `FieldSet` d'un enregistrement du schéma, avec les trousses de ses catégories et celles qui sont choisies. |
| `custom_field_values(field_set, stored, audience = 'public')` | Les valeurs que la personne de la requête voit, une liste de `ShownValue`, dans l'ordre d'affichage. |

```twig
{% set fields = custom_field_set('course', [course.category]) %}

{{ include('@PhilCustomFields/values.html.twig', {values: custom_field_values(fields, course.fields)}) }}
```

`custom_field_values()` relit les valeurs stockées avec le validateur de la bibliothèque, formules calculées, et garde
les valeurs que la personne voit pour l'audience — les champs publics, les champs restreints dont elle détient la
permission et, pour l'audience du personnel, les champs internes —, les valeurs vides étant écartées. Un secret n'y est
jamais. Une audience autre que `public` et `staff` est une erreur d'exécution de Twig. L'audience du personnel exige la
permission du personnel, comme dans les formulaires : voir [Visibilité](visibility.md).

Chaque `ShownValue` a le `field` — son `label`, son `type`, sa `section` — et la `value`, typée par son champ : une
chaîne pour un texte, un choix, un décimal (`"12.50"`) et une date (`"2026-11-29"`), un entier, un booléen, une liste de
chaînes pour un choix multiple, et un entier, un nombre à virgule flottante ou un booléen pour une formule.

## Une définition qui a changé

Les valeurs ont été vérifiées quand on les a écrites ; la définition a pu changer depuis. Une valeur que la définition
refuse maintenant — un choix retiré, une borne resserrée —, ou dont elle n'a plus la clé, est écartée plutôt que
montrée. Quand une valeur obligatoire manque alors, les formules ne sont pas calculées et sont écartées, les autres
valeurs restant.

## Le gabarit des valeurs

`@PhilCustomFields/values.html.twig` montre les valeurs en liste de description par section, dans un
`<div class="custom-fields">`, la section en titre : le libellé du champ comme terme, la valeur comme description, un
booléen comme « Yes » ou « No » du domaine de traduction `phil_custom_fields`, un choix multiple joint par des virgules.
`heading_level` fixe le niveau des titres de section, 3 par défaut :

```twig
{{ include('@PhilCustomFields/values.html.twig', {values: values, heading_level: 2}) }}
```

Les dates et les nombres sont montrés tels que stockés ; un gabarit à vous les formate avec les filtres de
`twig/intl-extra`.

## En PHP

`FieldValues` donne les mêmes valeurs à un contrôleur, à un flux ou à une exportation :

```php
use Phil\CustomFields\Audience;
use Phil\CustomFieldsBundle\Application\FieldValues;

$values->shown($fieldSet, $course->fields, Audience::Public);  // list<ShownValue>, what a page shows
$values->read($fieldSet, $course->fields);                      // every value that is not secret, by key
$values->validate($fieldSet, $request->toArray());              // Validation, for an API
```
