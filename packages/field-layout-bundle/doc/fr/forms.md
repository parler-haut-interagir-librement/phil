<!-- phil-dev source-sha256=8d45c6ff457c54392b80d77b0d73edd62be420df3230f3dc7f7bebb88a226a57 -->
# Formulaires

`FieldLayoutType` construit un formulaire d'édition à partir d'une mise en page : un enfant par placement, nommé par sa
poignée, disposé dans les onglets et les rangées de la mise en page, avec le libellé, la consigne, l'astuce et
l'avertissement de son placement.

```php
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\NotBlank;

$form = $this->createForm(FieldLayoutType::class, $course->values(), [
    'layout' => 'course',
    'fields' => [
        'title' => [TextType::class, ['constraints' => [new NotBlank()]]],
        'price' => TextType::class,
        'topics' => [ChoiceType::class, ['choices' => $topics, 'multiple' => true, 'expanded' => true]],
    ],
    'context' => ['is_staff' => $this->isGranted('ROLE_ADMIN')],
]);
```

## Options

| Option | Valeur par défaut | Effet |
|---|---|---|
| `layout` | requise | La mise en page, ou le nom d'une mise en page de la configuration ou d'une source. |
| `fields` | requise | Le type de formulaire de chaque champ que place la mise en page, par champ : une classe de type, ou `[classe de type, options]`. Chaque champ placé en demande un, et aucun autre n'est accepté. |
| `context` | `[]` | Valeurs de variables de contexte, par nom, avant celles des permissions et des fournisseurs ; voir [Contexte](context.md). |

Un champ placé deux fois donne deux enfants, sous deux poignées, avec le même type et les mêmes options. Le
`property_path` de l'enfant est sa poignée ; le libellé du placement remplace celui du champ, et sa consigne devient le
`help` de l'enfant. Un placement sans libellé garde le libellé des options du champ.

## Données

Les données sont un tableau des valeurs de l'enregistrement, par poignée, et une soumission valide donne le même
tableau : les valeurs écrites remplacent celles stockées, et toute autre clé du tableau, de poignées non écrites ou hors
de la mise en page, est gardée telle quelle.

## Le jugement au serveur

Quand une requête arrive, la mise en page est jugée avant qu'un enfant la lise, quoi que le navigateur ait montré,
verrouillé ou envoyé :

- Un placement dont la condition de visibilité ne tient pas est caché : il n'est ni lu dans la requête, ni validé, ni
  écrit, et les conditions qui le suivent le lisent comme `null` ; s'il est toujours enregistré et modifiable, sa valeur
  soumise est quand même lue, validée et écrite.
- Un placement montré dont la condition d'éditabilité ne tient pas est en lecture seule : sa valeur stockée est gardée
  et lue par les conditions qui le suivent, quoi qu'on ait soumis.
- Un placement montré et modifiable est lu, validé et écrit avec sa valeur soumise.
- Une poignée que la requête omet garde sa valeur stockée, sauf une case à cocher et un choix multiple, qu'un navigateur
  omet quand rien n'est coché : ils sont lus comme non cochée et comme aucun choix.

Un enfant qui n'est pas écrit est reconstruit désactivé, avec ses propres type et options, pour le reste de la
soumission : Symfony ne le lit pas dans la requête, ne le valide pas et ne le reporte pas dans les données. Rendu de
nouveau après une soumission refusée, il s'affiche comme l'application l'a construit, activé sauf si ses options le
désactivent.

Les conditions lisent les valeurs comme les lisent les contrôleurs du navigateur, pour que les deux décident pareil :
les textes soumis tels qu'envoyés, un texte vide comme aucune valeur, une case à cocher comme vrai ou faux, les choix
cochés comme une liste. Les valeurs stockées se lisent de la même façon, d'après ce que le formulaire rend : une date
comme son texte, une case à cocher comme cochée ou non.

## Les variables de contexte

Les conditions lisent les variables de contexte que déclare la mise en page à côté de ses poignées. Le formulaire les
lit une fois, à sa construction, dans son option `context`, puis dans les permissions et les fournisseurs ; voir
[Contexte](context.md).
