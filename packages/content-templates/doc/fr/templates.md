<!-- phil-dev source-sha256=170c26b873125e520fc3988cbe79d545cd2c1ef148240467831d46bba1ecc1ad -->
# Écrire et employer des gabarits

## Déclarer un gabarit

```php
$minutes = Template::of(
    id: 'minutes',
    label: 'Minutes',
    purpose: Purpose::Content,
    body: ['en' => $english, 'fr' => $french],
    fields: [
        Field::text('time', 'Time', required: true),
        Field::text('place', 'Place', 'Leave blank for a remote meeting'),
        Field::rows('decisions', 'Decisions', [
            Field::text('decision', 'Decision', required: true),
            Field::text('owner', 'Owner'),
            Field::text('due', 'Due date'),
        ]),
    ],
    scope: Scope::container('committee', 'board'),
    format: Format::Markdown,
    description: 'One per meeting of the board.',
    guides: ['Who was absent?', 'What changed since the last meeting?'],
);
```

| Partie | Règle |
|---|---|
| `id` | 1 à 128 lettres minuscules, chiffres, `-`, `_` ou `.`. |
| `label`, `description` | 1 à 200 et 0 à 1 000 caractères ; montrés côte à côte quand une personne choisit un gabarit. |
| `purpose` | `Content`, `SupportReply` ou `ModerationReply` : un gabarit n'est proposé que pour son propre usage. |
| `scope` | `Scope::global()` par défaut, proposé partout, ou `Scope::container($type, $id)`, proposé là seulement. |
| `body` | Une chaîne pour toutes les langues, ou 1 à 32 corps par langue, le premier pris quand aucun autre ne convient ; 64 Kio chacun. |
| `fields` | Au plus 64, de noms distincts qui ne sont pas ceux de variables. |
| `format` | `Markdown` par défaut, `Html`, `Text` ou `Ujo` : comment les valeurs sont échappées, et pour `Ujo` comment le corps est lu. |
| `guides` | Au plus 20 questions guides de 1 à 500 caractères, montrées pendant l'écriture, jamais écrites. |
| `variables` | Les variables qu'un corps peut nommer, `Variables::standard()` par défaut. |

Un champ texte tient jusqu'à 10 000 caractères ; sa consigne, jusqu'à 500, dit quoi écrire et n'est jamais écrite dans
le contenu. Des lignes ont 1 à 16 colonnes texte et jusqu'à 500 lignes. Un champ texte obligatoire ne doit pas être
vide, des lignes obligatoires en demandent une, et une colonne obligatoire ne doit être vide dans aucune ligne. Tous les
champs obligatoires vides sont signalés d'un coup par `MissingFields`, sous la forme `time`, `decisions` et
`decisions.2.owner`.

`Template::of()` vérifie le gabarit en entier : un corps qui ne suit pas la syntaxe, ou qui nomme un champ ou une
variable que le gabarit ne déclare pas, lève `InvalidSyntax` avec la ligne fautive ; toute autre valeur hors de ses
bornes lève `InvalidTemplate`.

## La syntaxe

| Balise | Écrit |
|---|---|
| `{{ name }}` | Un champ, une colonne des lignes en cours de répétition, ou une variable, échappé. |
| `{{#if name}}…{{else}}…{{/if}}` | Son contenu quand le champ tient un texte non vide, ou des lignes avec au moins une ligne ; la partie `else` sinon. |
| `{{#unless name}}…{{/unless}}` | Le contraire de `if`. |
| `{{#each rows}}…{{else}}…{{/each}}` | Son contenu une fois par ligne, dans l'ordre ; la partie `else` quand il n'y en a aucune. |
| `{{ "text" }}` | Le texte tel quel, comme `{{ "{{" }}` pour deux accolades. |

Les noms sont de 1 à 4 mots de lettres minuscules, de chiffres et de `_` joints par des points. Les blocs s'imbriquent
sur 8 niveaux au plus, et un corps tient 1 000 balises au plus. Il n'y a ni expression, ni filtre, ni appel : un gabarit
n'exécute jamais de code, et du Twig saisi dans une page d'administration n'est jamais lu.

Une balise de bloc seule sur sa ligne emporte toute la ligne. Une puce facultative disparaît avec sa ligne :

```text
- Time: {{ time }}
{{#if place}}
- Place: {{ place }}
{{/if}}
- Agenda: {{ agenda }}
```

