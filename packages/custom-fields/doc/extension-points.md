# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep definitions in a table, a file or a settings column | Build `Field`, `Kit` and `FieldSet` values from your rows, or use `JsonCodec` |
| Bring fields by category | Declare `Kit` values with their categories and call `Kits::fieldSet()` with the record's categories and their ancestors |
| Decide who holds a permission | Implement `PermissionCheckerInterface` over your security |
| Show the right fields and values | Build an `Exposure` per request, with the audience of the page |
| Word the messages | Translate each `ViolationCode`, with the violation's `limit` |
| Store secrets | Store `Record::secrets()` in an encrypted store and merge them back before validating |
| Aggregate related records | Declare a `Relation` and pass the related `Record` values to the validator |
| Read more related records | Pass `maxRelated` to `Validator` |
| Try a formula in an editor | Call `Formula::parse()`, show `InvalidFormula::$offset`, and `evaluate()` on sample values |
| Add a type the library lacks — an address, a link, a file | Keep it beside the custom fields, in a column or a package of its own |

## What is stable

- The values of `FieldType`, `Visibility`, `Audience` and `ViolationCode`, fit for database columns.
- The JSON shape of version 1 of `JsonCodec`: a later shape takes another version.
- The way each type reads its input, and the formula language: changing them would change which stored values and
  formulas are accepted, so they change only with a minor version, said in the CHANGELOG.

## Exceptions

Every exception implements `Exception\CustomFieldsExceptionInterface`:

- `Exception\InvalidDefinition`: a field, relation, field set or kit the library refuses to build; its `field` and
  `kit` properties name them, when there is one;
- `Exception\InvalidFormula`: a formula that does not parse; its `offset` is the byte where the parser stopped;
- `Exception\InvalidInput`: a call refused at run time — an unknown key or kit, a secret read as a value, the record of
  a failed validation, an unknown relation or too many related records;
- `Exception\InvalidEncoding`: a stored definition that the codec refuses.
