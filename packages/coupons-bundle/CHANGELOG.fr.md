<!-- phil-dev source-sha256=b3bfa1685b1a51f84304ad44f6810a5e71ba57b3bb918d0d7a2087be48d84eff -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/coupons-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

### Ajouté

- Les offres, gardées à part de leurs codes : un pourcentage ou un montant fixe sur les articles que couvrent leurs
  portées, ou des articles cachés débloqués sans rabais.
- Les coupons et leurs conditions : usages, client, premier achat seulement, dates d'ouverture et de fermeture, budget
  de rabais pour tous les usages ensemble, étiquette. Un code retiré refuse tout achat et n'est jamais redonné.
- `Coupons::check()`, qui dit ce qu'un code donne à un achat ou pourquoi il ne donne rien, avec un motif traduit en
  anglais et en français ; `redeem()`, qui compte l'usage une fois la commande passée, en une seule étape atomique, et
  `release()`, qui le rend quand la commande est annulée.
- Les codes lus comme une personne les tape, et générés en lots dans un alphabet sans caractères qui se confondent,
  jamais plus du centième de ce que le format permet ; `phil:coupons:generate`.
- Un lien qui garde un code dans la session jusqu'au paiement, à travers la connexion ; `PendingCoupon`.
- `NextOrderCoupons`, qui émet le coupon de la prochaine commande une fois une commande confirmée, une fois par
  commande.
- Le magasin dans Doctrine DBAL, trois tables ajoutées au schéma de l'ORM, et en mémoire ; tests unitaires et
  fonctionnels, une cible de fuzz pour la lecture des codes.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son miroir français.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
