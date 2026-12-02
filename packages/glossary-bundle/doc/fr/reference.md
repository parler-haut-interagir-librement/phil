<!-- phil-dev source-sha256=1ac8f2df29787c6e1a995857fc7f32937f8d28fdba9fa8ad5a02979055020790 -->
# Référence

## Services

| Service | Rôle |
|---|---|
| `Phil\GlossaryBundle\Application\Glossary` | Lit les glossaires : entrées, adresses, liaison, marques, propositions de graphie, conflits ; oublie une portée après un changement. Public, remis à zéro par le noyau. |
| `Phil\GlossaryBundle\Application\Terms` | Définit, révise et retire des termes, puis fait oublier la portée au glossaire. Public. |
| `Phil\GlossaryBundle\Application\Contract\TermSourceInterface` | Alias de la source des entrées : `RepositoryTermSource`, ou l'option `source`. |
| `Phil\GlossaryBundle\Application\Contract\TermUrlsInterface` | Alias des adresses : `RouteTermUrls` avec une route, `NoTermUrls` sans, ou l'option `term_urls`. |
| `Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface` | Alias du stockage : `DoctrineTermRepository`, ou `InMemoryTermRepository`. |
| `phil:glossary:audit` | La commande console qui liste les conflits d'un glossaire. |

## Classes

| Classe | Rôle |
|---|---|
| `Domain\Model\Term` | L'entité d'un terme : sa portée, son entrée, son dernier changement. |
| `Domain\ValueObject\GlossaryScope` | Une clé de glossaire et une locale. |
| `Domain\ValueObject\GlossaryEntry` | Ce qu'un glossaire dit d'un terme : slug, libellé, définition, graphies, développement, casse, liaison. |
| `Domain\ValueObject\TermSlug` | L'ancre d'un terme, donnée ou tirée d'un libellé. |
| `Domain\ValueObject\Spelling` | Une façon d'écrire un terme, normalisée. |
| `Domain\Exception\InvalidTerm` | Un terme, une graphie, une clé de glossaire ou une locale refusés. |
| `Domain\Exception\GlossaryExceptionInterface` | Toute exception du bundle. |
| `Application\CompiledGlossary` | Les entrées d'une portée dans l'ordre alphabétique et ses deux comparateurs, gardés dans le pool de cache. |
| `Application\Matching\TermMatcher` | Trouve les graphies qui mènent aux termes, ou celles à corriger, dans un texte. |
| `Application\Matching\HtmlText` | Les suites de texte d'un fragment HTML qui peuvent être lues, avec leur position. |
| `Application\Matching\Hit` | Une graphie trouvée : son terme, sa position et son texte. |
| `Application\Rendering\GlossaryLinker` | Écrit les marques des termes dans un texte HTML. |
| `Application\Rendering\LinkTarget` | Ne garde que les adresses sûres. |
| `Application\Terminology\SpellingCheck` | Propose et applique les graphies que garde un glossaire. |
| `Application\Terminology\SpellingSuggestion` | Une proposition : position, texte trouvé, graphie retenue, slug. |
| `Application\Audit\GlossaryAudit` | Liste les conflits d'un glossaire. |
| `Application\Audit\Conflict`, `ConflictKind` | Un conflit : la graphie, son genre, les slugs. |
| `Application\Schema\DefinedTermSet` | Le JSON-LD schema.org d'un glossaire. |
| `Infrastructure\Doctrine\DoctrineTermRepository` | Les termes dans leur table Doctrine. |
| `Infrastructure\Doctrine\TablePrefixListener` | Donne à la table son préfixe configuré. |
| `Infrastructure\Doctrine\ForgetChangedTerms` | Fait oublier au glossaire une portée dont Doctrine a écrit un terme. |
| `Infrastructure\Memory\InMemoryTermRepository` | Les termes en mémoire, pour les tests. |
| `Infrastructure\Repository\RepositoryTermSource` | Les entrées des termes du dépôt. |
| `Infrastructure\Routing\RouteTermUrls`, `NoTermUrls` | L'adresse d'un terme sur une route, ou aucune. |
| `Infrastructure\Console\AuditCommand` | `phil:glossary:audit`. |
| `Integration\Twig\GlossaryExtension` | Le filtre et les fonctions Twig. |

Toutes les classes vivent sous `Phil\GlossaryBundle\`.

## Limites

| Limite | Valeur |
|---|---|
| Termes d'une portée | 10 000 |
| Autres graphies, graphies à corriger, d'un terme | 50 chacune |
| Caractères d'une graphie | 120 |
| Caractères d'une définition | 10 000 |
| Liens d'un texte | `linking.max_links`, 50 par défaut, 1 000 au plus |
| Octets d'un texte lu | `linking.max_length`, 1 000 000 par défaut, 10 000 000 au plus |
