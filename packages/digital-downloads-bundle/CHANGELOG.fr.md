<!-- phil-dev source-sha256=08cbb72d6af25fdd22f5c63852f029ce762435f0c7f3a4c92156090f05725791 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/digital-downloads-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.8.

## 0.2.1-alpha - 2026-12-29

### Sécurité

- Refuse `phil/commerce-bundle` avant la 0.8 : sur MySQL et MariaDB, ces versions prenaient l'une pour l'autre deux
  commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

## 0.2.0-alpha - 2026-12-26

### Sécurité

- `pages.public_origin` : les liens secrets des courriels sont générés sur l'adresse canonique du site, quel que soit
  l'en-tête `Host` de la requête. Un `Host` falsifié pouvait envoyer le secret d'une page de téléchargement à un autre
  site.
- Le formulaire qui renvoie la page ne dit plus, par son temps de réponse, si une adresse a des achats : les droits sont
  lus et le courriel envoyé après la réponse.
- Un courriel refusé est journalisé sans son message, qui répète souvent l'adresse de l'acheteur.
- `pages.stamp_ttl`, un jour par défaut : les PDF marqués, qui nomment leur acheteur, quittent le cache. Ils y restaient
  pour de bon.

### Modifié

- **Rupture.** Avec `pages`, le bundle refuse de démarrer dans l'environnement `prod` quand ni `pages.public_origin` ni
  `framework.trusted_hosts` n'est réglé.
- Exige `phil/digital-downloads` 0.3, et `phil/url`.
- Les PDF marqués sont mis en cache sous une autre clé. Ceux de la 0.1 n'expirent jamais : videz une fois le pool de
  `pages.stamp_cache`.
- Le refus d'un nom dans le formulaire d'un produit gratuit annonce 160 caractères, le plus que la marque contient à
  côté de la commande ; la réponse des deux formulaires invite à refaire la demande quand rien n'arrive.
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- La recette Flex de cette version est `recipe/0.2`, avec `public_origin` en commentaire parmi les pages ; `recipe/0.1`
  reste telle que publiée.

### Corrigé

- Une nouvelle page de téléchargement s'ouvre une fois son courriel accepté : un courriel refusé laissait l'acheteur
  sans aucun lien valide.
- Un courriel refusé par le serveur ne fait plus répondre 500 aux formulaires, et un lien de confirmation refusé ne fait
  plus attendre une minute.
- Un paiement n'échoue plus sur un nom d'acheteur qui ne peut pas être marqué, ni sur une adresse à laquelle aucun
  courriel ne peut être écrit ; les deux formulaires refusent une telle adresse avec leur erreur.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilDigitalDownloadsBundle` et sa configuration `phil_digital_downloads` : `Downloads` de `phil/digital-downloads`
  sur le `catalog` de l'application, des liens signés par `uri_signer` pour `link_lifetime`, les droits et les pages
  dans Doctrine DBAL ou en mémoire, et `DownloadsSchemaListener` pour les migrations.
- `CommercePurchases`, le pont avec `phil/commerce-bundle` sous `commerce` : les produits des lignes de téléchargement
  d'une commande payée accordés à l'adresse que donne `Application\Port\Recipients` (`Recipient`), révoqués une fois
  la commande remboursée en entier ou annulée ; un remboursement partiel ne révoque rien ; une ligne qui ne peut être
  accordée est journalisée, jamais levée pendant que le paiement est appliqué. `phil/commerce-bundle` est suggéré, pas
  exigé. Avec `pages`, l'acheteur reçoit l'adresse de sa page de téléchargement par courriel ; un courriel que le
  transport refuse est journalisé. `Recipient` porte la langue de ce courriel.
- `Giveaways` de `phil/digital-downloads`, avec `confirmation_lifetime`, ses demandes dans Doctrine DBAL ou en mémoire,
  et la commande `phil:digital-downloads:purge` qui retire les demandes jamais confirmées.
- `MigrateKeysCommand`, `phil:digital-downloads:migrate-keys`, avec `commerce` et le magasin Doctrine : les droits que
  `phil/digital-downloads` 0.1 gardait sous l'adresse entièrement en minuscules déplacés vers l'adresse que `Recipients`
  donne pour leur commande ; une clé que deux boîtes partagent est refusée et listée, et la commande se termine alors
  en échec ; rien n'est déplacé sans `--force`.
- Sous `pages`, les routes de `config/routes.php` : la page de téléchargement à son adresse secrète, chaque format signé
  pour la route de téléchargement ; le formulaire qui renvoie la page, avec la même réponse que l'adresse ait acheté ou
  non ; le téléchargement, servi depuis `directory` par `BinaryFileResponse` ou lu par le service `reader`, un PDF
  marqué gardé dans `stamp_cache` ; le formulaire d'un produit gratuit, qui envoie un lien de confirmation par
  courriel, et la page de ce lien, qui accorde les fichiers par un bouton, jamais sur son GET, puis ouvre et envoie la
  page de téléchargement.
- Les pages privées, jamais mises en cache ni indexées, sans référent ; les formulaires vérifiés par le jeton CSRF sans
  état `phil_digital_downloads` ; les gabarits et la mise en page remplaçables ; les courriels en texte brut par les
  transports de Mailer, en anglais et en français.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_digital_downloads.yaml`, avec le
  catalogue à écrire et les pages en commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Les dépendances de développement prennent `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- Exige `phil/digital-downloads` 0.2.0-alpha ou plus récent, sa dernière version de sécurité.
