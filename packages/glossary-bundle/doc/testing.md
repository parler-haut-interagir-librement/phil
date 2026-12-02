# Testing

```sh
composer test -- packages/glossary-bundle/tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit/Domain` | Slugs, spellings, scopes, entries and the entity. |
| `tests/Unit/Application` | Reading HTML, matching spellings, linking, spellings to correct, the audit, JSON-LD, the glossary service and the writing of terms. |
| `tests/Unit/Infrastructure` | The memory and Doctrine repositories on SQLite, the table prefix, the source, the addresses and the audit command. |
| `tests/Unit/Integration` | The Twig filter and functions, the escaping of a text not marked safe, the page template. |
| `tests/Functional` | A small application — FrameworkBundle, DoctrineBundle on SQLite, TwigBundle — whose pages link terms in two locales, and whose Doctrine writes reach the glossary at once. |

The tests need no server.

## Fuzzing

The target `html-linking` reads, links and checks HTML nobody wrote: it never throws, every run of text lies where its
offset says, removing the marks gives the text back, and every proposal points at the text it found. Its seeds are in
`tests/Fuzz/corpus/html-linking`.

```sh
composer fuzz -- html-linking --budget=60
```

## Benchmark

`tests/Benchmark/GlossaryBundleBench.php` compiles a glossary of 2,000 terms, then links and checks an article of
about 6 KB against it.

```sh
composer bench -- -- --group=glossary-bundle
```
