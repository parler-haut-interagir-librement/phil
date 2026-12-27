<!-- phil-dev source-sha256=d3eb971a1da414381557832037100b8f2b5b0b774127dc6b6a426ca7e6af524b -->
# Formulaires

`CustomFieldsType` est le formulaire d'édition des champs personnalisés d'un enregistrement, généré depuis son ensemble
de champs. Ajoutez-le au formulaire de l'enregistrement, sur la propriété qui garde les valeurs stockées :

```php
use Phil\CustomFields\Audience;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;

$builder->add('fields', CustomFieldsType::class, [
    'schema' => 'course',
    'categories' => [$course->category, ...$course->category->ancestors()],
    'audience' => Audience::Staff,
]);
```

## Options

| Option | Valeur par défaut | Effet |
|---|---|---|
| `field_set` | `null` | Le `FieldSet` de l'enregistrement ; ou donnez `schema`. |
| `schema` | `null` | Le nom du schéma de l'enregistrement ; son ensemble de champs est construit avec `categories` et `chosen`. |
| `categories` | `[]` | La catégorie de l'enregistrement et celles au-dessus, pour les trousses qui s'y appliquent. |
| `chosen` | `[]` | Les noms des trousses choisies pour l'enregistrement. |
| `audience` | `Audience::Public` | L'audience de la page, une `Audience` ou `"public"` et `"staff"`. L'audience du personnel exige la permission du personnel : voir [Visibilité](visibility.md). |
| `output` | `"stored"` | Ce que donne une soumission valide : `"stored"`, les valeurs stockées, ou `"record"`, le `Record`. |
| `related` | `[]` | Les enregistrements liés de chaque relation, par nom, pour les agrégats des formules. |

Exactement un de `field_set` et `schema` est donné ; tout autre cas est refusé avec `InvalidOptionsException`.

## Les champs

Le formulaire a un enfant par champ que la personne peut modifier pour l'audience, dans l'ordre d'affichage : les
champs publics, les champs restreints dont la personne détient la permission et, pour l'audience du personnel, les champs
internes et les secrets. Une formule n'est jamais un enfant. L'étiquette de chaque enfant est le libellé du champ, tel
que les administrateurs l'ont écrit, jamais traduit.

| Type | Enfant | Attributs |
|---|---|---|
| Texte | `TextType` | `maxlength` |
| Texte long | `TextareaType` | `maxlength` |
| Entier | `TextType` | `inputmode="numeric"`, `min`, `max` |
| Décimal | `TextType`, la valeur gardée comme chaîne exacte | `inputmode="decimal"`, `min`, `max` |
| Booléen | `CheckboxType` | |
| Date | `DateType`, un seul champ `type="date"`, la valeur une chaîne `YYYY-MM-DD` | `min`, `max` |
| Choix | `ChoiceType`, une liste déroulante avec un choix vide quand le champ est facultatif | |
| Choix multiple | `ChoiceType`, des cases à cocher | |
| Secret, de tout type | `PasswordType`, toujours vide | `autocomplete="off"` |

Un champ est `required` dans le navigateur quand il est obligatoire sans valeur par défaut ; un booléen et un secret ne
le sont jamais.

## Champs conditionnels

Un champ dont la condition (`shownWhen`, dans `phil/custom-fields`) n'est pas remplie est caché. Le formulaire a
toujours son enfant, puisque la valeur dont il dépend peut changer à mesure que le formulaire est rempli : la page
montre et cache sa rangée. La rangée porte ce qu'il faut à un script, `data-shown-when`, la clé du champ dont il dépend,
et `data-shown-when-values`, la liste JSON des valeurs qui le montrent. Le bundle ne fournit aucun script : sans lui,
tous les champs sont affichés.

Un tel champ n'est jamais `required` dans le navigateur, qui refuserait d'envoyer un formulaire pour un champ que
personne ne voit ; le serveur l'exige quand il est montré.

## Une soumission

Les données du formulaire sont les valeurs stockées de l'enregistrement, par clé. À la soumission :

1. les valeurs que le formulaire ne montre pas — un champ interne sur une page publique, un champ restreint dont la
   personne n'a pas la permission, un secret sur une page publique — gardent la valeur qu'elles avaient ;
2. un champ que sa condition cache garde la valeur qu'il avait, quoi qu'on envoie pour lui, et ne refuse jamais le
   formulaire ;
3. un secret laissé vide garde sa valeur ;
4. les valeurs dont l'ensemble de champs n'a plus les clés, et les formules, sont écartées ;
5. le validateur de la bibliothèque vérifie tout l'enregistrement. Chaque violation s'affiche à côté de son champ,
   formulée dans le domaine de traduction `phil_custom_fields`, avec la limite franchie ; la violation d'une valeur que
   le formulaire ne montre pas s'affiche sur le formulaire lui-même, sans nommer le champ. Une valeur qu'un enfant n'a
   pas pu lire — une date qui n'en est pas une — n'affiche que le message de l'enfant.

Une soumission valide donne `Record::stored()`, prêt pour la colonne JSON. Un ensemble de champs avec des champs secrets
a besoin de `output: record`, puisque les valeurs stockées omettent les secrets : le formulaire refuse `output: stored`
pour lui. Le `Record` donne `stored()` pour la colonne et `secrets()` pour un stockage chiffré :

```php
$form = $this->createForm(CustomFieldsType::class, $course->fields + $vault->load($course->id), [
    'schema' => 'course',
    'output' => 'record',
    'audience' => Audience::Staff,
]);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $record = $form->getData();
    $course->fields = $record->stored();
    $vault->store($course->id, $record->secrets());
}
```

## Le thème

Avec TwigBundle, le bundle ajoute `@PhilCustomFields/form/theme.html.twig` aux thèmes de formulaire. Il produit le
rendu des champs regroupés par section, dans l'ordre du premier champ de chaque section : les champs sans section en
lignes, chaque section en `fieldset` dont la `legend` est la section. Les erreurs du formulaire lui-même viennent en
premier quand c'est le formulaire racine ; dans un autre formulaire, sa ligne les montre. La variable `sections` de la
vue énumère les sections, chacune avec son `label` et les clés de ses `children`, pour un thème à vous.
