<!-- phil-dev source-sha256=e5aab629395186c2c3d48f2b363d0f735baeff706bf367af8ee42e69cd7c467a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : les identifiants et les
fiches, la lecture stricte d'un brouillon et ses bornes, qui lit, écrit, modifie, épingle et supprime une note de
chaque portée quand la politique change, les limites, l'ordre et les pages des notes d'une fiche, le compte, les
événements et quand ils sont diffusés, la conservation, l'export des données d'un membre, l'oubli d'un membre ou d'une
fiche, et le magasin en mémoire. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `admin-note-draft`, sous `tests/Fuzz`, donne n'importe quel JSON au lecteur de brouillons : un
brouillon est lu dans ses bornes ou refusé par `InvalidNote`, ne garde aucun caractère de contrôle sauf le saut de
ligne, aucun retour chariot ni espace autour de son corps, et se relit pareil. Le banc `AdminNotesBench` mesure la
première page et le compte d'une fiche qui tient cinq cents notes du personnel, dont trois épinglées, et un long
brouillon lu depuis un tableau.

## Tester du code qui lit des notes

Construisez `AdminNotes` sur un `InMemoryAdminNotesStore` avec une `StaffListPolicy` et la `MockClock` de Symfony :

```php
$notes = new AdminNotes(new InMemoryAdminNotesStore(), new StaffListPolicy(['ada']), new MockClock('2026-12-05 10:00:00'));

$notes->add('ada', new RecordRef('member', '42'), new NoteDraft('Called.'));

self::assertSame(1, $notes->count('ada', new RecordRef('member', '42')));
self::assertSame(0, $notes->count('carol', new RecordRef('member', '42')));
```
