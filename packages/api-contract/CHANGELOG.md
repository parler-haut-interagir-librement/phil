# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/api-contract` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `OpenApiDocument::webhooks()` lists the operations of the `webhooks` of an OpenAPI 3.1 or 3.2 document, a path item
  given as a local reference followed; `Operation::$webhook` and `Operation::label()` tell them apart in findings.
  `operation-id-unique`, `operation-id`, `json-content` and `operation-description` read them.
- The strict rule `example-collections`: every list of the examples is shown with an element by one of them.
- `OpenApi\JsonComparison`: where two JSON values differ, read with their schema; a list marked `x-unordered: true` is
  compared without order, as a multiset. `OpenApiDocument::propertySchema()` and `itemSchema()` follow a schema.
- `ProblemDetails::DETAILS_MEMBER`.

### Changed

- The `details` extension member of a problem is always a JSON object: `create()` refuses a list or a scalar,
  `toArray()` writes an empty one as `{}`, and `fromArray()` ignores one of the wrong type.

### Fixed

- `paths` accepts an OpenAPI 3.1 or 3.2 document that declares only `webhooks`, valid since OpenAPI 3.1, and reports
  a webhook that holds no path item object.

## 0.1.0-alpha - 2026-11-12

### Added

- Problem details: `Problem\ProblemDetails`.
- Deprecation signals: `Deprecation\DeprecationSignal`, `Deprecation\LinkHeader`, `Http\HttpDate`; the port
  `Deprecation\ObservedDeprecations`.
- Tolerant reading: `TolerantReading\TolerantEnum`.
- OpenAPI verification: `OpenApi\ContractVerifier`, `OpenApiDocument`, `Operation`, `RuleLevel` (minimal,
  recommended, strict), `Severity`, `Finding` and `Report`; the interface `Contract\OpenApiRule`; seventeen rules in
  `OpenApi\Rule`, for an OpenAPI 3.0, 3.1 or 3.2 document of a REST API that speaks JSON without version numbers.
  Reading is bounded to 8 MiB, 128 levels and 500 000 values; findings quote the document kept printable and bounded.
- Exceptions: `ApiContractException`, `InvalidContractValue`, `UnknownAuthorityValue`, `UnreadableDocument`.
- The fuzz target `openapi-verifier`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
