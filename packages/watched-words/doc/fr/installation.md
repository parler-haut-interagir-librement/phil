<!-- phil-dev source-sha256=d5c2bf0d5c271ee917a952bd2f5d4d9b51319b244d7b4bf36952318ed4ea5466 -->
# Installation

```sh
composer require phil/watched-words
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`. Il lit les adresses des liens avec `phil/url`,
et replie Unicode avec le `Normalizer` de PHP, fourni par `ext-intl` ou par `symfony/polyfill-intl-normalizer` quand
l'extension manque.

## Un premier balayage

L'application garde ses entrées où elle veut (une table, une colonne de réglages, un fichier) et en construit une
`WatchList`. Chaque entrée a un identifiant que choisit l'application, de sorte qu'une page de réglages montre une
erreur à côté de l'entrée concernée.

```php
use Phil\WatchedWords\Action;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\Scanner;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;

$entries = [];

foreach ($repository->watchedWords() as $row) {
    $entries[] = new WatchedWord(
        (string) $row->id,
        $row->pattern,
        Action::from($row->action),
        $row->argument,
        PatternKind::from($row->kind),
        $row->caseSensitive,
    );
}

$scanner = new Scanner(new WatchList($entries, $repository->allowedWords()));
```

Construisez le scanner une fois par liste, puisqu'il la compile, et gardez-le tant que la liste ne change pas : un seul
`Scanner` sert toutes les requêtes d'un *worker* à longue durée de vie, car il ne garde aucun état entre deux
balayages. `WatchedWord`, `WatchList` et `ScanResult` sont des valeurs.

```php
$result = $scanner->scan($comment->body);

$result->outcome();        // Outcome::Publish, Outcome::Hold or Outcome::Block
$result->isFlagged();      // tell the moderators
$result->tags();           // ['spoilers']
$result->segments();       // plain and link segments, for the renderer to escape
```

`Scanner::scan()` lance `Exception\InvalidInput` pour un texte qui n'est pas en UTF-8, ou plus long que ce que le
scanner lit : 100 000 octets par défaut. [Actions et résultats](actions.md) dit ce que signifie chaque partie du
résultat.

## Vérifier une entrée à l'enregistrement

`new WatchedWord(...)` vérifie l'entrée et lance `Exception\InvalidInput`, dont la propriété `entry` la nomme : un
motif sans lettres, une expression de plus de huit mots, une expression régulière qui ne compile pas ou qui correspond
à un texte vide, un lien qui n'est pas une adresse http ou https absolue. `new WatchList(...)` refuse deux entrées de
même identifiant. Une page de réglages construit l'entrée à partir du formulaire et montre le message à côté du champ.

`Scanner::test($entry, $sampleText)` essaie une entrée en brouillon sur un exemple de texte avant qu'elle soit
enregistrée, avec les réglages d'évasion du site en troisième argument, et donne le même `ScanResult` qu'un vrai
balayage.
