# Reference

Every public type of the package, with its role. All are under `Phil\Credits`.

| Type | Role |
|---|---|
| `Credits` | The credits of a work: groups, works used, rights and disclosure; `contributors()` names once each person who has a role |
| `CreditGroup` | The credits under one heading, in order |
| `StandardGroup` | The usual groups, whose headings `Terms` translates |
| `Credit` | A contributor, their roles and what the credit covers |
| `Contributor`, `ContributorKind` | A person or an organization, with a sort name and a page |
| `CreditedContributor` | A contributor with all their roles in the work |
| `Role` | A MARC role, or a role with its own words |
| `Relator` | The roles of the MARC vocabulary, by code |
| `Attribution` | A work of someone else: its credit line, and its rights apart |
| `Rights`, `RightsStatus` | The terms of reuse, and their state |
| `License`, `CreativeCommons` | A licence by name and address; the Creative Commons licences |
| `LocalizedText` | A text by language |
| `Terms` | The words of the page and the exports in one language |
| `Export\HtmlCredits` | The page as HTML |
| `Export\EpubCredits`, `Export\EpubCreator` | The creators and contributors of an EPUB |
| `Export\PdfCredits` | The author of a PDF |
| `Export\SchemaOrgCredits` | The properties of a schema.org `CreativeWork` |
| `Format\CreditsJson` | The stored form |
| `Translation\TranslatorCredits` | The translators of `phil/translation-bundle`, as a group |
| `Exception\CreditsException` | Every exception of the library |
| `Exception\InvalidCredits` | Credits that break a rule; `path` and `reason` say where and why |
| `Exception\MissingTerms` | A language without terms, or terms without all their words |
| `Exception\UnknownEntry` | A group or an attribution the credits lack |