donne trois puces quand un lieu est donné, et deux, sans ligne vide, pour une réunion à distance. Un tableau garde un
seul en-tête et répète sa ligne ; entouré de `{{#if decisions}}`, il disparaît avec son en-tête quand il n'y a aucune
décision, et le texte qui suit reste :

```text
{{#if decisions}}
| Decision | Owner | Due |
|---|---|---|
{{#each decisions}}
| {{ decision }} | {{ owner }} | {{ due }} |
{{/each}}
{{/if}}
Next meeting: {{ next }}
```

Dans `{{#each}}`, un nom est d'abord une colonne des lignes les plus intérieures qui l'ont, puis un champ, puis une
variable. C'est décidé d'après les déclarations, jamais d'après les valeurs : une colonne laissée vide n'écrit rien, et
jamais le champ ni la variable du même nom autour d'elle.

## Variables

Le jeu standard tient `today` (`AAAA-MM-JJ`) et `now` (`AAAA-MM-JJ HH:MM`), écrits par l'horloge dans le fuseau du
contexte, et `author.name` et `parent.title`, donnés par l'application. Un service d'aide déclare ce que ses réponses
peuvent nommer :

```php
$variables = Variables::standard()->with('ticket.subject', 'The subject of the request');
```

Un gabarit ne nomme que les chemins déclarés : `{{ author.email }}` est refusé quand seul `author.name` est déclaré, de
sorte qu'un gabarit n'atteint jamais une valeur que l'application n'a pas offerte. Quand le gabarit est employé,
`Context::of()` donne les valeurs par chemin, et le fuseau ; une valeur que le gabarit ne nomme pas n'est jamais lue, et
une variable déclarée mais absente est vide.

## Échappement

Le corps est écrit tel quel ; chaque valeur est échappée selon le format du gabarit.

| Format | Valeurs |
|---|---|
| `Markdown` | `\`, `` ` ``, `*`, `_`, `[`, `]`, `<`, `>`, `!`, `\|`, `~`, `&`, `{`, `}` et `@` échappés par une barre oblique inverse, et `www\.`, `http\://`, `https\://` et `ftp\://` écrits ainsi ; une ligne qui commence par `#`, `-`, `+`, `=` ou un nombre suivi de `.` ou `)` échappée aussi ; le retrait gardé en espaces insécables, pour qu'une valeur ne devienne jamais un lien — une adresse nue comprise —, une image, un titre, une liste, une citation ni un bloc de code. |
| `Html` | `<`, `>`, `&` et les guillemets échappés ; un octet qui n'est pas de l'UTF-8 remplacé. |
| `Ujo` | Comme en HTML : chaque valeur est le texte du HTML en ligne d'un bloc. |
| `Text` | Écrites telles quelles, pour un courriel en texte brut ou une notification. |

GFM fait un lien de toute adresse nue — `www.example.com`, `https://example.com`, `ana@example.com` — dans n'importe
quel texte. Une barre oblique inverse dans `www.`, après le schéma et devant `@` rompt la reconnaissance de `cmark-gfm`
comme de `league/commonmark`, et ne s'affiche pas : une valeur montre l'adresse telle que tapée, jamais comme un lien.

## Gabarits UJO

Avec `Format::Ujo`, un corps est un document UJO, le JSON qu'enregistre un éditeur de blocs : `{"blocks": [...]}`,
avec `time` et `version` facultatifs. Chaque texte des données d'un bloc suit la syntaxe ci-dessus, et un bloc peut
porter un réglage `template` qui le garde sous condition ou le répète :

```json
{"blocks": [
  {"id": "h", "type": "header", "data": {"text": "Minutes of {{ today }}", "level": 2}},
  {"id": "p", "type": "paragraph", "data": {"text": "Place: {{ place }}"}, "tunes": {"template": {"if": "place"}}},
  {"id": "d", "type": "toggle", "data": {"text": "<b>{{ decision }}</b>", "blocks": [
    {"id": "o", "type": "paragraph", "data": {"text": "By {{ owner }}"}, "tunes": {"template": {"if": "owner"}}}
  ]}, "tunes": {"template": {"each": "decisions"}}},
  {"id": "e", "type": "delimiter", "data": {}, "tunes": {"template": {"unless": "decisions"}}}
]}
```

| Réglage | Le bloc |
|---|---|
| `{"if": nom}` | Écrit quand le champ contient un texte qui n'est pas vide, ou des lignes, une au moins. |
| `{"unless": nom}` | Écrit sinon. |
| `{"each": lignes}` | Écrit une fois par ligne, blocs imbriqués compris ; dedans, un nom est d'abord une colonne de la ligne, comme dans `{{#each}}`. |

