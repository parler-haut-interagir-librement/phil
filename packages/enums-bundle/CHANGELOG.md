# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/enums-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `api-platform/serializer` before 5.0.16, and 5.1 before 5.1.1: two advisories of 2026-12-28 are fixed there,
  `GHSA-f4fw-x2vr-6r6w` (high) and `GHSA-gmjj-x67f-pwrf` (medium). API Platform stays optional.

## 0.2.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Added

- The `expression_language.allowed_classes` setting: the enums and meta properties `enum_from()` and `enum_meta()` may
  name, `App\Enum\*` by default, in the format of Symfony's `ConstantFunctionProvider`.
- The forms documentation shows a `choice_label` closure in the options of `#[FormField]`, which Symfony 8.3 accepts.

### Changed

- Accepts `phil/enums` 0.4, whose changes to the sorts it does not use.
- `EnumsExpressionProvider` takes the list of allowed classes, and its static `from()` and `meta()`, which compiled
  expressions call, take the expression of that list; both are internal. An expression that named an enum outside
  `App\Enum` needs its class added to the list.
- The documentation reads a case by its constant with the `enum()` of Symfony's `ConstantFunctionProvider`, instead of
  the language's own `enum()`, deprecated since Symfony 8.2.

### Security

- `enum_from()` and `enum_meta()` refuse a class outside `expression_language.allowed_classes` with a
  `RuntimeException`, before the class is loaded: the class is a string, which an expression may read from a request,
  and `enum_from()` called `cases()` on whatever class it named. A class of the list must be an enum for `enum_from()`
  and a meta property for `enum_meta()`.
- Refuses `symfony/expression-language`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/serializer` and
  `symfony/workflow` before 8.2.2 when installed: the package runs them when the application has them, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/expression-language` `CVE-2026-149633` (high); `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614`
  (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`; `symfony/workflow` `CVE-2026-151742`.

## 0.1.4-alpha - 2026-12-16

### Security

- Requires `symfony/form` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/validator` `CVE-2026-151738` (high).

## 0.1.3-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`twig/twig` 3.31, `symfony/translation-contracts` 3.8), and of each
  development requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, …). The `EnumSet` column types enter the type registry that a DBAL configuration
  provides, which the type provider of each connection falls back to, instead of the static `Type::addType()`, which
  DBAL 4.6 deprecates.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.2-alpha - 2026-11-15

### Changed

- `EnumSetOf`: the `{{ count }}` and `{{ limit }}` parameters of its violations are integers.
- The constraint messages are translated by catalogues in ICU MessageFormat (`validators+intl-icu`), which the
  bundle hands to FrameworkBundle's translator when `MessageFormatter` is installed: in English, `minMessage` and
  `maxMessage` of `EnumSetOf`, whose plural follows `{{ limit }}`; in French, every default message of `EnumCase`,
  `EnumSetOf` and `Transition`. The default messages, which are the translation keys, are unchanged.

## 0.1.1-alpha - 2026-11-14

### Added

- `EnumsExpressionLanguagesPass`: the `enum_meta`, `enum_in_group` and `enum_from` expression functions in the
  expressions of controller attributes (`controller.expression_language`) and of workflow guards
  (`workflow.security.expression_language`), so that Symfony's `lint:expressions` checks the expressions that call
  them there, and a misspelled function fails the lint.

## 0.1.0-alpha - 2026-11-11

### Added

- `CaseSelection`: subsets by `only`, `except`, groups and meta values.
- Translation: `AsTranslatableEnumTrait`, `Translatable`, `TranslatableText`, keys from `Label` and `Description`;
  `EnumTranslation` reads the `Translatable` attribute of an enum once per process, and builds the generated label
  key of a case once; a translation extractor for `translation:extract`.
- Doctrine: `EnumSet` column types, bitmask or JSON.
- Forms: `EnumType` options `group`, `only`, `except`, `where_meta`, `without_deprecated`, `group_by_meta`,
  `preferred_group`, labels from metadata; `EnumSetType`.
- Validation: the `EnumCase` constraint, which reads an integer written as a string for an enum backed by integers
  and finds no case, without an error, in a value of another type; the `EnumSetOf` constraint; the `Transition`
  constraint, from the `#[TransitionsTo]` of the previous case, read from the object or from Doctrine.
- Twig: `enum_cases()`, `enum_label`, `enum_description`, `enum_meta`, `enum_badge` with `Color` and `Icon`.
- Commands: `debug:enums`; `phil:enums:typescript`, with the descriptions, groups and default, and `--check`;
  `phil:enums:icu`, which refuses, naming the case, a key ICU does not accept as a keyword (white space or
  punctuation such as `-` or `.`), a key `other`, a key that comes twice and an argument name ICU does not accept;
  `phil:enums:check-sets`, which also runs when Doctrine ORM is installed without DoctrineBundle; `make:enum`, which
  renders the enum with `EnumBlueprint::source()`, its template only printing it, and refuses two names that give a
  string enum the same value, and a name ending in a new line.
- `EnumSchema` (JSON Schema) and `EnumsNormalizer` (serializer), with enum sets and maps read back in the serializer;
  the schemas of enums in API Platform (property metadata) and NelmioApiDoc (model describer).
- `#[ParseEnum]` controller arguments, the `enum_meta`, `enum_in_group` and `enum_from` expression functions, and
  Symfony state machines built from `#[TransitionsTo]` (`workflows` configuration).
- A functional suite that runs every integration in a kernel.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
