# Extension points

The package is at `0.x`: its types are stable only from its 1.0 release. Until then, a minor version may change them,
and its CHANGELOG says how.

| To | Do |
|---|---|
| Let people filter on something | Declare a `Field` in the `Syntax` |
| Accept names and values in another language | `Field::named()` and `Field::spelled()` |
| Read labels between brackets | Give `labels: true` to `Syntax` |
| Accept longer or shorter searches | Give `ParserLimits` to `QueryParser` |
| Say the problems in another language | Translate the keys of the domain `phil_search_query` |
| Search | Read the `Query` in your repository or your search engine |

The library has no port: it searches nothing, stores nothing, and reads no clock. The present instant is an argument.
Kinds of fields cannot be added: declare a text field, and read its value yourself.
