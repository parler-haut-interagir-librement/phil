<!-- phil-dev source-sha256=424978c1a22b722cdc468f00d136fd97b5e1b0f91083accd6e4703e9524e3cc6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/idempotency` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.3-alpha.

### Corrigé

- Une réservation et le résultat gardé durent le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

## 0.3.2-alpha - 2026-12-15

### Ajouté

- `Exception\WriteNotConfirmed` : le stockage n'a pas confirmé une écriture de la clé.

### Sécurité

- `CacheIdempotencyStore` ignorait le résultat du `save()` du pool : quand le pool n'écrivait pas la réservation — un
  stockage plein, en lecture seule ou injoignable —, `reserve()` la renvoyait tout de même, l'opération s'exécutait, et
  une requête ultérieure avec la même clé pouvait l'exécuter de nouveau. Une écriture que le pool ne confirme pas lève
  désormais `WriteNotConfirmed`, et une réservation n'est jamais renvoyée sans avoir été écrite.
- `IdempotencyGuard::run()` préserve l'exclusion quand l'issue n'est pas écrite : une réponse que le stockage n'a pas
  confirmée est renvoyée quand même, la clé restant réservée jusqu'à l'expiration de sa réservation, plutôt qu'une
  exception qui pousserait l'appelant — une nouvelle tentative de Messenger — à exécuter l'opération de nouveau. Un
  échec non écrit laisse passer l'exception de l'opération elle-même.

## 0.3.1-alpha - 2026-11-27

### Modifié

- `Messenger\IdempotencyMiddleware` porte le `#[AsMessageMiddleware(bus: '*')]` de Messenger : enregistré comme
  service autoconfiguré, il va sur chaque bus sans y être listé. Un bus dont la configuration le liste le garde là où
  la configuration le place ; un service avec `autoconfigure: false` reste sur les bus qui le listent.
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6).

## 0.3.0-alpha - 2026-11-17

