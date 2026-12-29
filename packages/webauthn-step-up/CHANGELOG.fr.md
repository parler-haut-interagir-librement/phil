<!-- phil-dev source-sha256=5386b15fda1ad370f922ab58c5b604f23170f6789d3f65f22dfe5afd6fb5d016 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webauthn-step-up` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Sécurité

- Exige `phil/webauthn` 0.2 : une clé d'accès qui se dit sauvegardée sans pouvoir l'être est refusée, de même qu'une
  réponse avec un `topOrigin`, le signe d'un cadre d'une autre origine.
- Une clé d'accès dont la possibilité d'être sauvegardée n'est plus celle de son inscription est refusée, sauf si
  l'application dit par null ne pas la connaître.

### Ajouté

- `StoredCredential::$backupEligible` : si la clé d'accès a été inscrite comme pouvant être sauvegardée. Voir
  [les clés d'accès](doc/fr/installation.md#les-clés-daccès).

### Modifié

- **Rupture.** `StoredCredential` prend tous ses arguments : `$signCount` et `$userHandle` perdent leur valeur par
  défaut, et `$backupEligible` n'en a pas. Un argument oublié désactivait sa vérification sans rien dire ; null dit que
  l'application ne connaît pas la valeur. Voir [Mise à niveau](doc/fr/upgrading.md#de-la-03-à-la-04).
- Les dépendances de développement prennent `phil/webauthn-fixtures` 0.2, la version mineure publiée avec lui, et aucune
  plus ancienne.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `Contract\StoreScope`, ce qui sépare, dans un magasin partagé par toutes les sessions, les défis et les confirmations
  d'une connexion de ceux d'une autre ; `Symfony\SessionScope` l'implémente par un secret aléatoire gardé dans la
  session de Symfony.

### Modifié

- **Rupture.** `Cache\CacheStore` prend un `StoreScope` après son pool : voir
  [le magasin en cache](doc/fr/symfony.md#le-magasin-en-cache). Les confirmations et les défis gardés avant la mise à
  jour sont redemandés.

### Sécurité

- Une confirmation gardée par `Cache\CacheStore` ne sert qu'à la connexion où elle a été donnée. Quelqu'un qui tenait
  une autre session de la même personne pouvait s'en servir, jusqu'à un jour et même après sa déconnexion, et pouvait
  remplacer le défi auquel elle répondait.
- `Cache\CacheStore` ne garde plus dans le pool l'identifiant de la personne ni le condensé de l'action, comme le disait
  sa documentation ; l'identifiant de la clé d'accès et l'heure y restent.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- `Cache\CacheStore`, les défis et les confirmations dans un pool de cache PSR-6 que tous les serveurs joignent, prêt
  pour les sessions partagées entre serveurs : des clés de 64 caractères, condensés de la personne et de l'action, que
  tout pool accepte ; un défi expire après 600 secondes et une confirmation après un jour ; une suppression que le
  pool dit échouée ne rend rien, pour qu'une confirmation ne soit jamais consommée deux fois. À placer sous
  `Symfony\LockedStore` dès que plus d'un processus sert le site. `psr/cache` est suggéré.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` et `symfony/security-core` en 8.2.2 : les versions de sécurité de Symfony du
  2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `StepUp`, la confirmation par clé d'accès avant une action sensible pour une personne déjà connectée : `options()`
  donne les options de `navigator.credentials.get()` avec la vérification de l'utilisateur exigée et un défi lié à
  l'action ; `confirm()` vérifie la réponse du navigateur et garde une `Confirmation` ; `isConfirmed()` et `spend()`
  disent si une action tient une confirmation fraîche, et la consomment. Toute réponse qui ne se vérifie pas donne le
  même `Refused` (`step_up.refused`), un défi déjà servi, jamais émis ou trop vieux donne `step_up.expired`, et une
  personne sans clé d'accès reçoit `NoPasskey`.
- `SensitiveAction` : un nom, des paramètres et une fraîcheur, `0` pour une confirmation à chaque fois, qui tombe
  après deux minutes si elle n'est jamais consommée ; son condensé SHA-256, quel que soit l'ordre des paramètres, fait
  partie du défi.
- `RelyingParty` : l'identifiant de partie de confiance, les origines, en HTTPS ou en HTTP sur localhost, sur
  l'identifiant ou ses sous-domaines, et un délai de 30 à 600 secondes, tous vérifiés à la construction.
- `StoredCredential` et `Contract\CredentialSource` lisent les clés d'accès de l'application, chacune avec sa
  `Phil\Webauthn\PublicKey` lue d'une clé COSE ou d'un SubjectPublicKeyInfo, et inscrivent chaque usage.
- La vérification par `phil/webauthn`, la bibliothèque que ce paquet partage avec `phil/identity-provider-bundle` : les
  lecteurs de clés, de CBOR, de données client et de données d'authentificateur, et les vérifications de la signature
  et du compteur, y sont écrits une seule fois, sans bibliothèque WebAuthn tierce.
- La vérification de la réponse : données client de type `webauthn.get`, d'une origine permise et pas d'un cadre
  d'une autre origine, condensé de l'identifiant de partie de confiance, utilisateur présent et vérifié, clé d'accès
  de la personne, identifiant d'utilisateur, signature, et compteur qui avance ; bornes sur chaque partie de la
  réponse.
- Le mode sudo de Symfony 8.2 : `Symfony\PasskeyConfirmationVoter` décide `PASSKEY_CONFIRMED` sur une
  `SensitiveAction` et demande une nouvelle authentification quand il le refuse ; `Symfony\AuthenticationProofs`
  inscrit une confirmation comme preuves `hwk` ou `swk`, `user` et `mfa` du jeton, pour `IS_AUTHENTICATED_RECENTLY` ;
  `swk` pour une clé d'accès synchronisée, `hwk` sinon, la règle que suit aussi `phil/identity-provider-bundle`.
- `Symfony\SessionStore` et `Memory\InMemoryStore`, les défis et les confirmations gardés dans la session ou en
  mémoire, les 32 derniers de chaque, sous des clés qui sont des condensés. `Contract\ConfirmationStore::consume()`
  rend une confirmation et l'oublie d'un seul coup, ce sur quoi `spend()` s'appuie.
- `Symfony\LockedStore`, un magasin partagé par tous les serveurs placé sous un verrou symfony/lock par personne et
  par action : de deux requêtes qui consomment une confirmation au même moment, ou répondent à un défi, la seconde la
  trouve partie. `symfony/lock` est suggéré.
- La cible de fuzz `webauthn-step-up-assertion`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
