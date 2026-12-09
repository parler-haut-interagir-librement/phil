<!-- phil-dev source-sha256=d74e548fd323c4b77894004bb52aa82e692212601f5a159430177d63089b3e73 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/preorders-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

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
  `notice_period` configuré (ISO 8601, `PT0S` par défaut), pendant lequel l'acheteur peut se retirer.
- La garantie de prix : le total de la commande quand elle est passée ou changée par l'acheteur est gardé comme total
  annoncé (`announcedTotal()`) ; `Preorders::amountDue()` ne demande jamais, une fois facturée, plus que ce total moins
  ce qui est payé ; `DeferredBilling::amountDue()` lit ce que demande le noyau.
- Les événements `PreorderPlaced`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`,
  `ReleaseOut` et `ReleasePostponed`, sans données personnelles.
- Les magasins : Doctrine DBAL, en deux tables ajoutées au schéma de l'ORM, et en mémoire.
- La configuration `phil_preorders` : `store`, `connection`, `stock_commitment` et `notice_period`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son jumeau français.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
