<!-- phil-dev source-sha256=b4be579cfa6bb5f63750ccb5454b1a7b52f583d9c69371dda1a1dd27f78f1fae -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/invitations` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `Invitations` : invitations personnelles à une adresse courriel, gardée seulement par son condensé à clé, une seule en
  attente par adresse et par portée ; liens partagés acceptés par 1 à 10 000 personnes, depuis 1 à 16 domaines de
  courriel permis quand certains sont donnés ; liens faits de jetons de `phil/access-links`, condensés sous ses clés
  ordonnées ; ouverture sans effet ; acceptation une fois par personne avec la même adresse vérifiée ou un domaine
  permis, les droits rendus ; refus, renvoi avec un lien et une validité neufs, révocation ; `sentBy()`,
  `acceptances()`, `remainingFor()` et `purge()`.
- `InvitationPolicy` : sept jours de validité et quatre-vingt-dix au plus, vingt invitations en attente et cinquante
  créées par jour pour chaque personne qui invite, trois renvois, cinquante usages pour un lien partagé, chaque limite
  configurable.
- `Invitation`, `InvitationKind`, `InvitationStatus`, `Grant`, `IssuedInvitation`, cachée des dumps et jamais
  sérialisée, `OpenedInvitation`, `Acceptor`, `Acceptance`, `AcceptedInvitation`, `AcceptOutcome` et `Refusal`.
- `EmailAddress`, lue strictement, domaines internationalisés en Punycode par `phil/url` ; `AddressHasher` et
  `Identifier`.
- `Contract\InvitationStoreInterface`, `InMemoryInvitationStore` et `Dbal\DbalInvitationStore`, deux tables aux
  écritures conditionnelles, l'acceptation et son usage dans une même transaction.
- `Exception\InvitationsExceptionInterface`, `InvalidInvitation`, `AlreadyInvited`, `QuotaExceeded`,
  `AcceptanceRefused` et `UnknownInvitation`.
- La cible de fuzz `email-address` et le banc `InvitationsBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
