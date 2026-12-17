<!-- phil-dev source-sha256=8ed8726af491cd688b47975c533c907452f5f11d7c4669e3fa10450ca5d3a8d0 -->
# phil/field-layout-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/field-layout-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/field-layout-bundle)

**De longs formulaires d'édition Symfony en onglets et en rangées, déclarés en YAML, en JSON ou par attributs, leurs
champs montrés et verrouillés par des conditions que le serveur juge de nouveau.**

phil/field-layout-bundle intègre `phil/field-layout` à Symfony : les mises en page de la configuration ou des sources
propres à l'application, le type de formulaire qui dispose un formulaire d'édition selon elles et juge sa soumission au
serveur, son thème de formulaire, les variables de contexte que lisent ses conditions, et le contrôleur Stimulus qui
verrouille les champs en lecture seule dans le navigateur. La librairie seule convient à une application sans Symfony.

## État

| Partie | État |
|---|---|
| `PhilFieldLayoutBundle` et sa configuration `phil_field_layout` | Implémenté et testé |
| Mises en page de fichiers YAML et JSON, d'attributs, des sources de l'application ; leur cache | Implémenté et testé |
| `FieldLayoutType` : onglets, rangées de quarts, textes par placement, jugement au serveur | Implémenté et testé |
| Variables de contexte : option du formulaire, permissions de Symfony Security, fournisseurs | Implémenté et testé |
| Thème de formulaire et contrôleur de verrouillage | Implémenté et testé |
| `phil:field-layout:lint` | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, et service des deux contrôleurs Stimulus. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Mises en page](doc/fr/layouts.md) | D'où viennent les mises en page : fichiers, classes, sources de l'application ; le cache ; la commande de vérification. |
| [Formulaires](doc/fr/forms.md) | `FieldLayoutType` : ses options, ses données, et comment le serveur juge une soumission. |
| [Contexte](doc/fr/context.md) | Les variables de contexte : données au formulaire, accordées par Symfony Security, fournies par l'application. |
| [Gabarits](doc/fr/templates.md) | Le thème de formulaire, son balisage et son accessibilité. |
| [JavaScript](doc/fr/javascript.md) | Le contrôleur de logique de `phil/form-logic` et le contrôleur de verrouillage de ce bundle. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, ses bancs et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\FieldLayoutBundle\PhilFieldLayoutBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_field_layout.yaml
phil_field_layout:
    layouts:
        course: '%kernel.project_dir%/config/field_layouts/course.yaml'
    permissions:
        is_staff: ROLE_ADMIN
```

```yaml
# config/field_layouts/course.yaml
context: [is_staff]
tabs:
  - name: general
    label: General
    fields:
      - { field: title, label: Course title, tip: Shown in the catalogue. }
      - { field: online, width: 2 }
      - { field: room, width: 2, visible_when: { '!': [{ var: online }] } }
      - { field: price, width: 2, editable_when: { var: is_staff } }
```

```php
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

$form = $this->createForm(FieldLayoutType::class, $course->values(), [
    'layout' => 'course',
    'fields' => [
        'title' => TextType::class,
        'online' => [CheckboxType::class, ['required' => false]],
        'room' => TextType::class,
        'price' => TextType::class,
    ],
]);
```

Une soumission valide donne les valeurs de l'enregistrement par poignée : la salle n'est ni validée ni écrite tant que
le cours est en ligne, et le prix garde sa valeur stockée pour une personne sans `ROLE_ADMIN`, quoi que le navigateur ait
envoyé.

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
