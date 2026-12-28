# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the templates elsewhere | Implement `Contract\TemplateStoreInterface`, reading the templates of several scopes in one query, and clearing the defaults of a removed template. `save()` also forgets the defaults the template can no longer serve. |
| Offer more variables | Declare them with `Variables::with()` on the template, and give their values with `Context::of()`. |
| Offer canned replies in a help desk or a moderation tool | Scope the templates to the queue or the team, then call `TemplateLibrary::offered()` and `use()` from an adapter. |
| Freeze time | Pass a PSR-20 clock to `TemplateRenderer`. |
