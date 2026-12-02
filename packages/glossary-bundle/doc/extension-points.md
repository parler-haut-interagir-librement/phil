# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read the terms from elsewhere than the bundle's table | Implement `Phil\GlossaryBundle\Application\Contract\TermSourceInterface` and name the service in `source`. Call `Glossary::forget()` when a term of yours changes. |
| Keep the terms elsewhere, still written through `Terms` | Alias `Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface` to your own service. |
| Give each term an address of your own | Implement `Phil\GlossaryBundle\Application\Contract\TermUrlsInterface` and name the service in `term_urls`. Return null for a term without a page. |
| Skip more elements | List them in `linking.skip` or `spelling.skip`, or mark an element `data-glossary="off"`. |
| Change the glossary page | Override `@PhilGlossary/glossary.html.twig`, or write your own template with `glossary_entries()` and `glossary_url()`. |
| Style or enhance the marks | Select `.glossary-term` and read `data-glossary-term`, the slug, for a tooltip of a Stimulus controller of your own. |
| Check a glossary in a deployment | Run `phil:glossary:audit <locale> --glossary=<key>`, which fails on a conflict. |

The marks the linker writes, their class and attributes, and the order in which spellings are tried are part of the
behaviour the CHANGELOG reports.
