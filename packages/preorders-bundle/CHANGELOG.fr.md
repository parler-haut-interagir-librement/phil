<!-- phil-dev source-sha256=8dc6a40f245a8ffb9a2d90302c0ea752f637e2e2c7c8585355313251459852e9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/preorders-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.5.0-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Ajouté

- `PreorderFailures` : donné à chaque appel de `Preorders::release()` ou `cancel()` d'un passage, il recueille ce qui a
  échoué au lieu de le lever.
- Chaque précommande qui échoue est inscrite au journal, dans le canal `phil_preorders`.

### Modifié

- La documentation prélève le solde par `OffSessionCharges` de `phil/commerce-bundle`, une fois par clé, au lieu d'une
  ligne à vous.
- `phil:preorders:release` énumère les précommandes qui ont échoué et sort en erreur à la fin du passage, au lieu de
  laisser passer la première exception.
- Un avis de sortie qui échoue ne retient que le solde de sa précommande.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Corrigé

- Une précommande dont le solde ne pouvait pas être appelé, parce qu'un écouteur de `BalanceCalled` levait une exception
  par exemple, arrêtait la commande au même endroit à chaque passage : les suivantes n'étaient jamais facturées, et les
  précommandes non confirmées jamais annoncées de nouveau. Le passage continue maintenant, et remet à neuf le
  gestionnaire d'entités que Doctrine a fermé. `--cancel` fait de même.

## 0.4.0-alpha - 2026-12-26

La [mise à niveau](UPGRADE.fr.md) dit ce qu'une application change.

### Ajouté

- `Preorders::confirmNotice()` : l'application confirme qu'un acheteur est avisé de la sortie, ce qui fait partir le
  délai d'avis. `Preorder::noticeRequestedAt()`, `requestNotice()` et `awaitsNotice()`.
- `Preorders::confirmCancellation()` : l'application confirme qu'elle a pris en charge une précommande annulée,
  remboursement compris. `Preorder::cancellationDueAt()`, `awaitsCancellationNotice()`, `retryCancellationNotice()` et
  `confirmCancellation()`.
- `Preorders::confirmBilling()` : l'application confirme qu'elle a pris en charge une précommande facturée, débit
  compris, ou expirée. `Preorder::billingDueAt()`, `awaitsBillingNotice()`, `retryBillingNotice()` et
  `confirmBilling()`.
- La configuration `notice_retry`, une heure par défaut : combien de temps un avis, ou une précommande facturée, expirée
  ou annulée, attend d'être confirmé avant que son événement ne parte de nouveau.
- Le port `Application\Port\UnitOfWork`, avec `DoctrineUnitOfWork`.

### Modifié

- **Rupture.** Une précommande n'est facturée qu'une fois son avis confirmé : une application qui n'appelle pas
  `confirmNotice()` ne facture personne, et se fait redemander les mêmes avis.
- **Rupture.** La table `phil_preorders_preorders` gagne les colonnes `notice_requested_at`,
  `cancellation_due_at` et `billing_due_at` : générez une migration (`doctrine:migrations:diff`).
- **Rupture.** `PreorderCancelled` part de nouveau tant que `confirmCancellation()` n'est pas appelée : un écouteur
  rembourse une fois par paiement, puis confirme.
- **Rupture.** `PreorderBilled` et `PreorderLapsed` partent de nouveau tant que `confirmBilling()` n'est pas appelée : un
  écouteur débite une fois par numéro de commande, puis confirme. Les précommandes facturées ou expirées avant la mise à
  niveau ne sont pas annoncées de nouveau.
- **Rupture.** `PreorderStore` gagne `unconfirmedCancellations()` et `unconfirmedBillings()` : un magasin à vous les
  implémente.
- **Rupture.** `Preorders` prend un `UnitOfWork` comme troisième argument, et `PreorderStore::unnoticedPreorders()`
  l'heure de la dernière demande comme deuxième.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

### Corrigé

- Une annulation dont l'écouteur a échoué, ou dont le processus s'est arrêté avant le départ de l'événement, est
  annoncée de nouveau : la précommande était déjà annulée, un second `Preorders::cancel()` la sautait, et son acheteur
  n'était jamais remboursé. Un échec n'arrête plus les autres précommandes du lot.
- Une précommande facturée ou expirée dont l'écouteur a échoué, ou dont le processus s'est arrêté avant le départ de
  l'événement, est annoncée de nouveau : le solde était appelé, mais son acheteur n'était jamais débité. Un échec
  n'arrête plus les autres précommandes du lot.

### Sécurité

- `phil:preorders:release` enregistre le solde qu'elle appelle. La vente différée ne changeait qu'en mémoire alors que
  la précommande était écrite comme facturée : le solde n'était jamais demandé, et les biens pouvaient partir au prix de
  l'acompte. Avec `--cancel`, ou un acompte jamais payé, la vente restait ouverte et gardait son stock. Chaque
  précommande est maintenant écrite avec sa vente dans une seule transaction.
- Un acheteur dont l'avis de sortie a échoué n'est plus débité sans lui : la précommande était marquée avisée avant la
  remise de l'avis, et un second passage la sautait. Un échec n'arrête plus les autres avis du lot.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `PreorderRefused` et `InvalidPreorder` implémentent `Phil\Ddd\Exception\DomainError` : une application les attrape
  avec les autres erreurs du domaine d'un seul `catch`.
- Les événements du bundle implémentent `Phil\Ddd\Event\DomainEvent` : `occurredAt()` rend l'heure du changement, `$at`.
  `ReleaseLockMoved` et `ReleasePostponed`, qui n'avaient pas d'heure, prennent `$at` comme dernier argument de leur
  constructeur ; un écouteur qui les construit dans ses tests le passe.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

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
