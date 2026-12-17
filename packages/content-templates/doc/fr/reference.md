<!-- phil-dev source-sha256=c867ff840b5c3f6419cc0aa23bf8d1d166519013b81a02bd4d12c42f795a726a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Template` | Un gabarit : usage, portée, format, corps par langue, champs, questions guides, variables ; vérifié en entier à sa construction. |
| `Field` | Un champ texte, ou des lignes de colonnes texte, avec son libellé, sa consigne et s'il est obligatoire. |
| `Purpose` | `Content`, `SupportReply` ou `ModerationReply`. |
| `Scope` | Globale, ou un conteneur nommé par son type et son identifiant. |
| `Format` | `Markdown`, `Html`, `Text` ou `Ujo`, et comment chacun échappe une valeur. |
| `Variables` | Le jeu fermé des variables qu'un gabarit peut nommer ; `standard()` tient `today`, `now`, `author.name` et `parent.title`. |
| `Context` | Les valeurs des variables par chemin, et le fuseau de `today` et `now`. |
| `TemplateRenderer` | Remplit un gabarit et donne une copie de son texte, ou son aperçu. |
| `RenderedContent` | Le texte rempli, l'identifiant du gabarit, la langue de son corps et son format. |
| `TemplateLibrary` | Les gabarits proposés dans un conteneur pour un usage, les gabarits par défaut, et l'emploi de l'un d'eux. |
| `InMemoryTemplateStore` | Le magasin en mémoire, pour les tests, les scripts et les gabarits écrits dans le code. |
| `Insertion` | `Before`, `After` ou `Replace` : où va un texte rempli dans un contenu existant. |
| `MarkdownSections` | L'aperçu et le remplacement d'une section d'un document Markdown. |
| `SectionPreview` | Le titre, son niveau, les sous-titres que touche un remplacement et où il s'arrête. |
| `Contract\TemplateStoreInterface` | Où vivent les gabarits et les gabarits par défaut. |
| `Exception\ContentTemplatesExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidTemplate` | Une déclaration hors de ses bornes. |
| `Exception\InvalidSyntax` | Un corps qui ne suit pas la syntaxe ou nomme ce qui n'est pas déclaré, avec `$bodyLine` et `$why`. |
| `Exception\InvalidFill` | Des valeurs qui ne peuvent pas remplir le gabarit, ou un texte qui passerait 1 Mio. |
| `Exception\MissingFields` | Des champs obligatoires laissés vides, nommés dans `$fields`. |
| `Exception\UnknownTemplate` | Aucun gabarit de cet identifiant n'est proposé là. |
| `Exception\UnknownSection` | Le document ne tient aucun titre de ce texte. |

`Names`, `Path`, `Scene`, `UjoBudget`, `Values` et l'espace `Syntax` sont internes : le sens d'un nom, les
vérifications d'un chemin et d'une valeur, les bornes d'un document UJO rempli, et le corps lu.
