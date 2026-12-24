<!-- phil-dev source-sha256=301b404d64b72cf40ecf7e156e0d8c72e6bf5e0436d76e7db032a37f45fb7d18 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base et sans réseau : la lecture stricte d'une note, ses
étiquettes et leur ordre, ses bornes et la ligne d'où elle se relit ; l'identifiant d'une note et sa langue ; une
exécution de l'annonceur de `phil/migration` enregistrée par `RecordingPublisher`, ses titres laissés de côté, ses
notes gardées une fois et ses autres transports transmis ; les pages du panneau par langue et par public, le compte des
non-lus et le marquage comme lu ; le journal des modifications ; et le magasin en mémoire. Dans le monodépôt, Infection
tient le paquet à 100 % des mutants couverts.

La cible de fuzz `release-note-line`, sous `tests/Fuzz`, donne à la lecture des notes n'importe quelle ligne : ce n'est
pas une note, c'est une note dans ses bornes, ou elle est refusée par `InvalidReleaseNote`, et une note se relit
pareille depuis sa propre ligne. Le banc `ReleaseNotesBench` mesure la pastille et la première page sur deux mille
notes, et une version de cinq cents notes enregistrée comme l'annonce une exécution.

## Tester du code qui lit les notes

Construisez `WhatsNew` sur un `InMemoryReleaseNotesStore` et des `InMemoryReadMarkers` avec la `MockClock` de Symfony,
et enregistrez les notes par `RecordingPublisher` :

```php
$store = new InMemoryReleaseNotesStore();
$clock = new MockClock('2026-12-05 10:00:00');
$whatsNew = new WhatsNew($store, new InMemoryReadMarkers(), $clock);

new RecordingPublisher($store, ['notes' => 'en'], $clock)->publish('notes', "* A new calendar.\n* [fixed] Dates in the past are refused.");

self::assertSame(2, $whatsNew->unread('ada', 'en', Audience::Members));
$whatsNew->markAllRead('ada');
self::assertSame(0, $whatsNew->unread('ada', 'en', Audience::Members));
```
