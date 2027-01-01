# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `OpenData` | Publishes the dated versions of the declared datasets, withdraws them, reviews the aggregates against the register of anonymizations, lists what is published |
| `Dataset` | A dataset of facts (`nonPersonal()`) or an aggregate of personal information (`aggregate()`): its id, texts, licence, fields, line of the register and threshold |
| `Field` | A column: name, type, title and description; checks and writes its cells |
| `FieldType` | `string`, `integer`, `number`, `boolean` or `date`, as the Table Schema names them |
| `Licence` | The open licences, by SPDX identifier, with their title and address |
| `Source` | Whether the rows come from personal information |
| `AnonymizationStatus` | `Anonymised`, `ReassessmentDue`, `NotAnonymised` or `Unknown` |
| `Version` | A dated snapshot: its CSV, SHA-256, size, rows, suppressed counts, the days of the versions it withdrew, and its withdrawal |
| `PublishedDataset` | A dataset with its latest version still published and the day of its earliest one |
| `Withdrawal` | A dataset withdrawn with its versions, the reason and the status that caused it |
| `SmallCellSuppression` | Suppresses the small counts, then the counts that would give them away, in the table or beside its earlier versions |
| `EarlierCounts` | The counts an earlier version shows, read from its file |
| `Csv` | Writes a table as RFC 4180 CSV, text cells neutralised against formulas, and reads it back |
| `DataPackage` | The `datapackage.json` of a version (Frictionless Data Package 2.0) |
| `DcatCatalog` | The DCAT 3 catalogue of the site, in JSON-LD |
| `SchemaOrgDataset` | The schema.org `Dataset` node of a page, for phil/structured-data |
| `AbsoluteUrl` | Checks that an address is an absolute http or https URL |
| `Contract\VersionStore` | Where the versions are kept, withdrawn ones included |
| `Contract\AnonymizationStatuses` | Reads the status of a line of the register of anonymizations on a day |
| `Contract\DatasetUrls` | The addresses of the page, the CSV file and the `datapackage.json` of a dataset |
| `InMemoryVersionStore`, `InMemoryAnonymizationStatuses` | Stores for tests and scripts |
| `Exception\OpenDataException` | Every exception of the package |
| `Exception\InvalidOpenData` | A dataset, a field, a cell, a row or an address that breaks a rule of its form |
| `Exception\PublicationRefused` | An unknown dataset, a day already published, past or to come, an aggregate whose anonymization is not established or whose small count an earlier version gives away without showing it, or a withdrawn version described |
