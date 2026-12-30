# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\Rector\PhilSetList` | The sets to pass to `withSets()`: `COMPOSER_BASED` for every package, and one constant for each [package](rules.md) |
| `Phil\Rector\MarkerInterfaceToAttributeRector` | The rule that gives a class the attribute that replaced its marker interface |
| `Phil\Rector\MarkerInterface` | One interface, its attribute, and the attributes that leave a class as it is |
