<!-- phil-dev source-sha256=c2e1c496750a94e7bd30e57e85a124cd8e29ff775a6821f6999eb5712e91a90e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/external-entitlements` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- Un paiement livré en retard, ou deux fois, ne raccourcit plus une période déjà payée : un paiement Ko-fi de décembre
  lu après celui de janvier coupait le mois de la personne. La fin la plus tardive est gardée, pour une adhésion échue ou
  annulée de toute plateforme. Voir
  [Comment une adhésion devient des droits](doc/fr/usage.md#comment-une-adhésion-devient-des-droits).

## 0.2.0-alpha - 2026-12-26

### Ajouté

- `Contract\EmailMembers`, le port par lequel l'application nomme le membre qui a payé avec une adresse courriel,
  rapprochée d'une adresse que le compte a confirmée, et `HashedEmailMembers`, son implémentation par défaut : le
  SHA-256 de l'adresse, pour que rien ne soit gardé en clair. `KofiWebhook`, `KofiPayment::fromJson()` et
  `fromDocument()` le prennent.

### Modifié

- `Ledger` : un niveau changé au paiement d'une adhésion échue ou annulée, comme sur Ko-fi, prend effet avec ce
  paiement ; les fonctions de l'ancien niveau gardent la fin jusqu'à laquelle elles étaient payées, alors qu'elles
  étaient avant prolongées jusqu'à la fin de la nouvelle période.

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `Entitlement` : une fonction détenue par un membre d'une source d'un début à une fin, ou sans fin ; semi-ouverte, en
  UTC.
- `Membership` et `MembershipStatus` : ce qu'un adaptateur a lu d'un soutien — actif, échu, annulé, révoqué ou abonné
  qui n'a jamais payé —, les niveaux détenus et la fin de la période payée.
- `FeatureMap` : les fonctions de chaque niveau et de tout soutien qui paie ; des niveaux plutôt qu'un montant minimal.
- `Ledger` : applique une adhésion et rend chaque `Change` (accordé, prolongé, raccourci, terminé) ; un soutien échu ou
  annulé garde chaque fonction jusqu'à la fin de la période payée, un remboursement ou une fraude y met fin
  maintenant ; `reconcile()` relit une source, la lit en entier avant de l'appliquer, et met fin aux droits ouverts des
  membres qu'elle ne liste plus ; `has()` et `features()` à un moment.
- `Contract\EntitlementStore` et `InMemoryEntitlementStore`.
- `Patreon\PatreonMember` : une ressource de membre de l'API v2 lue en une adhésion, sa période payée d'après le
  prochain paiement, ou d'après le dernier paiement réussi et sa cadence ; chaque refus avec son endroit ; 4 Mio au plus.
- `Patreon\PatreonWebhook` : la signature HMAC-MD5 vérifiée en temps constant ; les événements de membre lus, les
  suppressions comme des annulations ; les autres événements ignorés.
- `Patreon\PatreonMembers` : chaque membre d'une campagne, par pages de 500, sans redirection, une attente bornée, une
  page suivante seulement sur l'API de Patreon, 1000 pages au plus.
- `Kofi\KofiPayment` : un paiement d'abonnement de Ko-fi lu comme une adhésion annulée payée pour un mois, si bien
  qu'un paiement tardif ou rejoué n'ouvre jamais un droit sans fin ; les dons, les commandes et les achats en boutique
  ignorés ; l'identifiant de membre comme le SHA-256 de l'adresse courriel, le niveau d'après le nom du palier.
- `Kofi\KofiWebhook` : le jeton de vérification du champ `data` comparé en temps constant avant la lecture du
  paiement.
- `GitHubSponsors\GitHubSponsorship` : chaque action d'un contenu `sponsorship` lue — en vigueur comme active sans
  fin, une annulation annoncée finissant à sa date d'effet, une annulation, une baisse de palier annoncée ignorée
  jusqu'à ce qu'elle prenne effet —, les commandites uniques ignorées.
- `GitHubSponsors\GitHubSponsorsWebhook` : la signature HMAC-SHA256 vérifiée en temps constant ; les autres
  événements ignorés.
- `GitHubSponsors\GitHubSponsors` : chaque commanditaire mensuel actif d'un utilisateur ou d'une organisation par
  l'API GraphQL, les privés compris, par pages de 100, sans redirection, 1000 pages au plus, indisponible sur une
  erreur GraphQL.
- `OpenCollective\OpenCollectiveMembers` : chaque contributeur récurrent actif d'un collectif par l'API GraphQL v2,
  une adhésion par compte avec chaque palier, payée jusqu'au plus tardif des prochains paiements ; les webhooks non
  signés d'Open Collective ne sont pas lus.
- Un identifiant peut contenir `=`, le remplissage des identifiants de nœud de GitHub.
- `ExternalEntitlementsException`, `InvalidEntitlement`, `InvalidPayload`, `RejectedWebhook` et `SourceUnavailable`.
- Les cibles de fuzz `patreon-member`, `kofi-payment` et `github-sponsorship`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
