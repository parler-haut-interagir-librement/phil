<!-- phil-dev source-sha256=9f4ca1ede7d4dc79acc7d91fff1a5aa7c2d8639defc4a01f05637b2133b2e12f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/matchmaking-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Sécurité

- Exige `phil/guardian-consent` 0.2.0-alpha : un refus ferme les liens plus anciens qui portent sur la même
  fonctionnalité. Les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-26

### Sécurité

- Exige `phil/listings` 0.2 : avec `moderation: before_publication`, une recherche modifiée une fois expirée retourne aux
  modérateurs. Avec 0.1, qui n'est plus accepté, la prolonger montrait le nouveau texte sans qu'un modérateur l'ait lu.
- Une réponse, une recherche ou un échange de contacts qui reçoit un identifiant déjà pris ne remplace plus celui qui
  l'a, même celui d'un autre membre, deux requêtes au même instant comprises. `Matchmaking::respond()` lance
  `ResponseRefused` avec `identifier_taken` ; `Matchmaking::draft()` et `ContactCards::exchange()` lancent le nouveau
  `IdentifierTaken`.

### Modifié

- **Rupture :** `PartnerListings` et `ContactExchanges` gagnent `add()`, comme `ResponseStore` de `phil/listings` : il
  écrit une nouvelle entrée sauf si son identifiant est pris, en une seule étape, et dit s'il l'a fait. Ajoutez-le à vos
  magasins quand `store` vaut `service` ; les magasins `doctrine` et `memory` l'ont, et aucune table ne change.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Deux lectures de la même paire au même instant rendent le même échange, et `ContactsExchanged` est lancé une seule
  fois.

## 0.1.2-alpha - 2026-12-22

### Corrigé

- Un code de contact dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a
  un : l'écart était d'une heure.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
- Exige `phil/guardian-consent` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Matchmaking`, le service : `draft()`, `submit()`, `edit()`, `extend()` et `close()` une recherche de partenaires,
  une sorte d'annonce de `phil/listings` ; `search()` trouve celles qui sont visibles, dont les critères rejoignent
  ceux voulus et dont le lieu convient à celui qui cherche, les plus récentes d'abord, jamais la sienne, celle d'un
  auteur bloqué, ni une dont il n'atteint pas l'âge minimal, 1 000 annonces lues et 100 montrées au plus ;
  `respond()`, `accept()`, `decline()` et `withdraw()` ; `sweep()` expire les recherches échues, rappelle une fois
  chaque auteur avant, et laisse échoir les candidatures dont le délai est passé, 1 000 de chaque lues au plus.
- Les modes d'acceptation : `AcceptanceMode::Instant` met les membres en contact dès qu'une réponse est envoyée,
  `AcceptanceMode::Application` attend l'auteur jusqu'à un délai (`MatchmakingTerms`, 7 jours par défaut) ; l'auteur
  choisit le mode en créant ou en modifiant, le site fixe celui par défaut. `acceptanceOf()` le lit.
- `decline()` prend un `DeclineReason` d'une liste fermée ; `declineReason()` le donne au seul candidat. Une
  candidature échue est refusée par `DeclineReason::NoAnswer`, qu'aucun auteur ne choisit. L'événement
  `ResponseDeclined`.
- `ResponseRecord`, ce que les mises en relation gardent de chaque réponse : auteur, délai, décision, motif de refus,
  présence.
- La présence pour le seul organisateur : `noteAttendance()` avec `Attendance` (venu, excusé, absent) pour un
  partenaire mis en contact, `attendance()` lue du seul auteur.
- Le temps de réponse sur activation : `responseTimeOf()` donne un `ResponseTime`, la médiane des 20 dernières
  décisions de l'auteur (3 au moins), quand le site donne `ResponseTimeOptIns` et que l'auteur l'a choisi.
- `searchWidening()` avec `WideningSearch` et `WideningStep` : jusqu'à cinq requêtes, chacune lancée une fois ses
  minutes d'attente passées, chaque annonce une fois, en `WidenedMatch` avec l'étape qui l'a trouvée.
- Les mises en contact par consentement mutuel : `Introduction`, et les événements `PartnersIntroduced` et
  `IntroductionEnded`, identifiants seulement.
- `PartnerQuery`, `PlacePreference` (en ligne, près d'un secteur, près d'un secteur ou en ligne, secteurs comparés sans
  casse), `PartnerMatch` (le secteur sans le lieu exact, jamais l'auteur) et `SweepResult`.
- `Participation`, demandée avant chaque étape : `GuardianConsentParticipation`, un mineur une fois qu'un tuteur a
  consenti par `phil/guardian-consent`, vérifié de nouveau à la mise en contact ; `AdultsOnlyParticipation`, un membre
  d'âge connu au moins égal à l'âge adulte.
- `ContactCards` : des contacts échangés par code QR. `offer()` donne un `ContactCode` (15 minutes par défaut) pour le
  membre, écrit par `ContactCodeSigner` comme l'adresse de la page `contact_url` signée par l'`UriSigner` de Symfony
  sous une clé dérivée de `contact_secret`, en une seule graphie ; `exchange()` le vérifie, ainsi que la participation et les blocages des deux membres, et
  garde un seul `ContactExchange` par paire ; `mayShowContact()`, `annotate()` avec une note que seul son auteur lit,
  `forget()` pour les deux, `exchangesOf()`. L'événement `ContactsExchanged` ; le port `ContactExchanges`.
- `PartnerListings` (annonces et modes d'acceptation) et `ResponseRecords` (les traces des réponses), séparés ;
  `InMemoryPartnerListings` garde les deux, avec `InMemoryResponses` et `InMemoryContactExchanges`, pour les tests.
- Le magasin `doctrine` : `DbalPartnerListings`, `DbalResponseRecords`, `DbalResponses` et `DbalContactExchanges` dans
  quatre tables de `MatchmakingTables` sous un préfixe, sur toute plateforme que Doctrine DBAL prend en charge, clés
  comparées octet par octet sous MySQL ; `MatchmakingSchemaListener` les ajoute au schéma des migrations de l'ORM ;
  une ligne que le bundle n'a pas écrite est refusée par `StoredRowUnreadable`.
- L'événement `ListingExpiresSoon` et la commande `phil:matchmaking:sweep`.
- Les exceptions `MatchmakingException`, `ParticipationRefused`, `UnknownListing`, `UnknownResponse`,
  `UnknownExchange`, `ExchangeRefused`, `InvalidContactCode`, `InvalidQuery` et `StoredRowUnreadable`.
- `PhilMatchmakingBundle` : la configuration `phil_matchmaking` (sorte, magasin, connexion et préfixe des tables,
  bornes de la sorte, participation, fonction de tuteur, âge adulte, acceptation par défaut, délai de réponse, temps de
  réponse, secret, adresse et durée des codes de contact), vérifiée à la construction du conteneur, et ses services.
- Les cibles de fuzz `matchmaking-query` et `matchmaking-contact-code`, et le banc `MatchmakingBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
