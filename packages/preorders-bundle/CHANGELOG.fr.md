<!-- phil-dev source-sha256=816a3f7b11e091b1316477a2169c01e474496b1a5f4ee9973a70eba39858be94 -->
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
  politique de précommande et l'acompte donné ; `change()` jusqu'au verrouillage, `withdraw()` jusqu'à la sortie,
  `mayDeliver()`.
- `Preorders::release()`, qui fait sortir la sortie une seule fois et facture ses précommandes ouvertes par lots de 1 à
  1 000, les plus anciennes d'abord : le solde appelé dans le noyau, ou la précommande expirée quand son acompte n'a
  jamais été payé ; `phil:preorders:release`, avec `--batch` et `--cancel`.
- Les événements `PreorderPlaced`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`,
  `ReleaseOut` et `ReleasePostponed`, sans données personnelles.
- Les magasins : Doctrine DBAL, en deux tables ajoutées au schéma de l'ORM, et en mémoire.
- La configuration `phil_preorders` : `store`, `connection` et `stock_commitment`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son jumeau français.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
