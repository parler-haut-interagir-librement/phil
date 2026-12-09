<!-- phil-dev source-sha256=205da3bd0ba1a80e0c00b15d89cc9640d08f934b570764d2e95060f630b05692 -->
# Installation

```sh
composer require phil/admin-notes
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `psr/clock`,
`psr/event-dispatcher` et `symfony/uid`.

## Construire le service

`AdminNotes` prend un magasin, une politique d'accès, une horloge PSR-20 et, au besoin, un diffuseur d'événements
PSR-14 :

```php
use Phil\AdminNotes\AdminNotes;
use Symfony\Component\Clock\NativeClock;

$notes = new AdminNotes(
    $store,                 // an implementation of Contract\AdminNotesStoreInterface
    $policy,                // an implementation of Contract\NoteAccessPolicyInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives NoteAdded, NotesViewed and the others
);
```

- **Le magasin** garde les notes. `InMemoryAdminNotesStore` sert aux tests et aux scripts ; une application les garde
  dans sa base en implémentant `Contract\AdminNotesStoreInterface`, comme le décrit
  [Points d'extension](extension-points.md).
- **La politique** dit qui lit, écrit et gère les notes du personnel d'une fiche. Il n'y en a pas par défaut : une
  librairie qui devinerait montrerait les notes aux mauvaises personnes. `StaffListPolicy` nomme le personnel et les
  gestionnaires, pour les scripts et les petits sites ;
  [Intégrer une fonctionnalité](integrating.md#la-politique-daccès) en montre une sur les rôles de l'application.
- **L'horloge** donne les moments où une note est écrite, modifiée et épinglée, et le départ de la conservation : une
  horloge figée dans les tests.
- **Le diffuseur** reçoit un événement après chaque note écrite, modifiée, épinglée, désépinglée ou supprimée, chaque
  lecture des notes du personnel d'une fiche et chaque passe de conservation, avec des identifiants seulement. Sans
  lui, rien n'est journalisé.

Le service ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un worker.
