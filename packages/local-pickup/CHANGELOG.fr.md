<!-- phil-dev source-sha256=5313874086a5b561a4e02a3db34e0d6b1fa1b1923613d27cf35080ecac3ab860 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/local-pickup` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.5-alpha.

### Sécurité

- Refuse `phil/commerce-pos-bundle` avant la 0.6 : sur MySQL et MariaDB, le NIP de `Ann` ouvrait la caisse à `ann`.
  Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Corrigé

- `PickupPersonalData::export()` donne tout ce qui est gardé du client : le service, les heures de la commande, de sa
  préparation, de la fin de sa garde et de sa fin, l'heure et la source du signal d'arrivée, et, pour une remise, son
  point et la personne qu'il avait désignée.

## 0.1.4-alpha - 2026-12-26

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-11

### Ajouté

- Plusieurs services par point de ramassage : `PickupService`, `Counter` ou `Curbside`, et `PickupPoint::$services`,
  les façons dont un point remet les commandes, le comptoir seul par défaut ; `PickupPoint::offers()`.
  `Pickups::place()` prend le service que le client a choisi, sinon le premier du point, et refuse celui que le point
  n'offre pas avec la raison `service_not_offered`. Le ramassage le garde dans `Pickup::$service`, pour le personnel
  avisé d'une arrivée et pour l'avis.

### Modifié

- Une ligne de ramassage enregistrée contient `service` ; une ligne enregistrée avant n'en a pas et se relit comme
  passée au comptoir.

## 0.1.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/qr-code` 0.1.2-alpha, qui vérifie les adresses d'un contenu courriel avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `PickupPoint` et `PickupPointKind` : le comptoir d'un magasin ou un kiosque de congrès, lié à un emplacement de stock,
  avec des créneaux tirés d'une ressource de phil/reservation dont la capacité est le nombre de commandes que prend un
  créneau, une durée de créneau, un délai de préparation, une période de garde, et s'il prend de nouvelles commandes.
- `AgreedPickupPoint` : la copie du point qu'une commande garde dès qu'elle est passée — nom, adresse, emplacement de
  stock, fuseau horaire et période de garde —, pour qu'un point qui change, ferme ou n'est plus permis ne change rien
  aux commandes déjà passées.
- `PickupSlots` : les créneaux d'une période qu'un client peut choisir maintenant, ouverts, selon les règles du point,
  avec une place libre et pas avant le délai de préparation ; `check()` donne les raisons de phil/reservation, et
  `TooSoon` avec le délai de préparation.
- `Pickup` et `PickupState` : un retrait en préparation, prêt, récupéré ou échu, gardé pendant la période de garde
  convenue à partir du début de son créneau ou du moment où il est prêt, stocké sous forme de tableau prêt pour JSON et
  relu strictement.
- `Pickups` : le placement dans un créneau, la mise à disposition, l'envoi d'un nouveau code, et l'arrivée du client,
  automatique ou par son propre « Je suis là » (`ArrivalSource`), annoncée une seule fois au personnel.
- `Message\NotifyPickupReady` et `Message\NotifyPickupReadyHandler` : l'avis de disponibilité demandé par un message
  qui ne porte que le numéro de commande ; le *worker* relit le retrait, émet le code, en garde le condensé et envoie le
  `ReadyNotice`, une seule fois même quand le message est livré deux fois.
- `PickupCodes`, `IssuedCode` et `ScannedCode` : huit caractères aléatoires de la base 32 de Crockford, lus avec
  tolérance, gardés sous forme d'un condensé HMAC-SHA-256 sous une clé dérivée du secret avec HKDF et liés à la
  commande, montrés en deux groupes et sous forme
  d'un code QR dessiné par phil/qr-code, dont le contenu est relu à partir d'un lecteur.
- `Counter`, `HandOverRequest` et `HandOver` : la remise contre le code, comparé en temps constant, les tentatives
  erronées comptées et le code verrouillé à la limite, un bon code consommé aussitôt, et chaque remise journalisée avec
  le nom de la personne qui récupère et celui de la personne désignée quand quelqu'un récupère à la place du client.
- `Contract\PickupDesk` : le port qu'appellent un écran de comptoir comme une caisse de point de vente pour remettre une
  commande.
- `Expiry` et `ExpiryOutcome` : les retraits que personne n'a récupérés pendant leur période de garde terminés par
  exécutions bornées, et leurs commandes annulées et remboursées ou leurs marchandises remises en stock, selon la
  configuration.
- `PickupPersonalData` : l'export et l'effacement des noms des personnes désignées pour récupérer, et de celles qui ont
  récupéré, pour le module de confidentialité d'une application.
- Les ports `Contract\PickupRepository`, `Contract\HandOverLog`, `Contract\ReadyNoticeDispatcher`,
  `Contract\ReadyNotifier`, `Contract\ArrivalNotifier`, `Contract\ExpiredPickupCanceller` et
  `Contract\ExpiredPickupRestocker`, avec `Memory\InMemoryPickups` et `Memory\InMemoryHandOverLog` pour les tests et un
  seul processus.
- Les exceptions `InvalidPickup`, `UnknownPickup`, `PickupRefused`, `CodeRefused` et `CodeLocked`, sous
  `LocalPickupException`.
- Une cible de fuzz pour les lignes stockées et les contenus lus au lecteur, et des bancs d'essai des créneaux d'une
  semaine, de la vérification du code et d'un retrait stocké relu.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
