<!-- phil-dev source-sha256=a60351a9c90da0fdc14c4cd6d8a11c21d4554f7ed98cbc3e67b86df8e6d3847a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webauthn-step-up` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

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
- `PublicKey` : clés P-256 avec ES256, clés RSA d'au moins 2048 bits avec RS256 et clés Ed25519 avec EdDSA, lues
  d'une clé COSE ou d'un SubjectPublicKeyInfo, sans bibliothèque WebAuthn tierce ; `StoredCredential` et
  `Contract\CredentialSource` lisent les clés d'accès de l'application et inscrivent chaque usage.
- La vérification de la réponse : données client de type `webauthn.get`, d'une origine permise et pas d'un cadre
  d'une autre origine, condensé de l'identifiant de partie de confiance, utilisateur présent et vérifié, clé d'accès
  de la personne, identifiant d'utilisateur, signature, et compteur qui avance ; base64url lu strictement, CBOR à
  longueurs définies et huit niveaux au plus, et bornes sur chaque partie de la réponse.
- Le mode sudo de Symfony 8.2 : `Symfony\PasskeyConfirmationVoter` décide `PASSKEY_CONFIRMED` sur une
  `SensitiveAction` et demande une nouvelle authentification quand il le refuse ; `Symfony\AuthenticationProofs`
  inscrit une confirmation comme preuves `hwk` ou `swk`, `user` et `mfa` du jeton, pour `IS_AUTHENTICATED_RECENTLY` ;
  `swk` pour une clé d'accès synchronisée, là où `phil/identity-provider-bundle` inscrit `hwk`, l'une et l'autre
  acceptées des deux côtés.
- `Symfony\SessionStore` et `Memory\InMemoryStore`, les défis et les confirmations gardés dans la session ou en
  mémoire, les 32 derniers de chaque, sous des clés qui sont des condensés. `Contract\ConfirmationStore::consume()`
  rend une confirmation et l'oublie d'un seul coup, ce sur quoi `spend()` s'appuie.
- `Symfony\LockedStore`, un magasin partagé par tous les serveurs placé sous un verrou symfony/lock par personne et
  par action : de deux requêtes qui consomment une confirmation au même moment, ou répondent à un défi, la seconde la
  trouve partie. `symfony/lock` est suggéré.
- Les cibles de fuzz `webauthn-step-up-assertion` et `webauthn-step-up-cose`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
