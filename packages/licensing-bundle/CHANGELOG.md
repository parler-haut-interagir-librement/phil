# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/licensing-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Fixed

- `LicenseDeclaration::relicense()` with another license removes the license text: the attribution page showed the
  terms of the previous license under the name of the new one. Call `includeLicenseText()` after it, not before; the
  compliance check reports a text the new license asks for.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).
On PostgreSQL, there is nothing to run.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- The development requirements accept `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements take `phil/paged-media-bundle` 0.4, the minor version released with it, and no earlier
  one.

### Security

- On MySQL and MariaDB, the work `Ab3` is no longer shown, printed nor exported under the license declared for `aB3`,
  and can have its own: `subject_type` and `subject_id` set no collation, so that they folded case. `BinaryKeysListener`
  gives them `utf8mb4_bin`.

## 0.2.2-alpha - 2026-12-22

### Changed

- The development requirements take `phil/paged-media-bundle` 0.3, `phil/structured-data` 0.2 and `phil/ujo` 0.3, the
  minor versions published on 2026-12-18, and no earlier ones.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/paged-media` 0.2 and `phil/paged-media-bundle` 0.2, the minor versions
  published on 2026-12-16, and no earlier ones.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Refuses `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/security-core` and
  `symfony/validator` before 8.2.2 when installed: the package runs them when the application has them, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/validator`
  `CVE-2026-151738` (high).

## 0.2.0-alpha - 2026-12-15

The table `phil_licensing_declaration` takes three columns, which the application's
migrations add.

### Added

- The reservation of text and data mining, AI training among it (article 4 of the EU directive 2019/790): `DataMining`,
  the terms of the PLUS vocabulary of the IPTC property "Data Mining", and `DataMiningReservation`, a term with the
  address of a TDM policy and other constraints in words. The site's comes from the `data_mining` section; a
  declaration keeps its own with `reserveDataMining()`, in the columns `data_mining`, `tdm_policy` and
  `data_mining_constraints`, and `DataMiningReservations` gives the one that holds for a work.
- The TDMRep headers `tdm-reservation` and `tdm-policy` (W3C community group, final report of 2024-05-10) on the
  response whose request names its work in `_licensing_subject`, with `symfony/http-kernel`.
- The Twig function `phil_licensing_tdm_meta()`, the TDMRep `<meta>` elements of a work or of the site.
- `DataMiningXmp`, the XMP packet of an image with `plus:DataMining` and `plus:OtherConstraints`.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.1.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `twig/twig` 3.31, `symfony/translation-contracts`
  3.8), and of each development requirement (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2).

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.0-alpha - 2026-11-20

### Added

- `PhilLicensingBundle` and its configuration `phil_licensing`: the repository, the template of the page, the
  printing — `strict`, off by default, and `unlicensed_subjects` —, and the licenses of the application, each built
  when the container is built so that a license the catalog refuses fails the build; the Doctrine mapping prepended
  with DoctrineBundle; each integration registered only when its package or bundle is.
- `Domain\Catalog\LicenseCatalog`, `Domain\ValueObject\License` and `Domain\Catalog\Requirement`: the ORC License,
  Creative Commons Attribution 4.0, Attribution-ShareAlike 4.0, Attribution-NonCommercial 4.0,
  Attribution-NonCommercial-ShareAlike 4.0, Attribution-NoDerivatives 4.0 and Attribution-NonCommercial-NoDerivatives
  4.0, CC0 1.0, the Open Game License 1.0a and custom terms, with their address, reference, SPDX identifier and
  requirements, then the licenses of the application; `UnknownLicense`.
- `Domain\Model\LicenseDeclaration`, the license of a subject by type and identifier, its notice, Reserved Material,
  Product Identity, designated content and license text, and its attributions, in the table
  `phil_licensing_declaration`, one per subject, versioned; `Domain\ValueObject\SubjectReference`,
  `Domain\ValueObject\Attribution` and `Domain\Catalog\ResourceKind`, each text bounded and checked, each address read
  by `phil/url` (user information, IP addresses and `localhost` refused, international hosts accepted);
  `InvalidLicensing`.
- `Domain\Contract\LicenseDeclarationRepository`, `Infrastructure\Doctrine\DoctrineLicenseDeclarations` and
  `Domain\Contract\Licensable`.
- `Application\LicenseCompliance`, `Domain\ValueObject\ComplianceReport`, `Domain\ValueObject\Violation` and
  `Domain\Compliance\ViolationCode`: the declarations the license of the work asks for, and the credit, the notice, the
  statement of the changes and the share-alike license each resource's license asks for.
- `Application\ExportGuard`, `Application\Event\ExportChecking` and `Application\Exception\ExportBlocked`: the check
  an application calls before an export, a subject without a declaration refused, listeners adding their own
  violations; `Infrastructure\Security\ExportVoter`, `PHIL_LICENSING_EXPORT`, each violation a reason of the vote.
- `Infrastructure\PagedMedia\GuardPrintedWork`: the export guard before each print of `phil/paged-media-bundle` that
  names its work, a subject whose type is declared unlicensed printed unchecked.
- The strict printing: `Infrastructure\PagedMedia\RequirePrintSubject` refuses a print of
  `phil/paged-media-bundle` that names no work with `Application\Exception\PrintSubjectRequired`, whose message is
  translatable.
- `Infrastructure\Form\AttributionType` and `AttributionTransformer`: the credit of one resource as a form, each text
  checked as the attribution checks it, the changes required when the resource's license asks for them, and the box
  "No modifications" that fills them.
- `Domain\Finder\LicenseFinder`, `LicenseChoices`, `Question`, `Modifications`, `Recommendation`, `CustomTerms` and
  `TermsClause`: the decision tree that finds the license of a work — share-alike material imposing its license, else
  a Creative Commons 4.0 license, CC0 1.0 or custom terms written from the answers.
- `Infrastructure\Form\Finder\LicenseFinderType`, `LicenseFinderStepType` and `LicenseFinderData`: the license finder
  as a form in steps on the form flow of Symfony, without JavaScript, the answers kept in the session;
  `Infrastructure\Translation\CustomTermsWriter`, the text of custom terms; template `finder/form.html.twig`, and
  `finder/recommendation.html.twig` through `phil_licensing_recommendation()`, beside `phil_licensing_terms()` in
  `Infrastructure\Twig\FinderExtension`.
- `Application\AttributionPage` and `AttributedResource`: the license, the declarations, the resources by kind, every
  notice and every license once.
- Template `attribution.html.twig`, an HTML fragment; `Infrastructure\Twig\AttributionRenderer` and
  `Infrastructure\Twig\LicensingExtension`: `phil_licensing_attribution()`, `phil_licensing_page()`,
  `phil_licensing_license_name()` and `phil_licensing_violation()`; `Infrastructure\Translation\LicenseNames`;
  translations in English and French.
- `Infrastructure\Ujo\AttributionDocument`, the page as a UJO (Universal JSON Output) document, every text escaped.
- `Infrastructure\StructuredData\LicenseStructuredData`, `license`, `copyrightNotice` and `isBasedOn` as schema.org
  properties or a node.
- The Flex recipe in `recipe/0.1`: the bundle and `config/packages/phil_licensing.yaml`, with the printing guard.
