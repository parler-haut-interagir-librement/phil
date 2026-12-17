# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Template` | A template: purpose, scope, format, bodies by locale, fields, guiding questions, variables; checked whole when built. |
| `Field` | A text field, or rows of text columns, with its label, prompt and whether it is required. |
| `Purpose` | `Content`, `SupportReply` or `ModerationReply`. |
| `Scope` | Global, or one container named by its type and identifier. |
| `Format` | `Markdown`, `Html`, `Text` or `Ujo`, and how each escapes a value. |
| `Variables` | The closed set of variables a template may name; `standard()` holds `today`, `now`, `author.name` and `parent.title`. |
| `Context` | The values of the variables by path, and the timezone of `today` and `now`. |
| `TemplateRenderer` | Fills a template and gives a copy of its text, or its preview. |
| `RenderedContent` | The filled text, the identifier of the template, the locale of its body and its format. |
| `TemplateLibrary` | The templates offered in a container for a purpose, the defaults, and using one. |
| `InMemoryTemplateStore` | The store in memory, for tests, scripts and templates written in code. |
| `Insertion` | `Before`, `After` or `Replace`: where a filled text goes in existing content. |
| `MarkdownSections` | The preview and the replacement of a section of a Markdown document. |
| `SectionPreview` | The heading, its level, the subheadings a replacement touches and where it stops. |
| `Contract\TemplateStoreInterface` | Where the templates and the defaults live. |
| `Exception\ContentTemplatesExceptionInterface` | Every exception of the package. |
| `Exception\InvalidTemplate` | A declaration out of its bounds. |
| `Exception\InvalidSyntax` | A body that does not follow the syntax or names what is not declared, with `$bodyLine` and `$why`. |
| `Exception\InvalidFill` | Values that cannot fill the template, or a text that would pass 1 MiB. |
| `Exception\MissingFields` | Required fields left blank, named in `$fields`. |
| `Exception\UnknownTemplate` | No template of that identifier is offered there. |
| `Exception\UnknownSection` | The document holds no such heading. |

`Names`, `Path`, `Scene`, `UjoBudget`, `Values` and the `Syntax` namespace are internal: the meaning of a name, the
checks of a path and of a value, the bounds of a filled UJO document, and the parsed body.
