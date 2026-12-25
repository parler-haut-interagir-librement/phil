<!-- phil-dev source-sha256=7fa342e64c539adb3554909bcb29e953ff747b80e81bad15d670ca49e6de4935 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/contracts-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- Des gabarits configurés sous `phil_contracts.templates` : un code, une version, un titre, un corps en texte, Markdown
  ou HTML dont les valeurs `{{ champ }}` sont échappées selon son format, les rôles qui signent dans l'ordre, un ordre
  séquentiel ou parallèle, un délai et une durée ; un gabarit erroné échoue à la construction du conteneur.
- Des contrats rédigés à partir de la version courante d'un gabarit, leur document fixé avec son SHA-256 et la version
  gardée ; des statuts calculés à partir des dates (brouillon, envoyé, refusé, expiré, en vigueur, échu, résilié).
- Des liens de signature : un jeton aléatoire de 256 bits, dont seul le SHA-256 est gardé, envoyés l'un après l'autre
  ou tous à la fois ; la première ouverture inscrite au journal ; une signature liée à l'empreinte du document montré,
  avec le nom tapé, l'adresse IP et le navigateur ; un lien qui signe une fois et se ferme quand le contrat est refusé,
  retiré ou expiré.
- Des rappels avec un nouveau lien qui remplace le précédent, l'expiration consignée une fois au délai, le retrait, la
  résiliation, le renouvellement à partir de la fin, et une échéance annoncée une fois.
- Le journal de chaque étape, et le certificat d'achèvement en données ou en texte.
- Les événements `ContractSent`, `SignatureRequested`, `SignatureRecorded`, `ContractCompleted`, `ContractDeclined`,
  `ContractExpired`, `ContractTerminated`, `ContractRenewed` et `ContractEnding` ; la commande
  `phil:contracts:follow-up`.
- Le stockage sur Doctrine ORM, mappé sur les modèles du Domain ; les contrats et les signatures dans une demande
  d'accès de phil/privacy-bundle.
- Les cibles de fuzz `contract-signing-token` et `contract-template-html`.
- Le squelette du paquet, sa documentation dans `doc/`, et `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`,
  chacun avec son jumeau français à côté.
