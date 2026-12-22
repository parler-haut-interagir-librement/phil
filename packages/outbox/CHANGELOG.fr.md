<!-- phil-dev source-sha256=021862b6dde2d7a19e39d432b3165c576767e4c49c8677918fb86fef275bd2ee -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/outbox` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Corrigé

- Le délai avant une reprise, le bail d'un relais, la conservation et le délai de grâce d'un type inconnu durent le
  temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une
  heure.

## 0.3.1-alpha - 2026-12-08

Pour mettre à jour : mettez aussi à jour `phil/outbox-bundle` à la 0.2.2-alpha et exécutez sa migration, qui élargit la
colonne `id` de la table de la boîte d'envoi à 36 octets ; un stockage de l'application garde jusqu'à
`RecordId::MAX_LENGTH` octets.

### Modifié

- `RecordId::generate()` donne un UUID v7 de `symfony/uid`, désormais exigé, sous la forme RFC 9562 en minuscules
  (36 caractères, ordonnés par moment de création) au lieu de 32 chiffres hexadécimaux aléatoires ; un `OutboxStore`
  garde jusqu'à `RecordId::MAX_LENGTH`, 36, octets. `RecordId::PATTERN` et `fromString()` acceptent toujours les
  32 chiffres d'un enregistrement écrit auparavant. Les jetons de réclamation restent de 128 bits aléatoires.
- Entre en conflit avec `phil/outbox-bundle` sous la 0.2.2-alpha, dont la table contient 32 octets.

## 0.3.0-alpha - 2026-12-01

### Modifié

- `StoreOutbox`, `Relay` et `Housekeeping`, quand on ne leur donne aucune horloge, lisent l'horloge globale de
  `symfony/clock`, `Clock::get()`, en UTC, que `ClockSensitiveTrait::mockTime()` fige dans un test. Exige
  `symfony/clock` 8.2.

### Retiré

- `SystemClock` : sans horloge propre, la boîte d'envoi lit `Clock::get()`.

## 0.2.0-alpha - 2026-11-24

Un enregistrement dont l'état a été effacé est sauté au lieu d'être mort, un enregistrement d'un type
inconnu est retenté pendant un délai de grâce, et `Payload::of()` refuse le texte.

Pour mettre à jour : un stockage à vous implémente `OutboxStore::markSkipped()`, réclame au-delà des enregistrements
sautés comme au-delà des enregistrements livrés, et les purge avec `purgeDelivered()` ; `OutboxStoreTestCase` le
vérifie. Une charge utile qui porte une chaîne avec `@` ou une espace passe par `Payload::withText()`, ou mieux, porte
un identifiant à la place. Le code qui lit `Housekeeping::counts()` ou construit un `RelayReport` par position trouve
`skipped` ajouté. Mettez le dernier argument de `Relay` à 0 pour continuer d'enterrer sur-le-champ les enregistrements
d'un type inconnu.

### Ajouté

- `Exception\ForgottenRecord`, levée par un codec quand l'état que nomme un enregistrement a été effacé
  volontairement, et `RecordState::Skipped`, l'état que le relais donne à un tel enregistrement : aucun écouteur ne le
  reçoit, aucune tentative n'est comptée, il n'est jamais mort, il laisse passer les enregistrements suivants de sa clé
  d'ordre, et il est purgé avec les enregistrements livrés.
- `RecordState::isSettled()`, `RelayReport::$skipped`, et `skipped` dans `Housekeeping::counts()`.
- `OutboxStore::markSkipped()`, dans `InMemoryOutboxStore` et dans les tests de contrat d'`OutboxStoreTestCase`.
- Le délai de grâce des types inconnus, le dernier argument de `Relay`, `Relay::UNKNOWN_TYPE_GRACE` (une heure) et
  `Relay::MAX_UNKNOWN_TYPE_GRACE` (sept jours) : un enregistrement d'un type qu'aucun codec ne reconstruit est retenté
  jusqu'à la fin du délai de grâce, compté à partir du moment où il s'est produit.
- `Payload::withText()` et `Payload::TEXT_PATTERN`.
- Une section sur l'effacement dans le [guide d'adoption](doc/fr/adoption.md).

### Modifié

- `Payload::of()`, et donc `Outbox::record()`, refusent une chaîne avec `@` ou une espace, espaces Unicode comprises :
  une charge utile porte des identifiants, jamais une adresse, un nom ou une phrase. Une charge utile relue d'un
  stockage les accepte toujours.
- Un enregistrement d'un type inconnu n'est plus mort sur-le-champ : il est retenté pendant le délai de grâce des
  types inconnus.
- `OutboxStore::claim()` et `purgeDelivered()` traitent un enregistrement sauté comme un enregistrement livré.

## 0.1.1-alpha - 2026-11-20

### Ajouté

- `OutboxRecord::OWN_EXCEPTIONS`, l'espace de noms des exceptions dont une erreur garde le message.

### Modifié

- La documentation précise que les clés d'ordre et d'idempotence sont aussi des identifiants, jamais des données
  personnelles, et que le motif d'un `UndeliverableRecord` est gardé comme dernière erreur.

### Sécurité

- Vie privée : `OutboxRecord::error()` gardait le message de n'importe quelle exception, si bien que le refus d'un
  serveur de courriel citant une adresse restait dans la dernière erreur de l'enregistrement jusqu'à sa purge ou son
  rejet. Il garde la classe et le code, comme `RuntimeException (code 550)`, et le message des seules exceptions propres
  au paquet, dont le texte nomme des types, des clés et des réglages.

## 0.1.0-alpha - 2026-11-17

### Ajouté

- `Contract\Outbox` et `StoreOutbox` : un événement consigné dans la transaction de l'écriture qu'il décrit, par type,
  avec une charge utile d'identifiants, une clé d'ordre facultative et une clé d'idempotence facultative, daté par une
  horloge PSR-20.
- `Payload` : au plus 16 chaînes, entiers, booléens ou nuls par nom, des chaînes en UTF-8 valide jusqu'à 255 octets,
  au plus 4 096 octets de JSON ; relue d'un stockage sous les mêmes bornes.
- `RecordId`, `OutboxRecord` et `RecordState` : l'identifiant stable que reçoivent les écouteurs, l'enregistrement tel
  qu'un stockage le garde, et ses états, en attente, livré et mort.
- `Contract\EventCodec`, `Codecs`, `RecordedEventCodec` et `RecordedEvent` : la liste d'autorisation des types
  d'événements, et les événements reconstruits à partir de leurs enregistrements sans `unserialize()`.
- `Relay` et `RelayReport` : des lots réclamés sous un bail, pour que des relais concurrents ne livrent jamais le même
  enregistrement, reconstruits, distribués par PSR-14 et marqués livrés après le succès ; une livraison au moins une
  fois, dans l'ordre par clé d'ordre ; les enregistrements d'un type inconnu, avec une charge utile qui n'en est pas une
  ou déclarés non livrables, morts sur-le-champ.
- `Backoff` : le délai avant qu'un enregistrement soit retenté, doublé après chaque échec jusqu'au délai le plus long,
  et les tentatives après lesquelles il est mort.
- `Housekeeping` : les enregistrements morts listés, retentés ou rejetés, les enregistrements livrés purgés après leur
  période de conservation, les enregistrements comptés par état.
- `Contract\OutboxStore`, `Memory\InMemoryOutboxStore`, et `Test\OutboxStoreTestCase`, les tests de contrat que tout
  stockage réussit.
- `SystemClock`, et les exceptions `InvalidRecord`, `UnknownEventType`, `UndeliverableRecord` et `InvalidSetting` sous
  le marqueur `OutboxException`.
- Une cible de fuzz du lecteur de charge utile et un banc d'essai d'un lot de relais.
- La documentation dans `doc/` : la consignation, les codecs, le relais, l'entretien, les stockages et un guide
  d'adoption.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
