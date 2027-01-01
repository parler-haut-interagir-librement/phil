# Layouts

A layout is the declared shape of an edit form: its tabs, its placements in rows of quarters, their texts and their
conditions, as `phil/field-layout` defines it. The bundle asks every source for a layout by name, through `Layouts`,
and keeps it for the length of a request: a page that builds a form twice reads its layout once. The kernel forgets the
layouts between requests, through `kernel.reset`, so that a layout changed in a settings table is read again by the next
request of a worker.

A name belongs to one source only: two sources giving the same name are refused with a `ConflictingLayout`. A name no
source gives is an `UnknownLayout`; a definition a source cannot read, or that the library refuses, an
`UnreadableLayout` naming the layout and the reason.

## YAML and JSON files

A file of the configuration holds the definition `ArrayLayoutReader` reads: the keys `context`, `sets` and `tabs`,
each tab a `name`, a `label` and its `fields`, each placement a `field` and its settings. Any other key is refused.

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

The extension chooses the format: `.json` is JSON, read to the depth 64 of `json_decode()`; any other is YAML, read as
plain data, without objects, custom tags or constants. A file larger than `max_definition_bytes` is refused before it
is read.

With a cache pool, `cache.system` by default, the decoded definition of a file is kept under its path, its size and its
modification time: a worker reads the text of an unchanged file once, and a deployment that changes the file changes the
key. The layout itself is built again from the definition by each request, which checks it as any definition.

## Classes

A class declares its layout by attributes of `phil/field-layout`: its tabs by `#[LayoutTab]` on the class, in order,
and its placements by `#[Place]` on its properties. The configuration names the class and the context variables its
conditions read:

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

## The application's own sources

A layout kept in a settings table, or built by a designer, comes from a service implementing `LayoutSourceInterface`,
autoconfigured with the tag `phil_field_layout.layout_source`:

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

`names()` lists the layouts for the lint command; `layout()` gives `null` for a name the source does not hold. An
exception of the library, a definition refused, reaches the caller as an `UnreadableLayout`.

## Checking the layouts

```sh
bin/console phil:field-layout:lint
bin/console phil:field-layout:lint course learner
```

The command reads each layout of every source, or those named, and builds it: a handle placed twice, a condition
reading a later field or an unknown key is reported before a form needs the layout. It lists `OK` or `KO` per layout,
with the reason, and exits with a failure when one is refused. Under a layout that is `OK`, it warns of a field named as
the help or an error of another, such as `title_help` beside `title`: Symfony gives both the same id.
