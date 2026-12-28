<!-- phil-dev source-sha256=2e0a2681a8971089945e7e7e1facd85540bed5d1f5eda9b2bd5fa030bed2e799 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-templates` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Corrigé

- Un gabarit déplacé vers un autre contenant ou un autre usage n'est plus le gabarit par défaut de celui qu'il a quitté,
  même s'il y revient.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `Template::of()` : un gabarit par usage (`Content`, `SupportReply`, `ModerationReply`) et par portée (globale ou un
  conteneur), avec 1 à 32 corps par langue et un repli sur la langue de base, puis sur le corps de toutes les langues,
  puis sur le premier ; jusqu'à 64 champs, 20 questions guides jamais écrites, et les variables qu'il peut nommer ;
  vérifié en entier à sa construction, `InvalidSyntax` nommant la ligne.
- `Field::text()` et `Field::rows()` : un libellé, une consigne jamais écrite, obligatoire ou non ; des lignes de 1 à 16
  colonnes texte.
- La syntaxe fermée : `{{ name }}`, `{{#if}}`, `{{#unless}}`, `{{#each}}`, `{{else}}`, `{{ "text" }}` ; une balise de
  bloc seule sur sa ligne emporte la ligne ; 64 Kio, 1 000 balises et 8 niveaux de blocs au plus.
- `Variables`, avec `today` et `now` tirés de l'horloge dans le fuseau du `Context`, et `author.name` et
  `parent.title` ; un gabarit ne nomme que des chemins déclarés, et une colonne ne se rabat jamais sur la valeur autour
  d'elle.
- `TemplateRenderer` : valeurs échappées pour `Format::Markdown`, `Html` ou `Text` ; 10 000 caractères par valeur, 500
  lignes et 1 Mio de texte au plus ; tous les champs obligatoires vides nommés d'un coup par `MissingFields`.
- En Markdown, les adresses nues dont GFM fait des liens — `www.`, `http://`, `https://`, `ftp://` et les adresses
  courriel — neutralisées par un échappement qui ne s'affiche pas.
- `Format::Ujo` : un corps qui est un document UJO, ses textes remplis et échappés en HTML, un bloc gardé par un réglage
  `template` `{"if": …}` ou `{"unless": …}`, ou répété par `{"each": …}` pour chaque ligne, ses copies nommées
  `<id>-<ligne>` ; 8 niveaux, 10 000 blocs et 1 Mio au plus ; `InvalidSyntax::$why` nomme le bloc.
- `TemplateRenderer::preview()` : un gabarit rempli des libellés de ses champs et des chemins de ses variables, pour la
  personne qui en choisit un.
- `TemplateLibrary` : les gabarits du conteneur puis les globaux, par libellé ; un gabarit par défaut par conteneur puis
  un global ; un gabarit d'un autre usage ou d'un autre conteneur refusé par `UnknownTemplate` ; `use()` donne une
  copie, `RenderedContent`, sans lien avec le gabarit.
- `Insertion` (`Before`, `After`, `Replace`), et `MarkdownSections` avec son `SectionPreview` : les sous-titres que
  touche un remplacement et le titre où il s'arrête, blocs de code clôturés laissés de côté.
- `Contract\TemplateStoreInterface` et `InMemoryTemplateStore`.
- `Exception\ContentTemplatesExceptionInterface`, `InvalidTemplate`, `InvalidSyntax`, `InvalidFill`, `MissingFields`,
  `UnknownTemplate` et `UnknownSection`.
- Les cibles de fuzz `template-body`, `ujo-body` et `markdown-sections`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
