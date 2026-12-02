<!-- phil-dev source-sha256=a6b09ac2cf38544c5ab70309b11b28b6aa734653c4cdfa8a941fda0ae0ccc4de -->
# Twig et la page du glossaire

Avec TwigBundle installé, le bundle ajoute un filtre et des fonctions. La locale est celle de la requête, que Symfony
règle à chaque requête ; un appel peut en nommer une autre, et le glossaire quand ce n'est pas celui par défaut.

| Nom | Donne |
|---|---|
| `text\|glossary_link(glossary = null, locale = null, except = [])` | Le texte HTML avec ses termes liés. Un texte non marqué sûr est d'abord échappé, si bien que `{{ comment.body\|glossary_link }}` est sûr ; du Markdown déjà rendu, marqué sûr, est lu comme du HTML. |
| `glossary_term(slug, text = null, glossary = null, locale = null)` | La marque d'un terme autour du texte donné ou de son libellé — le lien explicite d'un gabarit, même pour un terme qui ne se lie pas de lui-même. Un slug absent du glossaire donne le texte, échappé. |
| `glossary_entries(glossary = null, locale = null)` | Les entrées, dans l'ordre alphabétique, pour une page propre à l'application. |
| `glossary_url(entry, glossary = null, locale = null)` | L'adresse d'un terme, ou null. |
| `glossary_page(glossary = null, locale = null, context = {})` | La page du glossaire, rendue par `@PhilGlossary/glossary.html.twig`. |
| `glossary_json_ld(name, url = null, glossary = null, locale = null)` | Le `DefinedTermSet` schema.org du glossaire, en JSON-LD. |

```twig
<article>{{ article.html|raw|glossary_link }}</article>

<p>See {{ glossary_term('isbn', 'the book number') }}.</p>
```

## Le gabarit de page

`@PhilGlossary/glossary.html.twig` rend une `<section class="glossary">` dans la langue du glossaire, avec un titre
quand le contexte donne un `title`, et une liste de définitions : chaque terme sous une ancre nommée par son slug, son
libellé dans un `<dfn>` — dans un `<abbr>` portant son développement s'il en a un —, ses autres graphies, et sa
définition, ses sauts de ligne gardés et les autres termes qu'elle nomme liés.

```twig
{{ glossary_page(context: {title: 'Glossaire'}) }}
```

L'application surcharge le gabarit comme tout gabarit de bundle, dans
`templates/bundles/PhilGlossaryBundle/glossary.html.twig`, ou écrit le sien avec `glossary_entries()`.

## JSON-LD

`glossary_json_ld()` décrit la page pour les moteurs de recherche : un `DefinedTermSet` nommé comme indiqué, sa langue,
et ses termes en `DefinedTerm` avec leur nom, leurs autres noms, leur développement, leur description, leur slug en
`termCode` et leur adresse en `@id`. Le JSON échappe `<`, `>`, `&` et les guillemets, pour être sûr dans l'élément
script :

```twig
<script type="application/ld+json">{{ glossary_json_ld('Glossary', url('app_glossary')) }}</script>
```
