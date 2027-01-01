<!-- phil-dev source-sha256=de970e3aec0e62384e3a9102a32dc9b3c2e19b64b1c5f9ce47405e87069c8f47 -->
# Mises en page

Une mise en page est la forme déclarée d'un formulaire d'édition : ses onglets, ses placements en rangées de quarts,
leurs textes et leurs conditions, comme `phil/field-layout` la définit. Le bundle demande une mise en page par nom à
chaque source, par `Layouts`, et la garde le temps d'une requête : une page qui construit deux fois un formulaire lit
sa mise en page une fois. Le noyau oublie les mises en page entre les requêtes, par `kernel.reset`, pour qu'une mise en
page changée dans une table de réglages soit relue par la requête suivante d'un worker.

Un nom appartient à une seule source : deux sources donnant le même nom sont refusées par une `ConflictingLayout`. Un
nom qu'aucune source ne donne est une `UnknownLayout` ; une définition qu'une source ne peut pas lire, ou que la
librairie refuse, une `UnreadableLayout` qui nomme la mise en page et la raison.

## Fichiers YAML et JSON

Un fichier de la configuration porte la définition que lit `ArrayLayoutReader` : les clés `context`, `sets` et `tabs`,
chaque onglet un `name`, un `label` et ses `fields`, chaque placement un `field` et ses réglages. Toute autre clé est
refusée.

```yaml
# config/field_layouts/course.yaml
context: [is_staff]
sets:
  address:
    - { field: street }
    - { field: city, width: 2 }
tabs:
  - name: general
    label: General
    fields:
      - { field: title, label: Course title, tip: Shown in the catalogue. }
      - { field: price, width: 2, editable_when: { var: is_staff }, instructions: Before taxes. }
      - { import: address, prefix: billing_ }
```

L'extension choisit le format : `.json` est du JSON, lu jusqu'à la profondeur 64 de `json_decode()` ; toute autre est
du YAML, lu comme de simples données, sans objets, étiquettes personnalisées ni constantes. Un fichier plus gros que
`max_definition_bytes` est refusé avant d'être lu.

Avec un pool de cache, `cache.system` par défaut, la définition décodée d'un fichier est gardée sous son chemin, sa
taille et sa date de modification : un worker lit une fois le texte d'un fichier inchangé, et un déploiement qui change
le fichier change la clé. La mise en page elle-même est reconstruite à partir de la définition par chaque requête, qui
la vérifie comme toute définition.

## Classes

Une classe déclare sa mise en page par les attributs de `phil/field-layout` : ses onglets par `#[LayoutTab]` sur la
classe, dans l'ordre, et ses placements par `#[Place]` sur ses propriétés. La configuration nomme la classe et les
variables de contexte que lisent ses conditions :

```php
use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\Width;

#[LayoutTab('identity', 'Identity')]
final class LearnerLayout
{
    #[Place('identity', width: Width::Half)]
    public ?string $name = null;

    #[Place('identity', width: Width::Half, editableWhen: ['var' => 'is_staff'])]
    public ?string $employer = null;
}
```

```yaml
phil_field_layout:
    layouts:
        learner: { class: App\Form\LearnerLayout, context: [is_staff] }
```

## Les sources propres à l'application

Une mise en page gardée dans une table de réglages, ou bâtie par un concepteur, vient d'un service qui implémente
`LayoutSourceInterface`, autoconfiguré avec l'étiquette `phil_field_layout.layout_source` :

```php
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;

final readonly class StoredLayouts implements LayoutSourceInterface
{
    public function __construct(private LayoutRepository $repository, private ArrayLayoutReader $reader)
    {
    }

    public function names(): array
    {
        return $this->repository->names();
    }

    public function layout(string $name): ?FieldLayout
    {
        $definition = $this->repository->definition($name);

        return null === $definition ? null : $this->reader->read($definition);
    }
}
```

`names()` énumère les mises en page pour la commande de vérification ; `layout()` donne `null` pour un nom que la source
n'a pas. Une exception de la librairie, une définition refusée, parvient à l'appelant comme `UnreadableLayout`.

## Vérifier les mises en page

```sh
bin/console phil:field-layout:lint
bin/console phil:field-layout:lint course learner
```

La commande lit chaque mise en page de chaque source, ou celles nommées, et la construit : une poignée placée deux
fois, une condition qui lit un champ placé plus loin ou une clé inconnue est signalée avant qu'un formulaire ait besoin
de la mise en page. Elle affiche `OK` ou `KO` par mise en page, avec la raison, et sort en échec quand l'une est
refusée. Sous une mise en page `OK`, elle avertit d'un champ qui porte le nom de l'aide ou d'une erreur d'un autre, comme
`title_help` à côté de `title` : Symfony donne le même identifiant aux deux.
