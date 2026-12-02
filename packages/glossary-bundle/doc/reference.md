# Reference

## Services

| Service | Role |
|---|---|
| `Phil\GlossaryBundle\Application\Glossary` | Reads the glossaries: entries, addresses, linking, marks, spelling proposals, conflicts; forgets a scope after a change. Public, reset by the kernel. |
| `Phil\GlossaryBundle\Application\Terms` | Defines, revises and removes terms, then has the glossary forget the scope. Public. |
| `Phil\GlossaryBundle\Application\Contract\TermSourceInterface` | Alias of the source of the entries: `RepositoryTermSource`, or the `source` option. |
| `Phil\GlossaryBundle\Application\Contract\TermUrlsInterface` | Alias of the addresses: `RouteTermUrls` with a route, `NoTermUrls` without, or the `term_urls` option. |
| `Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface` | Alias of the store: `DoctrineTermRepository`, or `InMemoryTermRepository`. |
| `phil:glossary:audit` | The console command that lists the conflicts of a glossary. |

## Classes

| Class | Role |
|---|---|
| `Domain\Model\Term` | The entity of a term: its scope, its entry, when it last changed. |
| `Domain\ValueObject\GlossaryScope` | A glossary key and a locale. |
| `Domain\ValueObject\GlossaryEntry` | What a glossary says of a term: slug, label, definition, spellings, expansion, case, linking. |
| `Domain\ValueObject\TermSlug` | The anchor of a term, given or derived from a label. |
| `Domain\ValueObject\Spelling` | One way a term is written, normalised. |
| `Domain\Exception\InvalidTerm` | A term, spelling, glossary key or locale refused. |
| `Domain\Exception\GlossaryExceptionInterface` | Every exception of the bundle. |
| `Application\CompiledGlossary` | The entries of a scope in alphabetical order and its two matchers, kept in the cache pool. |
| `Application\Matching\TermMatcher` | Finds the spellings that link, or the spellings to correct, in a text. |
| `Application\Matching\HtmlText` | The runs of text of an HTML fragment that may be read, with their offsets. |
| `Application\Matching\Hit` | One spelling found: its term, offset and text. |
| `Application\Rendering\GlossaryLinker` | Writes the marks of the terms into an HTML text. |
| `Application\Rendering\LinkTarget` | Keeps the safe addresses only. |
| `Application\Terminology\SpellingCheck` | Proposes and applies the spellings a glossary keeps. |
| `Application\Terminology\SpellingSuggestion` | One proposal: offset, text found, preferred spelling, slug. |
| `Application\Audit\GlossaryAudit` | Lists the conflicts of a glossary. |
| `Application\Audit\Conflict`, `ConflictKind` | One conflict: the spelling, its kind, the slugs. |
| `Application\Schema\DefinedTermSet` | The schema.org JSON-LD of a glossary. |
| `Infrastructure\Doctrine\DoctrineTermRepository` | The terms in their Doctrine table. |
| `Infrastructure\Doctrine\TablePrefixListener` | Gives the table its configured prefix. |
| `Infrastructure\Doctrine\ForgetChangedTerms` | Has the glossary forget a scope whose term Doctrine wrote. |
| `Infrastructure\Memory\InMemoryTermRepository` | The terms in memory, for tests. |
| `Infrastructure\Repository\RepositoryTermSource` | The entries of the repository's terms. |
| `Infrastructure\Routing\RouteTermUrls`, `NoTermUrls` | The address of a term on a route, or none. |
| `Infrastructure\Console\AuditCommand` | `phil:glossary:audit`. |
| `Integration\Twig\GlossaryExtension` | The Twig filter and functions. |

All classes live under `Phil\GlossaryBundle\`.

## Limits

| Limit | Value |
|---|---|
| Terms in one scope | 10,000 |
| Other spellings, spellings to correct, of one term | 50 each |
| Characters of a spelling | 120 |
| Characters of a definition | 10,000 |
| Links in one text | `linking.max_links`, 50 by default, 1,000 at most |
| Bytes of a text read | `linking.max_length`, 1,000,000 by default, 10,000,000 at most |
