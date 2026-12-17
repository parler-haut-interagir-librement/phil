# phil/field-layout-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/field-layout-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/field-layout-bundle)

**Long Symfony edit forms in tabs and rows, declared in YAML, JSON or attributes, their fields shown and locked by
conditions the server judges again.**

phil/field-layout-bundle integrates `phil/field-layout` with Symfony: the layouts of the configuration or of the
application's own sources, the form type that lays out an edit form by them and judges its submission on the server,
its form theme, the context variables its conditions read, and the Stimulus controller that locks the read-only fields
in the browser. The library alone suits an application without Symfony.

## Status

| Part | State |
|---|---|
| `PhilFieldLayoutBundle` and its configuration `phil_field_layout` | Implemented and tested |
| Layouts of YAML and JSON files, of attributes, of the application's sources; their cache | Implemented and tested |
| `FieldLayoutType`: tabs, rows of quarters, texts per placement, judgement on the server | Implemented and tested |
| Context variables: form option, Symfony Security permissions, providers | Implemented and tested |
| Form theme and lock controller | Implemented and tested |
| `phil:field-layout:lint` | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and serving the two Stimulus controllers. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Layouts](doc/layouts.md) | Where layouts come from: files, classes, the application's sources; the cache; the lint command. |
| [Forms](doc/forms.md) | `FieldLayoutType`: its options, its data, and how the server judges a submission. |
| [Context](doc/context.md) | The context variables: given to the form, granted by Symfony Security, provided by the application. |
| [Templates](doc/templates.md) | The form theme, its markup and its accessibility. |
| [JavaScript](doc/javascript.md) | The logic controller of `phil/form-logic` and the lock controller of this bundle. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its benchmarks and its fuzz target. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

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

A valid submission gives the record's values by handle: the room is neither validated nor written while the course is
online, and the price keeps its stored value for a person without `ROLE_ADMIN`, whatever the browser sent.

## Requirements

PHP 8.5 or later and Symfony 8.2.2 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
