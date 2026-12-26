# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Field` | One field: key, type, label, required, default, choices, bounds, scale, formula, visibility, permission, section, deprecation, condition. |
| `Condition` | The value of another field that shows a field. |
| `FieldType` | Text, long text, integer, decimal, boolean, date, choice, multiple choice or formula. |
| `FieldSet` | The fields of one kind of record and its relations; checks the formulas and the conditions, and orders them. |
| `Relation` | Related records, by name, with their field set, for the aggregates of formulas. |
| `Kit` | A named group of fields applied to categories or on request. |
| `Kits` | Every kit of an application; builds the field set of one record. |
| `Formula` | A parsed formula: the fields and aggregates it reads, and its computation. |
| `Validator` | Checks the entered values of a record and computes its formulas. |
| `Validation` | The violations of an input, its hidden fields, and its record when there are none. |
| `Violation` | A refused value: the field, the code and the limit crossed. |
| `ViolationCode` | Why a value was refused. |
| `Record` | The checked values of one record, its stored values and its secrets. |
| `Visibility` | Public, internal, restricted or secret. |
| `Audience` | Public or staff: who a page is for. |
| `Exposure` | What one person sees and edits of a record, for one audience. |
| `PermissionCheckerInterface` | Tells whether the person holds a permission, for restricted fields. |
| `JsonCodec` | Field sets and kits as versioned JSON. |
| `Exception\CustomFieldsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidDefinition` | A definition the library refuses to build. |
| `Exception\InvalidFormula` | A formula that does not parse, with the offset. |
| `Exception\InvalidInput` | A call refused at run time. |
| `Exception\InvalidEncoding` | A stored definition the codec refuses. |

The classes of the `Internal` namespace — the parser, the evaluator, the nodes of a formula and the reading of values —
are not part of the public interface.
