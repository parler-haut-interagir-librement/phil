# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/glossary-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A term with an accent was not found in a text that writes the accent as its own character (Unicode form NFD), as text
  copied from a PDF often does: it was neither linked nor, for a spelling to correct, reported. It is now, the text
  kept as written. A glossary compiled before the update stays in the cache pool for an hour at most.

## 0.1.3-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.2-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620`
  and `CVE-2026-149621`.

## 0.1.0-alpha - 2026-12-02

### Added

- `PhilGlossaryBundle` and its configuration `phil_glossary`: the store (Doctrine or memory), the entity manager, the
  table prefix, the source, the default glossary and locale, the route of the glossary page, the addresses, the limits
  and skipped elements of the linking and the spelling check, and the cache pool.
- `GlossaryScope`, `GlossaryEntry`, `TermSlug` and `Spelling`: glossaries by key and locale; terms with a slug given
  or derived from the label, a definition, up to 50 other spellings and 50 spellings to correct, an expansion, a case
  that counts or not, and linking on their own or not; every rule checked, `InvalidTerm` otherwise.
- The entity `Term` in `phil_glossary_term`, one slug per glossary and locale; `DoctrineTermRepository`,
  `InMemoryTermRepository` and `TablePrefixListener`.
- `Terms`: defines, revises — the slug included — and removes terms, up to 10,000 per scope; `ForgetChangedTerms`
  hears the terms Doctrine writes.
- `Glossary`: the entries in the alphabetical order of the locale, the address of a term, linking, marks, spelling
  proposals and conflicts; a scope compiled once, kept in the cache pool and for the request, reset by the kernel.
- `TermMatcher`: whole-word spellings indexed by their first word, the longest first, the order of creation changing
  nothing; case only when the term asks for it; spaces, no-break spaces, apostrophes, hyphens and the entities of HTML
  text.
- `HtmlText` and `GlossaryLinker`: the first spelling of each term linked to its anchor on the glossary page, never in
  headings, links, code, form controls, `abbr`, `dfn`, raw text elements or `data-glossary="off"`; the text as
  written kept; caller exceptions; limits on links and length; reading stopped at a broken tag.
- `LinkTarget`: paths, fragments, and `http` or `https` addresses read by `phil/url`, nothing else.
- `SpellingCheck` and `SpellingSuggestion`: the spellings to correct proposed with their offsets, never in quotations,
  and the accepted ones applied from the end, stale or overlapping ones left out.
- `GlossaryAudit`, `Conflict`, `ConflictKind` and the command `phil:glossary:audit`.
- `DefinedTermSet`: the schema.org JSON-LD of a glossary, safe inside a script element.
- The Twig filter `glossary_link`, escaping a text not marked safe, the functions `glossary_term()`,
  `glossary_entries()`, `glossary_url()`, `glossary_page()` and `glossary_json_ld()`, and the template
  `@PhilGlossary/glossary.html.twig`.
- `RouteTermUrls` and `NoTermUrls`.
- The fuzz target `html-linking` and the benchmark `GlossaryBundleBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
