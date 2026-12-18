<!-- phil-dev source-sha256=376e2f2502188b5f0f88770a716eb3d022db6f592abac4e969bd2ef60e8ee535 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/preorders-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `PreorderRefused` et `InvalidPreorder` implémentent `Phil\Ddd\Exception\DomainError` : une application les attrape
  avec les autres erreurs du domaine d'un seul `catch`.
- Les événements du bundle implémentent `Phil\Ddd\Event\DomainEvent` : `occurredAt()` rend l'heure du changement, `$at`.
  `ReleaseLockMoved` et `ReleasePostponed`, qui n'avaient pas d'heure, prennent `$at` comme dernier argument de leur
  constructeur ; un écouteur qui les construit dans ses tests le passe.
- Accepte `phil/commerce-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.8.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- La fermeture douce : `Preorders::scheduleLock()` fixe, déplace ou retire l'heure de verrouillage d'une sortie encore
  ouverte et envoie `ReleaseLockMoved` ; `Preorders::reopen()` défait un verrouillage, à la main ou à l'heure, jusqu'à
  la sortie, et envoie `ReleaseReopened` (`Release::scheduleLock()`, `Release::reopen()`).
- Les rappels avant le verrouillage : `Preorders::remind()` envoie `LockReminderDue` pour les précommandes ouvertes d'une
  sortie à partir de `reminder_lead` avant son heure de verrouillage, deux semaines par défaut, au plus une fois par
  `reminder_interval`, une semaine par défaut, compté depuis la commande ; `Preorders::stopReminders()` désabonne un
  acheteur (`Preorder::remindedAt()`, `remindersStopped()`) ; `phil:preorders:remind`, avec `--batch`.
- La configuration `reminder_interval` et `reminder_lead`.

### Modifié

- `PreorderStore` gagne `remindablePreorders()` : un magasin à vous l'implémente.
- La table `phil_preorders_preorders` gagne les colonnes `reminded_at` et `reminders_stopped` : générez une migration
  (`doctrine:migrations:diff`).
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.7-alpha, publiée en même temps que cette version, qui exige la version de sécurité de
  `phil/safe-http` ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- Les sorties, annoncées avec une date estimée et une heure de verrouillage facultative ; `postpone()`, qui déplace le
  verrouillage avec la date au besoin et envoie `ReleasePostponed` ; `lock()` ; une sortie abandonnée annule ses
  précommandes ouvertes.
- Les précommandes : les lignes d'une commande passée de phil/commerce-bundle, chacune livrée à l'achat ou à la sortie,
  une sortie par commande et 100 lignes au plus ; la vente différée de la commande ouverte dans le noyau avec la
  politique de précommande et l'acompte donné ; `change()` jusqu'au verrouillage, `withdraw()` jusqu'à la facturation,
  `mayDeliver()`.
- `Preorders::release()`, qui fait sortir la sortie une seule fois et facture ses précommandes ouvertes par lots de 1 à
  1 000, les plus anciennes d'abord : le solde appelé dans le noyau, ou la précommande expirée quand son acompte n'a
  jamais été payé ; `phil:preorders:release`, avec `--batch` et `--cancel`.
- L'avis de sortie : avant tout appel de solde, chaque acheteur de la sortie est avisé, par `ReleaseNoticeDue`
  (`Preorder::notice()`, `noticedAt()`) ; une précommande n'est jamais facturée sans lui, et le solde attend le délai
  `notice_period` configuré, une durée ISO 8601, une semaine par défaut (`Preorders::DEFAULT_NOTICE_PERIOD`, `P7D`),
  pendant lequel l'acheteur peut se retirer ; `PT0S` facture au lot suivant.
- La garantie de prix : le total de la commande quand elle est passée est le prix garanti (`announcedTotal()`). Le plus
  bas total ne vaut que pour ce qui était déjà commandé : un changement avant le verrouillage baisse le prix garanti
  quand ce qui était commandé coûte moins, et ce que l'acheteur ajoute, une nouvelle ligne ou plus d'unités, s'y ajoute
  à son prix d'alors, sa part du nouveau total (`Preorder::addedUnits()`).
- `DeferredBilling::guaranteePrice()` : le prix garanti est confié à la vente différée de phil/commerce-bundle quand
  une précommande est passée et après chaque changement, pour que le noyau lui-même ne demande jamais plus
  (`DeferredSales::guaranteePrice()`) ; `Preorders::amountDue()` et `DeferredBilling::amountDue()` demandent ce que
  demande le noyau, et l'acompte, lui aussi, n'est jamais au-dessus du prix garanti. Un port maison l'implémente.
- Les événements `PreorderPlaced`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`,
  `ReleaseOut` et `ReleasePostponed`, sans données personnelles.
- Les magasins : Doctrine DBAL, en deux tables ajoutées au schéma de l'ORM, et en mémoire.
- La configuration `phil_preorders` : `store`, `connection`, `stock_commitment` et `notice_period`.
- `phil/commerce-bundle` ^0.5.6.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son jumeau français.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
