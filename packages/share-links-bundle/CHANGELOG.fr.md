<!-- phil-dev source-sha256=f0bee94e5e3818b4ce018b53660a4d9a19229838847508c2173102fbeac83882 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/share-links-bundle` sont consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Sécurité

- Exige `phil/share-links` 0.1.1, qui vérifie le mot de passe d'un lien en entier : avant elle, un autre mot de passe qui
  ne différait qu'après le 72e octet, ou après un octet nul, ouvrait le lien. La version antérieure n'est plus acceptée.
  Un lien dont le mot de passe dépasse 72 octets ne s'ouvre plus avec lui : créez-en un nouveau, et révoquez l'ancien.
- `DbalShareLinkStore` écrit l'alerte et la révocation d'un lien chacune dans un seul `UPDATE` conditionnel : une ouverture
  qui atteint le seuil d'alerte n'efface plus une révocation faite entre-temps. Les tables ne changent pas.

### Ajouté

- `DbalShareLinkStore` refait le hachage d'un mot de passe à une ouverture avec le bon, quand ses réglages ont changé. Il
  n'écrit que le hachage, si bien qu'une révocation faite entre-temps reste. Les tables ne changent pas.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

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
  lien et par adresse, puis gardé scellé par `PasswordCookie` pour la session du navigateur. Le formulaire de mot de
  passe porte le jeton CSRF `phil_share_links_password`, gardé dans la session ; un envoi sans lui répond 403 avant
  d'être compté comme un essai. `SharedPageHeaders` envoie `noindex`, `no-referrer` et `no-store` sur chaque réponse
  des routes du bundle.
- Sous `management`, les routes de `config/routes/manage.php` : `ManageController` liste les liens d'une ressource
  avec leur état et leurs visites, en crée un avec son expiration, son mot de passe, sa branche, son seuil d'alerte et
  son préfixe lisible, montre son adresse une fois, et en révoque un ; derrière l'attribut `PHIL_SHARE_LINKS_MANAGE`
  et le jeton CSRF `phil_share_links_manage`.
- Sous `subscriptions`, les routes de `config/routes/subscriptions.php` : le lecteur d'une page partagée s'abonne à
  ses changements avec une adresse courriel, vérifiée par `phil/email-address`, et la confirme depuis le courriel
  qu'envoie `SubscriptionMailer` (double inscription, un lien qui fonctionne deux jours) ; `SubscriptionController` ne
  change rien sur un GET, porte le jeton CSRF `phil_share_links_subscription` et compte les demandes par le limiteur
  `phil_share_links_subscription`, cinq l'heure par lien et adresse du client et par lien et adresse courriel.
  `Subscriptions::changed()` écrit aux lecteurs confirmés de chaque lien qui partage une ressource, ou la couvre, tant
  que le lien s'ouvre ; chaque courriel porte un désabonnement en un clic (RFC 8058). Les abonnements sont gardés par
  `DbalSubscriptionStore` dans `phil_share_link_subscriptions`, ou en mémoire ; le jeton de leurs courriels comme son
  hachage à clé, et le jeton avec l'adresse du lien scellés par `SubscriptionSeal`.
- Des tests montrent que n'importe quel préfixe lisible, ou aucun, ouvre le même lien, et qu'aucun préfixe n'ouvre un
  lien sans son jeton.
- La cible de fuzz `share-links-bundle-cookie`.
- Les gabarits sous `templates/` et leurs catalogues en anglais et en français, `phil_share_links`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Les liens des courriels d'un abonnement ne prennent plus l'hôte que la requête a nommé, que son client choisit :
  `subscriptions.public_origin`, l'adresse canonique du site, en donne l'origine, pour qu'un en-tête `Host` forgé ne
  puisse envoyer le jeton d'une confirmation, ou l'adresse d'une page partagée, vers un autre site. Sans elle, ils
  prennent l'hôte de la requête, que `framework.trusted_hosts` doit alors borner : dans l'environnement `prod`, le
  bundle refuse de démarrer quand les lecteurs s'abonnent et que ni l'une ni l'autre n'est réglée. Exige `phil/url`,
  qui lit l'origine.
