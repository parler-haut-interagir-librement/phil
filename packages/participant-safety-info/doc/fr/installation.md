<!-- phil-dev source-sha256=0545d90dd80e5935a8c4ac1a82f57578f5f14c0b024b1f4f5daa81e9bd5c135c -->
# Installation

```sh
composer require phil/participant-safety-info
```

Le paquet exige PHP 8.5 ou une version plus récente avec les extensions `mbstring` et `sodium`, `symfony/key-management`
8.2 pour le chiffrement, `psr/clock` pour l'heure et `psr/event-dispatcher` pour les événements.

Il n'enregistre rien : une application construit `SafetyInfoVault` avec ses propres implémentations des ports, par
exemple comme service de son conteneur. Voir [Points d'extension](extension-points.md).

```php
use Phil\ParticipantSafetyInfo\KeyManagement\KeyManagementSealer;
use Phil\ParticipantSafetyInfo\SafetyInfoVault;

$vault = new SafetyInfoVault(
    $store,                                      // Contract\SafetyInfoStore
    new KeyManagementSealer($kms, 'safety-info'), // a DataKeyGeneratorInterface and the name of its master key
    $roles,                                      // Contract\EventRoles
    $windows,                                    // Contract\AccessWindows
    $journal,                                    // Contract\AccessJournal
    $clock,                                      // Psr\Clock\ClockInterface
    $dispatcher,                                 // Psr\EventDispatcher\EventDispatcherInterface, optional
);
```

Le KMS est n'importe quel client du composant KeyManagement de Symfony qui génère des clés de données : une clé locale
Sodium ou OpenSSL pour un seul serveur, un KMS infonuagique autrement. La clé maîtresse n'atteint jamais le paquet.

Planifiez `$vault->purge()` — toutes les heures, par exemple — afin que l'information d'un événement soit effacée une
fois sa fenêtre fermée. Quand un événement est reporté, redemandez leur accord à ses participants : voir
[Un événement qui change de date](access-rules.md#un-événement-qui-change-de-date).
