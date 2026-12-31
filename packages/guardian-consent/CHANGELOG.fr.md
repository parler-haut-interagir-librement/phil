<!-- phil-dev source-sha256=f40ab4d9f862e939b5a611f0ebddf89eb6221d91948ca06fc7067f6c8a77529f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/guardian-consent` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `SweepReport` compte les membres sans adresse, `$handoverWithoutAddress`, et nomme ceux dont l'avis a échoué avec la
  classe de l'exception, `$handoverFailures`. `Minor` et l'export disent quand l'avis a été essayé la dernière fois.

### Modifié

- **Rupture :** `Notifier::sendHandoverNotice()` dit si un message est parti, et `MinorStore` gagne `claimHandover()` et
  `markHandoverNoticed()`.
- Exige `phil/ddd` 0.1, le vocabulaire commun des bibliothèques et des bundles qui modélisent un domaine.
  `InvalidConsent`, `InvalidIdentifier`, `ConsentNotRequired`, `ExpiredRequest` et `NotAGuardian` implémentent
  `Phil\Ddd\Exception\DomainError` : une application les attrape avec les autres erreurs du domaine d'un seul `catch`.
  `InvalidConfiguration`, `UnknownJurisdiction` et `InvalidToken`, un réglage et un lien qui n'ouvre rien, ne sont pas
  des erreurs du domaine et restent tels quels.

### Corrigé

- L'avis de passage de relais est noté une fois parti, et non plus avant. Un avis en échec est réessayé au balayage
  suivant, et n'arrête plus les autres.
- Un membre sans adresse n'est plus compté comme avisé ; l'avis part quand il en a une.
- Le balayage ne demande plus à un membre de confirmer des choix qu'il a déjà confirmés.
- Un membre effacé, ou qui confirme ses choix, pendant qu'un balayage envoie les avis n'est plus remis comme il était.

### Sécurité

- Un refus annule les autres demandes en attente qui portent sur la fonctionnalité refusée : un oui à un ancien lien ne
  l'ouvre plus. `decide()` refuse aussi une demande envoyée avant ce refus.
- Corriger une date de naissance oublie un passage de relais fait avant le nouvel âge du consentement : les choix faits
  trop jeune ne reprennent plus effet sans confirmation.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Un lien envoyé avant un retrait n'accorde plus de nouveau la fonctionnalité. `revoke()` enregistrait le retrait mais
  laissait les demandes en attente, si bien que répondre à une demande envoyée plus tôt — un lien encore dans la boîte
  du tuteur — accordait de nouveau la fonctionnalité. Un retrait retire maintenant, par un seul appel à
  `Transactions::run()`, les demandes en attente qui portent sur la fonctionnalité, en entier : le membre redemande ses
  autres fonctionnalités. `decide()` vérifie en plus, dans la transaction qui épuise le jeton, qu'aucun tuteur n'a
  retiré une des fonctionnalités de la demande à l'instant où elle a été envoyée ou après, et sinon épuise la demande
  sans preuve et lève `InvalidToken`, pour une demande écrite au même moment que le retrait.

## 0.1.2-alpha - 2026-11-29

La réponse d'un tuteur est écrite en entier : une écriture qui échoue n'use plus le lien pour une réponse à moitié
enregistrée.

### Sécurité

- `GuardianConsent::decide()` retire la demande et enregistre la preuve de chaque fonctionnalité en un seul appel au
  nouveau `Contract\Transactions::run()` : quand une écriture échoue, la transaction est annulée et le lien de
  confirmation répond de nouveau. `handOver()` écrit les preuves du membre, retire ses demandes et enregistre la
  passation de la même façon. `NoTransactions`, par défaut, exécute le travail tel qu'il vient, pour les stockages en
  mémoire ; les stockages en base de données reçoivent un adaptateur sur leur connexion.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/service-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `CalendarDate` et `LeapDayRule` : des jours du calendrier, lus de `YYYY-MM-DD` ou d'un instant dans un fuseau horaire,
  leurs anniversaires, avec le 29 février au 1er mars ou au 28 février dans une année commune, et les années entières
  révolues.
- `Jurisdiction` et `Jurisdictions` : l'âge du consentement, l'âge de la majorité, le fuseau horaire et la règle du jour
  bissextile d'un lieu nommé par son code ISO 3166, avec le Québec — 14 et 18 — par défaut.
- `AgeAssessment` et `AgeBracket` : l'âge d'un membre d'après une date de naissance qui n'est pas gardée, sous l'âge du
  consentement, de celui-ci à la majorité, ou adulte.
- `MemberId` et `GuardianId`, des identifiants stables qui refusent un `@` ; `Guardian`, `Feature` et `NoticeVersion`.
- `GuardianConsent` : `register()`, `minor()`, `status()`, `allows()`, `request()`, `open()`, `decide()`, `revoke()`,
  `handOver()` et `sweep()`, avec le consentement fonctionnalité par fonctionnalité, refusé par défaut, cinq demandes en
  attente au plus, une durée de vie et une conservation configurables, et la passation le jour de l'âge du consentement.
- `ConsentStatus`, `Minor`, `ConsentRequest`, `ConsentProof`, `Decision`, `Actor` et `SweepReport`.
- `ConfirmationToken` et `TokenHasher` : des liens de confirmation signés et à usage unique dont le vérificateur est
  stocké comme son HMAC-SHA-256 sous la clé de l'application, avec la rotation des clés.
- Les ports `MinorStore`, `RequestStore`, `ProofStore`, `Notifier`, `GuardianLink` et `SubjectRights` ; les stockages en
  mémoire, qui implémentent `ResetInterface` ; `NoGuardianLink` ; et `GuardianConsentRights`, l'accès et l'effacement de
  ce que la bibliothèque garde sur un membre ou un tuteur.
- Les événements `ConsentRequested`, `ConsentDecided`, `ConsentRevoked`, `RequestErased`, `HandoverDue` et
  `HandoverCompleted`, qui ne portent que des identifiants.
- `GuardianConsentException`, implémentée par `InvalidIdentifier`, `InvalidConsent`, `InvalidConfiguration`,
  `UnknownJurisdiction`, `InvalidToken`, `ExpiredRequest`, `ConsentNotRequired` et `NotAGuardian`.
- Une cible de fuzzing pour le lecteur des jetons de confirmation.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
