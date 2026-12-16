# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `AgeBracket` | An age range in whole years, the upper end open for the last bracket, and its key. |
| `AgeBrackets` | The brackets a site offers, contiguous from 0 years, cut at its thresholds. |
| `AgeGate` | The minimum age of a content item or a listing, and its decision on a signal. |
| `AgeDecision` | Allowed, refused, a signal needed, or undetermined. |
| `AgeSignal` | A bracket, the method it was obtained by and the moment, with no date of birth. |
| `AssuranceMethod` | Declaration, inference, estimation or verification, after ISO/IEC 27566-1, ranked. |
| `AgeDeclarations` | The visitor's signal for the visit: the first answer stands, a stronger method replaces it. |
| `AgeSignalStore` | The port behind which the signal is kept for the visit. |
| `InMemoryAgeSignalStore` | A store that lives as long as the object, for tests. |
| `Exception\AgeGateException` | Every exception the library throws. |
| `Exception\InvalidAgeBracket` | Brackets or a gate configured wrongly. |
| `Exception\InvalidAgeSignal` | An answer not offered, or a stored signal that cannot be read. |