Le document rempli est du JSON de la même forme, sans le réglage `template` ni l'heure d'enregistrement : c'est un
contenu neuf. Une copie répétée porte le nom de son bloc, `-` et son numéro de ligne, `d-1` et `d-2`, et ses blocs
imbriqués aussi, `o-1` et `o-2`, pour que les identifiants restent uniques. Pour cela, un corps qui répète un bloc ne
peut tenir aucun identifiant qui finit par `-` et des chiffres, et un identifiant garde quatre caractères de ses 64 pour
chaque répétition autour de lui.

Seul un bloc dans une liste — les blocs du document, le contenu d'une colonne ou d'un bloc dépliable — est gardé sous
condition ou répété. Conditions et répétitions s'imbriquent sur 8 niveaux, un document rempli tient 10 000 blocs, et son
JSON 1 Mio. Le lecteur vérifie la structure comme UJO — identifiants, types, données et réglages, aucune autre clé —,
pas la forme de chaque type : l'application lit le document rempli avec `phil/ujo`, qui la vérifie. Les valeurs sont
échappées en HTML partout, donc un champ écrit dans une partie en texte brut d'un bloc, comme le code d'un bloc `code`,
montre son `&lt;` tel quel. Les réglages sont copiés tels qu'écrits.

`InvalidSyntax` nomme le bloc de ce qui ne va pas, et la ligne dans son texte, ou la ligne 1 pour sa structure.

## La bibliothèque

`TemplateLibrary::offered()` liste les gabarits proposés dans un conteneur : les siens d'abord, puis les globaux, chaque
groupe par libellé, sans tenir compte de la casse. `get()` et `use()` refusent, par `UnknownTemplate`, un gabarit qui
sert un autre usage ou appartient à un autre conteneur : une réponse type de la file de facturation n'est jamais
envoyée depuis la file d'accès.

Un conteneur peut avoir un gabarit par défaut — la page d'où part chaque nouvelle page d'un livre —, et la portée
globale aussi. `setDefault()` n'accepte qu'un gabarit proposé là ; `defaultFor()` donne celui du conteneur, sinon le
global, en passant par-dessus un gabarit par défaut qui n'est plus proposé.

`use()` remplit le gabarit et donne `RenderedContent` : le texte, l'identifiant du gabarit et la langue du corps
employé. C'est une copie : changer le gabarit ensuite ne change jamais ce qui a été écrit avec lui.

`TemplateRenderer::preview()` remplit un gabarit pour la personne qui en choisit un : chaque champ de texte écrit comme
son libellé entre crochets, chaque champ de lignes comme une ligne des libellés de ses colonnes, chaque variable que le
contexte omet comme son chemin entre crochets, et `today` et `now` tirés de l'horloge. En Markdown,
`- Time: {{ time }}` donne l'aperçu `- Time: \[Time\]`, qui se lit `- Time: [Time]`.

## Réponses types

Une réponse du soutien est un gabarit d'usage `SupportReply`, global ou limité à sa file ; une réponse de modération,
un gabarit d'usage `ModerationReply`, limité à une équipe ou global. Un adaptateur lit `offered()` pour la file d'une
demande, ou l'équipe d'une personne modératrice, et appelle `use()` avec les valeurs qu'il connaît ; la personne du
soutien choisit un identifiant, jamais un gabarit. `phil/content-templates-bundle` contient les adaptateurs de
`phil/helpdesk-bundle` et de `phil/moderation-bundle`.

## Insérer et remplacer une section

`Insertion::Before`, `After` et `Replace` placent le texte rempli dans un contenu existant, avec une ligne vide entre
les deux ; un contenu vide prend le gabarit seul.

`MarkdownSections::preview()` montre ce que toucherait le remplacement d'une section : la section commence à son titre
et s'arrête avant le prochain titre de même niveau ou plus haut, de sorte que ses sous-titres lui appartiennent. Dans un
guide où « Horaires » et « Accès » sont des titres de niveau 2 et « Samedi » et « Dimanche » des titres de niveau 3 sous
le premier, l'aperçu de « Horaires » nomme Samedi et Dimanche et s'arrête avant Accès. `replace()` garde ensuite le
titre, remplace son texte avec les sous-titres, et garde Accès et ce qui suit. Seuls les titres ATX hors des blocs de
code clôturés comptent, le premier titre du texte demandé est pris, et le document tient 1 Mio au plus.
