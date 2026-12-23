<!-- phil-dev source-sha256=2bbd5cb208a59fd4be388026a87f3898d17a7bb01ea6ac4b00d18bf1476f5423 -->
# Installation

```sh
composer require phil/release-notes
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `phil/migration` et
`psr/clock`.

## Brancher l'éditeur

`phil/migration` annonce chaque exécution par un `Publisher`. `RecordingPublisher` prend sa place et enveloppe l'éditeur
qu'avait l'application, le plus souvent `ChatterPublisher` :

```php
use Phil\Migration\Announcer;
use Phil\Migration\Channel;
use Phil\Migration\ChatterPublisher;
use Phil\ReleaseNotes\RecordingPublisher;
use Symfony\Component\Clock\NativeClock;

$publisher = new RecordingPublisher(
    $store,                                                  // an implementation of Contract\ReleaseNotesStore
    ['release_notes_fr' => 'fr', 'release_notes_en' => 'en'], // the transports recorded, and the locale of each
    new NativeClock(),
    new ChatterPublisher($chatter),                          // optional: where the other transports go
);

$announcer = new Announcer([
    new Channel('release_notes_fr', 'fr', maxLength: 100_000),
    new Channel('release_notes_en', 'en', maxLength: 100_000),
    new Channel('discord_releases', 'fr', title: '# A new release is online{counter}'),
], $publisher, $logger);
```

- **Les transports enregistrés** sont des canaux de `phil/migration` comme les autres, qu'aucun clavardage n'envoie :
  `Content::Notes`, sans titre, et un message assez long pour qu'aucune note ne soit coupée. Chacun nomme la langue de
  ses notes.
- **Le magasin** garde les notes. `InMemoryReleaseNotesStore` sert aux tests ; une application les garde dans sa base
  en implémentant `Contract\ReleaseNotesStore`, comme le décrit [Points d'extension](extension-points.md).
- **L'horloge** donne le moment où une version est annoncée.
- **L'éditeur suivant** reçoit les messages de tous les autres transports, entiers : les notes pour les administrateurs et
  leurs étiquettes aussi. Dans un clavardage public, n'écrivez rien de confidentiel dans une note. Sans lui, un message sur un autre transport
  est refusé, et l'annonceur le journalise.

Une note que l'éditeur refuse — un élément vide, un caractère de contrôle, plus de 1 000 caractères — n'est pas gardée ;
les autres du message le sont. Le message échoue ensuite par une seule exception, qui nomme chaque note refusée :
l'annonceur de `phil/migration` la journalise et continue avec les autres canaux, et les migrations, déjà exécutées, ne
sont pas défaites.

## Construire le service du panneau

`WhatsNew` prend le magasin, les marques de lecture et l'horloge :

```php
use Phil\ReleaseNotes\WhatsNew;

$whatsNew = new WhatsNew($store, $markers, new NativeClock());
```

**Les marques de lecture** gardent le moment où chaque membre a lu les notes pour la dernière fois, dans ses
réglages : une application implémente `Contract\ReadMarkers` sur ses propres préférences ; `InMemoryReadMarkers` sert
aux tests.

Les deux services ne gardent aucun état d'un appel à l'autre : une instance sert toutes les requêtes d'un worker.
