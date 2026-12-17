<!-- phil-dev source-sha256=af76df0580d19a4546be56acfd7d93c079c47e7fe00e1be0e47b30dd85456ade -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/share-links-bundle` sont consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilShareLinksBundle` et sa configuration `phil_share_links` : `ShareLinks` de `phil/share-links` avec le `secret`
  des jetons, la durée de vie par défaut `lifetime` en jours, la `hierarchy` et la `policy` de l'application, et son
  alerte émise comme `ShareLinkThresholdReached` par `DispatchingThresholdListener`.
- Les magasins dans Doctrine DBAL, `DbalShareLinkStore`, `DbalVisitStore` et `DbalDailySalts`, sur les tables de
  `ShareLinkTables`, et `ShareLinksSchemaListener` pour les migrations ; ou les magasins en mémoire, avec
  `store: memory`. Le sel d'un jour est tiré une fois pour tous les serveurs, et les sels des jours d'avant sont
  effacés.
- Sous `pages`, les routes de `config/routes.php` : `ShareController` ouvre un lien, ou une ressource qu'il contient,
  et le confie au `Application\Port\SharedPages` de l'application ; un lien inconnu, hors de sa portée ou dont le
  partage est désactivé répond le même 404, un lien révoqué ou expiré un 410. `LinkAddress` lit le préfixe lisible
  facultatif devant le jeton. Un lien protégé montre son formulaire de mot de passe ; le mot de passe est compté par
  le limiteur `phil_share_links_password` que le bundle définit dans FrameworkBundle, cinq essais en 15 minutes par
  lien et par adresse, puis gardé scellé par `PasswordCookie` pour la session du navigateur. `SharedPageHeaders` envoie
  `noindex`, `no-referrer` et `no-store` sur chaque réponse des routes du bundle.
- Sous `management`, les routes de `config/routes/manage.php` : `ManageController` liste les liens d'une ressource
  avec leur état et leurs visites, en crée un avec son expiration, son mot de passe, sa branche, son seuil d'alerte et
  son préfixe lisible, montre son adresse une fois, et en révoque un ; derrière l'attribut `PHIL_SHARE_LINKS_MANAGE`
  et le jeton CSRF `phil_share_links_manage`.
- La cible de fuzz `share-links-bundle-cookie`.
- Les gabarits sous `templates/` et leurs catalogues en anglais et en français, `phil_share_links`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
