<!-- phil-dev source-sha256=91eff9cc7e2797f9a847fcd833a35d771f0f77e0cf47666fdcbfad8850cad099 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/guardian-consent-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

**À la mise à niveau** : exécutez, avant le nouveau code, la migration que le prochain `doctrine:migrations:diff` écrit,
qui ajoute `handover_tried_at` à `phil_guardian_consent_minor`. Voir [Mise à niveau depuis
0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- `notice.url` accepte `{version}`, remplacé par la version affichée.

### Modifié

- **Rupture :** exige `phil/guardian-consent` 0.2, dont `Notifier::sendHandoverNotice()` dit si un message est parti et
  dont `MinorStore` gagne deux méthodes : un notificateur ou un dépôt propre à l'application les suit.
- `phil:guardian-consent:sweep` compte les membres sans adresse, et finit en échec quand un avis a échoué, en nommant le
  membre et la classe de l'erreur.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- La page d'un lien qui n'ouvre rien dit qu'une réponse plus récente a pu le remplacer : un refus ferme désormais les
  liens plus anciens qui portent sur la même fonctionnalité.

### Corrigé

- L'avis de passation est noté une fois parti, et non plus avant. Un avis en échec est réessayé au balayage suivant, et
  n'arrête plus les autres.
- Un membre sans adresse n'est plus compté comme avisé ; l'avis part quand il en a une.
- Le balayage ne demande plus à un membre de confirmer des choix qu'il a déjà confirmés.
- Une demande envoyée sur une ancienne version du texte ne mène plus au texte actuel. Les choix qu'un membre envoie
  depuis une page ouverte avant le changement du texte sont redemandés.
- Le texte des courriels ne montre plus de code HTML dans les noms, les libellés et les liens.
- L'heure d'expiration d'une demande dit si elle est à l'heure d'été.

### Sécurité

- Exige `phil/guardian-consent` 0.2.0-alpha : un refus ferme les liens plus anciens qui portent sur la même
  fonctionnalité, et une date de naissance corrigée oublie les choix qu'un membre a faits trop jeune. Les versions
  antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- Sur MySQL et MariaDB, les consentements d'`Ann` ne valent plus pour `ann`, inscrire `ann` ne remplace plus la date où
  `Ann` atteint l'âge du consentement, et exporter ou effacer un membre ou un tuteur n'en touche plus un autre :
  `member_id` et `guardian_id` ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents.
  `BinaryKeysListener` leur donne `utf8mb4_bin`.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Les avis des pages sont marqués `data-slot="alert"`, sans la classe `isAlert`, que `phil/ux-css` 0.9 n'a plus. Il leur
  faut `phil/ux-css` 0.8 ou plus : avec une version antérieure, ils perdent leur allure.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilGuardianConsentBundle` et sa configuration `phil_guardian_consent` : les clés des jetons et des parents, les
  fonctionnalités et leurs libellés, la version du texte, la durée de vie et la conservation d'une demande, les
  juridictions, la mise en page et les services de l'application ; une fonctionnalité, une version ou une juridiction
  que la bibliothèque refuse arrête la construction.
- Les magasins de phil/guardian-consent sur Doctrine ORM, mappés sur les modèles de la couche Domain : les mineurs,
  les demandes, consommées en une seule requête, et les preuves, auxquelles on ne fait qu'ajouter ; les réponses de la
  bibliothèque écrites dans une seule transaction.
- La confirmation et l'avis de passation par les transports de Mailer, jamais par une file.
- Les pages où le membre demande et confirme ses propres choix à l'âge du consentement, et la page où le parent répond
  sans compte, scellée contre les caches, les référents et les moteurs de recherche, en anglais et en français.
- Les parents nommés par HMAC-SHA256 de leur adresse sous une clé qui leur est propre.
- `phil:guardian-consent:sweep`, le balayage quotidien.
- L'exportateur et l'effaceur de phil/privacy-bundle, module `guardian_consent`, un parent retrouvé par son adresse.
- La cible de fuzzing `guardian-identifier`.
- La documentation dans `doc/`, en anglais et en français.

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Les liens de la confirmation et de l'avis de passation ne prennent plus l'hôte que la requête a nommé, que son
  client choisit : `mailer.public_origin`, l'adresse canonique du site, en donne l'origine, pour qu'un en-tête `Host`
  forgé ne puisse envoyer un titulaire de l'autorité parentale, et le jeton de confirmation, vers un autre site. Sans
  elle, ils prennent l'hôte de la requête, que `framework.trusted_hosts` doit alors borner : dans l'environnement
  `prod`, le bundle refuse de démarrer quand ni l'une ni l'autre n'est réglée. Exige `phil/url`, qui lit l'origine.
