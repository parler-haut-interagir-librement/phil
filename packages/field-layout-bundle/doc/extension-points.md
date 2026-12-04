# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give layouts from a table, a designer or an import | Implement `LayoutSourceInterface`; autoconfiguration tags it `phil_field_layout.layout_source`. See [Layouts](layouts.md#the-applications-own-sources). |
| Give context variables | Implement `ContextProviderInterface`; autoconfiguration tags it `phil_field_layout.context_provider`. See [Context](context.md#providers). |
| Grant a context variable by Symfony Security | Name its attribute under `permissions`. |
| Change the markup | Override `phil_field_layout_widget` or `phil_field_layout_entry_row` in a form theme of the application. |
| React to the locks in the browser | Listen to `phil--field-layout-bundle--lock:change`. |
| Keep the decoded files elsewhere | Name another cache pool under `cache`. |
