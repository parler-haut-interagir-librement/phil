<!-- phil-dev source-sha256=279011d93ec75b6991db59c8ccd4dd0c83c581fe067282ea17216a9f17ace5f7 -->
# Mises en page

Une `FieldLayout` est une liste de valeurs `Tab`, chacune avec un nom, un libellé et une liste de valeurs `Placement`, et
les noms des variables de contexte que ses conditions peuvent lire. Elle ne contient aucune définition de champ : un
emplacement nomme le champ de formulaire qu'il produit, que l'application définit.

## Les emplacements

| Réglage | Sens | Valeur par défaut |
|---|---|---|
| `field` | Le champ de formulaire que l'emplacement produit | — |
| `handle` | La clé sous laquelle sa valeur est gardée | Le champ |
| `width` | Sa largeur, en quarts de sa rangée : `Width::Quarter`, `Half`, `ThreeQuarters` ou `Full` | `Full` |
| `label` | Son libellé, pour cet emplacement seulement | Celui du champ |
| `instructions`, `tip`, `warning` | Des textes affichés avec lui, pour cet emplacement seulement | Aucun |
| `visibleWhen` | La règle sous laquelle il est affiché | Toujours affiché |
| `editableWhen` | La règle sous laquelle il est modifiable | Toujours modifiable |
| `alwaysSave` | Si sa valeur est écrite quand il est masqué | `false` |

Les champs, les poignées, les onglets, les ensembles de champs et les variables de contexte sont nommés par une lettre
ou `_`, puis jusqu'à 63 lettres, chiffres ou `_`. Un libellé est un texte de 1 à 255 caractères ; les instructions, les
conseils et les avertissements, de 1 à 2 000. Les textes sont donnés tels quels, pour être traduits et échappés là où
on les affiche.

Une poignée est placée une seule fois dans une mise en page et n'est jamais une variable de contexte. Pour placer un
champ deux fois — le même sélecteur de date pour un début et une fin, ou un prix affiché dans deux onglets et modifié
dans un seul —, donnez à chaque emplacement sa propre poignée ; chacun garde sa propre valeur.

## Les rangées

`Tab::rows()` met les emplacements d'un onglet en rangées de quatre quarts, dans l'ordre : un emplacement commence une
nouvelle rangée quand il ne tient pas dans ce qui reste de la rangée courante. Une moitié, un quart et un quart se
partagent une rangée ; un emplacement de trois quarts suivi d'une moitié prend deux rangées.

## Les ensembles de champs

Un `FieldSet` est une liste nommée d'emplacements importés dans des onglets, chaque importation sous son propre préfixe
d'une lettre ou `_`, puis jusqu'à 31 lettres, chiffres ou `_`. `FieldSet::import('billing_')` donne les emplacements
avec leurs poignées préfixées, et les noms que lisent leurs conditions qui sont des poignées de l'ensemble sont préfixés
eux aussi ; les noms des variables de contexte et des poignées hors de l'ensemble sont conservés. Un ensemble d'adresse
importé sous `billing_` et `shipping_` donne `billing_street` et `shipping_street`, chacun avec ses propres conditions.

## Déclarée par des attributs

```php
use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\AttributeLayoutReader;
use Phil\FieldLayout\Width;

#[LayoutTab('general', 'General')]
#[LayoutTab('pricing', 'Pricing')]
final class CourseForm
{
    #[Place('general', label: 'Course title', tip: 'Shown in the catalogue.')]
    #[Place('pricing', handle: 'title_in_pricing', width: Width::Half)]
    public string $title = '';

    #[Place('pricing', width: Width::Half, editableWhen: ['var' => 'is_staff'])]
    public ?int $price = null;
}

$layout = new AttributeLayoutReader()->read(CourseForm::class, ['is_staff']);
```

Les onglets sont lus dans l'ordre de leurs attributs `#[LayoutTab]` ; dans chaque onglet, les emplacements, dans l'ordre
des propriétés. Une propriété placée dans un onglet que la classe ne déclare pas, ou un onglet déclaré deux fois, est
refusé. La mise en page est ensuite construite par `ArrayLayoutReader`, qui la vérifie comme n'importe quelle définition.

## La définition en tableaux

`ArrayLayoutReader::read()` lit une définition comme la donne un fichier YAML ou JSON, ou un tableau PHP :

```yaml
context: [is_staff]
sets:
  address:
    - { field: street }
    - { field: city, width: 2, visible_when: { var: street } }
tabs:
  - name: general
    label: General
    fields:
      - { field: title, label: Course title, tip: Shown in the catalogue. }
      - { field: price, width: 2, editable_when: { var: is_staff } }
      - { import: address, prefix: billing_ }
```

Un emplacement accepte les clés `field`, `handle`, `width` (1 à 4), `label`, `instructions`, `tip`, `warning`,
`visible_when`, `editable_when` et `always_save` ; une importation accepte `import` et `prefix`. Toute autre clé, une
valeur d'un mauvais genre, un ensemble de champs inconnu ou une règle hors du sous-ensemble est refusé avec
`InvalidLayout`, qui nomme l'emplacement dans `$handle` quand il y en a un. Une mise en page compte de 1 à 50 onglets, au
plus 50 variables de contexte et au plus 500 emplacements, importations comprises.

`FieldLayout::toArray()` écrit la mise en page comme une définition que le lecteur relit en la même mise en page, les
importations en place sous leurs préfixes : ce qu'une application stocke ou garde en cache.
