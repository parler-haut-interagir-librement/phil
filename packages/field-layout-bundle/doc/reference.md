# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\FieldLayoutBundle\PhilFieldLayoutBundle` | The bundle: its configuration `phil_field_layout`, its services and its form theme. |
| `Phil\FieldLayoutBundle\Application\Layouts` | Every layout of every source by name, kept for a request and forgotten by `kernel.reset`. |
| `Phil\FieldLayoutBundle\Application\LayoutContext` | The values of a layout's context variables for one form: the form's option, then the providers, then `null`. |
| `Phil\FieldLayoutBundle\Application\BrowserRules` | The conditions of a layout as the steps of the logic controller, the context written in. |
| `Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface` | A source of layouts, tagged `phil_field_layout.layout_source`. |
| `Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface` | A provider of context variables, tagged `phil_field_layout.context_provider`. |
| `Phil\FieldLayoutBundle\Application\Exception\FieldLayoutBundleExceptionInterface` | Every exception of the bundle. |
| `Phil\FieldLayoutBundle\Application\Exception\UnknownLayout` | A layout no source gives. |
| `Phil\FieldLayoutBundle\Application\Exception\ConflictingLayout` | A layout name two sources give. |
| `Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout` | A layout its source cannot read, or the library refuses. |
| `Phil\FieldLayoutBundle\Application\Exception\InvalidContext` | A context value the conditions cannot read, or a variable two providers give. |
| `Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType` | The edit form laid out by a layout and judged on the server. |
| `Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource` | The layouts of YAML and JSON files, with the cache of their decoded definitions. |
| `Phil\FieldLayoutBundle\Infrastructure\Layout\ClassLayoutSource` | The layouts declared by attributes on classes. |
| `Phil\FieldLayoutBundle\Infrastructure\Security\SecurityContextProvider` | The context variables of the `permissions`, asked of Symfony Security. |
| `Phil\FieldLayoutBundle\Infrastructure\Console\LintLayoutsCommand` | `phil:field-layout:lint`, which checks the layouts. |

`Phil\FieldLayoutBundle\Infrastructure\Form\LayoutState` is internal: what one form knows of its layout, in the form's
configuration.

| Asset | Role |
|---|---|
| `templates/form/theme.html.twig` | The form theme: the blocks `phil_field_layout_widget` and `phil_field_layout_entry_row`. |
| `assets/src/lock_controller.js` | The lock controller, `phil--field-layout-bundle--lock`. |
