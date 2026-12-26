# Storage

## Values

`Record::stored()` gives the entered values that are neither secret nor empty, by key: a JSON column of the record
holds them as they are. Formulas are left out, since the validator computes them again when the record is read back;
secrets are left out, since `Record::secrets()` gives them for a store of their own.

```php
$record = $validator->validate($fieldSet, $input, stored: $entity->fields + $vault->load($entity->id))->record();

$entity->fields = $record->stored();                     // JSON column
$vault->store($entity->id, $record->secrets());          // encrypted store

// Reading back:
$record = $validator->validate($fieldSet, $entity->fields + $vault->load($entity->id))->record();
```

`stored` holds the values the record had: a field that [its condition](fields.md#conditions) hides keeps its own. Give
it when a record read back is saved again, too.

For a field filtered or sorted often, a database column generated from the JSON value and indexed (MySQL, PostgreSQL)
keeps the query fast without a table per field.

## Definitions

`JsonCodec` encodes a `FieldSet`, its relations included, and a `Kits` list as versioned JSON, for a settings table, a
file or an export between sites:

```php
use Phil\CustomFields\JsonCodec;

$codec = new JsonCodec();
$json = $codec->encodeFieldSet($fieldSet);
$fieldSet = $codec->decodeFieldSet($json);

$json = $codec->encodeKits($kits);
$kits = $codec->decodeKits($json);
```

Encoding writes every member of every field, defaults included, so that a stored definition reads the same after an
upgrade; only `removedIn` and `shownWhen`, an object with its `field` and its `values`, are left out of the fields that
have none:

```json
{"v":1,"fields":[{"key":"hours","type":"decimal","label":"Hours","required":true,"default":null,"choices":[],"min":0,"max":null,"scale":1,"formula":null,"visibility":"public","permission":null,"section":null}],"relations":[]}
```

Decoding refuses with `InvalidEncoding` a text that is not JSON, larger than the codec reads (4 MB by default; the
constructor takes 64 bytes to 64 MB), deeper than 16 levels, of another version, with a missing or unknown member, a
member of the wrong type, relations nested more than 3 levels, or a definition the classes refuse, whose
`InvalidDefinition` is kept as the previous exception.

## Changing a definition

The values are kept by key, so renaming a key is a migration of the stored values. A value that a changed definition
refuses — a choice removed, a bound tightened — shows up as a violation when the record is read back; the application
decides whether to fix the value or relax the definition.
