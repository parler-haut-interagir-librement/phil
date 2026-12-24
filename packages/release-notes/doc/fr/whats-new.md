<!-- phil-dev source-sha256=d6a48798aecb0984678a25101f3dc92913be422ece621d1e71852b80bf2c959c -->
# Quoi de neuf

## Écrire une note

Une migration de `phil/migration` écrit ses notes par `note()`, une par changement, dans chaque langue :

```php
$this->note([
    'fr' => '* [improved] [admins] L\'export des membres est deux fois plus rapide.',
    'en' => '* [improved] [admins] The export of members is twice as fast.',
]);
```

Une note est un élément de liste Markdown, `* ` ou `- ` puis son texte, précédé au besoin d'étiquettes :

| Étiquette | Sens | Sans elle |
|---|---|---|
| `[new]`, `[improved]`, `[fixed]` | La catégorie : du nouveau, du mieux, une correction | Nouveau |
| `[admins]`, `[members]` | Le public : ceux qui administrent l'application, ou tous les membres | Membres |

Les étiquettes viennent d'abord, chacune une fois, dans un ordre ou l'autre. Un crochet qui n'en est pas une commence
le texte, comme une deuxième étiquette d'une sorte déjà donnée : `* [fixed] [new] Bonjour.` est une correction dont le
texte est `[new] Bonjour.`. Le texte tient sur une ligne de 1 à 1 000 caractères, sans caractère de contrôle ni caractère
qui renverse le sens du texte. Il peut porter du Markdown : un lien vers la documentation, vers une vidéo de démonstration de `phil/demo-videos`, vers le
forum où le changement a été discuté.

`[admins]` écarte une note du panneau des membres et du flux, nulle part ailleurs : un canal de clavardage de
`phil/migration` reçoit toutes les notes de sa langue, étiquettes comprises. N'écrivez rien de confidentiel dans une note
quand un canal est public.

## Ce qui est gardé

Chaque message d'un transport enregistré est lu ligne par ligne. Une ligne qui n'est pas un élément de liste — un
titre, une ligne vide — est laissée de côté ; chaque élément devient une `ReleaseNote` : sa ligne, la langue du
transport et le moment de l'exécution, en UTC.

L'identifiant d'une note vient de sa langue, de sa catégorie, de son public, de son texte et de son jour. La même note
annoncée deux fois le même jour — une exécution rejouée, deux canaux d'une même langue — est gardée une fois ;
annoncée de nouveau un autre jour, c'est une nouvelle note.

## Le panneau

`WhatsNew::latest()` donne les dernières notes d'une langue pour un lecteur, les plus récentes d'abord, vingt par
défaut et cent au plus. Un membre lit les notes destinées aux membres ; un administrateur lit celles-là et les notes
destinées aux administrateurs. Les notes d'une même exécution viennent dans l'ordre où les migrations les ont écrites,
la dernière d'abord.

```php
foreach ($whatsNew->latest('fr', $isAdmin ? Audience::Admins : Audience::Members) as $note) {
    // $note->line->category, $note->line->text, $note->publishedAt
}
```

## La pastille

`unread()` compte les notes d'une langue pour un lecteur annoncées depuis la dernière lecture du membre — toutes s'il
n'a jamais lu. `markAllRead()` marque comme lue chaque note annoncée jusqu'ici, une fois que le membre ouvre le
panneau.

Ce qu'un membre a lu tient en un moment, gardé dans ses propres réglages comme ses autres préférences. Aucune liste des
notes qu'il a ouvertes n'est gardée, et rien ne compte qui a lu quoi : la pastille sert le membre, elle ne le mesure
pas.

## Le journal des modifications

`Changelog::section()` écrit les mêmes notes en une section à la manière de Keep a Changelog, groupées par catégorie
dans l'ordre donné, sous `### Added`, `### Changed` et `### Fixed` par défaut :

```php
$markdown = Changelog::section($whatsNew->latest('en', Audience::Admins, 100));
```

D'autres titres et un autre niveau se donnent en arguments, `['new' => 'Ajouté', 'improved' => 'Modifié', 'fixed' =>
'Corrigé']` et `'##'` pour un journal en français ; une catégorie omise garde son titre par défaut.

## Le flux

Avec `phil/feed-bundle`, `Feed\ReleaseNotesFeed` sert les notes d'une langue comme un flux : Atom, RSS et JSON Feed à
`/feeds/{name}.atom`, `.rss` et `.json`, la plus récente d'abord, en pages comme le bundle les découpe. Enregistrez un
service par langue ; l'autoconfiguration l'étiquette comme flux :

```php
use Phil\FeedBundle\Domain\ValueObject\Channel;
use Phil\ReleaseNotes\Feed\ReleaseNotesFeed;
use Phil\Url\Url;

$feed = new ReleaseNotesFeed(
    $store,
    'release-notes-fr',
    'fr',
    new Channel('Quoi de neuf', Url::fromString('https://example.org/quoi-de-neuf'), language: 'fr'),
);
```

Seules les notes pour les membres y sont : un flux est public, et une note pour les administrateurs peut dire ce
qu'un visiteur ne devrait pas lire. Chaque entrée est une note : son texte comme titre, le Markdown laissé tel
qu'écrit, sa catégorie comme catégorie de l'entrée, son moment comme date, et la page du canal au fragment
`#note-<id>` comme adresse et identifiant ; la page « Quoi de neuf » donne à chaque note cet attribut `id`. Aucune page
de `phil/publishing` ne change ce flux : il n'est annoncé à aucun concentrateur WebSub.
