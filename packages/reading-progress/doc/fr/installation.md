<!-- phil-dev source-sha256=0343f6934a704ff88dff75ee33be083e97ec73f39c46f4c615e9078626fd4f13 -->
# Installation

```sh
composer require phil/reading-progress
```

Le paquet exige PHP 8.5 ou une version plus récente avec l'extension `mbstring`, et rien d'autre.

## Un premier document

L'application décrit le texte en blocs dans l'ordre de lecture, à partir de son propre contenu, chaque fois qu'elle en a
besoin : l'identifiant que la page donne à chaque bloc, et le texte que le lecteur en lit. Un titre, un paragraphe, une
liste ou une citation donne son texte ; une figure donne sa légende, ou rien.

```php
use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;

$blocks = [];

foreach ($chapter->blocks() as $block) {
    $blocks[] = new Block($block->id, $block->plainText());
}

$document = new Document($chapter->id, $blocks);
```

Un contenu UJO (Universal JSON Output) donne déjà un identifiant à chaque bloc ; tout autre contenu le fait en donnant à
chaque bloc un attribut `id` sur la page, le même chaque fois que la page est montrée.

## Un premier lecteur

L'application stocke une progression par lecteur et par document, dans une colonne de texte d'au plus 1 024 octets, et
part de `Progress::none()`.

```php
use Phil\ReadingProgress\Progress;

$stored = $row?->progress ?? Progress::none()->toString();

$update = Progress::fromString($stored)->record(
    $document,
    $readerId,
    $document->positionAt($blockId, $offset),
    $clock->now(),
);

$row->progress = $update->progress->toString();
```

[Progression](progress.md) explique les événements et la reprise ; [Documents et positions](positions.md) explique ce
que la page rapporte.