Le *middleware* Messenger compare le contenu d'un message et refuse une clé réutilisée
avec un autre contenu. Voir [Passer de la 0.2](doc/fr/messenger.md#passer-de-la-02).

### Ajouté

- `Contract\FingerprintedMessage` : un message nomme les champs de son intention avec `idempotencyFingerprint()`.
- `Messenger\IdempotencyStamp::$fingerprint`, donné au constructeur comme `PayloadFingerprint` : l'empreinte de
  l'intention calculée par le producteur, que le *middleware* compare à la place du message.
- Le deuxième argument de `Messenger\IdempotencyMiddleware`, `$compareContent`, vrai par défaut ; faux ne compare que
  la classe du message. `IdempotencyMiddleware::MAX_DEPTH`, la profondeur à laquelle le contenu d'un message est lu.

### Modifié

- `Messenger\IdempotencyMiddleware` calcule l'empreinte de la classe du message et de son contenu — l'empreinte du
  tampon, sinon l'`idempotencyFingerprint()` du message, sinon chaque propriété du message, lue jusqu'à 32 niveaux — au
  lieu de la classe seule. Une clé réutilisée avec un autre contenu est refusée avec
  `UnrecoverableMessageHandlingException`, comme une requête HTTP qui réutilise une clé avec un autre corps ;
  auparavant, le second message était acquitté sans ses *handlers*. Un message dont le contenu ne peut pas être lu —
  une fermeture, une ressource, des octets qui ne sont pas en UTF-8 — et qui ne donne aucune empreinte est refusé de la
  même façon.

## 0.2.0-alpha - 2026-11-14

### Corrigé

- Une exécution qui a survécu à sa réservation ne peut plus écraser l'exécution qui a réservé la clé après elle.
  Auparavant, une fois une réservation expirée et une seconde exécution avec la même clé commencée, le `complete()` ou
  le `fail()` de la première écrivait par-dessus l'enregistrement de la seconde : un échec tardif laissait une troisième
  requête s'exécuter à côté de la seconde, et une réponse tardive était rejouée à la place de celle de la seconde
  exécution. Le résultat n'est maintenant écrit que tant que la clé est encore détenue sous le jeton de sa réservation,
  et une réservation perdue lève `Exception\ReservationLost` au lieu d'être écrite.

### Ajouté

- `IdempotencyReservation` : la prise d'une exécution sur une clé, avec sa portée, sa clé et un jeton aléatoire ;
  `IdempotencyDecision::$reservation`, fixée par `IdempotencyGuard::begin()` sur `Proceed`, et
  `IdempotencyDecision::reserved()`.
- `Exception\ReservationLost`, levée par `complete()` et `fail()` des stockages et de la garde quand la clé n'est plus
  détenue sous la réservation. `IdempotencyGuard::run()` la lève après une opération terminée trop tard, et lève
  l'exception propre à l'opération quand seul son échec n'a pas pu être écrit.

### Modifié

- `Contract\IdempotencyStore::reserve()` retourne l'`IdempotencyReservation`, ou `null` quand la clé est prise, au
  lieu d'un booléen ; `complete()` et `fail()` reçoivent cette réservation au lieu de la portée et de la clé, et
  n'écrivent que tant que l'enregistrement détient encore son jeton. `IdempotencyGuard::complete()` et `fail()`
  reçoivent la réservation de la décision au lieu de la portée et de la clé.
- `Store\DbalIdempotencyStore` : la table de `Store\IdempotencyTable` a une colonne `token`, `CHAR(32)` et non nulle, et
  l'achèvement et l'échec sont un `UPDATE … WHERE token = ?`. Une table créée par la 0.1.0-alpha a besoin de la
  colonne : ajoutez-la, ou supprimez la table et laissez la migration la recréer, puisque ses clés ne durent que leur
  période de conservation.
- `Store\CacheIdempotencyStore` garde le jeton dans chaque entrée et le vérifie sous le verrou de la clé avant d'écrire
  un résultat. Une entrée écrite par la 0.1.0-alpha ne détient aucun jeton : une exécution réservée avant la mise à
  niveau perd son achèvement.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- Les clés et les empreintes : `IdempotencyKey`, lue dans l'en-tête `Idempotency-Key` sous ses formes entre guillemets
  et nue ; `IdempotencyScope` ; `PayloadFingerprint`, d'une requête ou des parties de toute opération.
- Des enregistrements en trois états : `IdempotencyState` (en cours, terminé, en échec), `IdempotencyRecord` avec son
  expiration et `secondsLeft()`, `StoredResponse`.
- La règle : `IdempotencyDecision` et `IdempotencyOutcome` (`Proceed`, `Replay`, `Reused`, `InProgress`) ; une
  exécution en échec reprend avec la même charge utile et en refuse une autre.
- `IdempotencyGuard`, qui déroule la séquence du stockage : `run()` autour d'une opération, `begin()`, `complete()` et
  `fail()` pour un appelant qui voit le début et la fin séparément ; `IdempotentRun`.
- Le port `Contract\IdempotencyStore`, et deux adaptateurs : `Store\DbalIdempotencyStore` avec sa table
  `Store\IdempotencyTable`, dont la portée et la clé se comparent octet par octet sur MySQL et MariaDB, et
  `Store\CacheIdempotencyStore` sur un bassin PSR-6 sous un verrou Symfony.
- Messenger : `Messenger\IdempotencyMiddleware`, qui traite un message reçu une seule fois par clé, et
  `Messenger\IdempotencyStamp` ; le `MessageIdStamp` de Messenger est la clé quand aucun tampon n'est donné.
- Des exceptions : `IdempotencyException`, `InvalidIdempotencyValue`, `MissingIdempotencyKey`,
  `IdempotencyKeyReused`, `RequestInProgress` avec son `retryAfter`.
- Une cible de fuzz pour le lecteur de l'en-tête, et un test de huit processus qui réservent la même clé en même temps.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, en anglais et en français.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
