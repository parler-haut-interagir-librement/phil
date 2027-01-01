# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the versions | Implement `Contract\VersionStore` over the application's database or files, one version per dataset and day; `replace()` writes the withdrawn copy, whose CSV is `null`; `add()` writes a version and the withdrawn copies it is given in one transaction; keep `Version::$withdrew` with the version |
| Read the register of anonymizations | Implement `Contract\AnonymizationStatuses`, for instance over the `AnonymizationRegister` of phil/privacy-bundle, as [Usage](usage.md) shows |
| Serve the files and the pages | Implement `Contract\DatasetUrls` with the application's routes; every address is absolute |
