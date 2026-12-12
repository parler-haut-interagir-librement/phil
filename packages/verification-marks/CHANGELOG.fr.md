<!-- phil-dev source-sha256=76d35212aa92ea50ef6c6ea221e858c8b33a562a4c83ea04641ef8fbaccc2a7d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/verification-marks` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `VerificationMarks`, le service : `confirmLink()`, `startDomainProof()`, `confirmDomain()`, `grant()`,
  `recognizeMember()`, `declareAutomated()`, `revoke()`, `recheckLink()`, `recheckDomain()`, `domainProofOf()`,
  `dueForRecheck()`, `mark()`, `marksOf()`, `historyOf()`, `has()`, `isAutomated()`, `subjectsWith()`, `exportOf()`,
  `forgetSubject()` et `forgetMember()` ; cinquante marques en vigueur par compte, lectures de 1 à 1 000.
- `Kind` : lien, domaine, accordée, appartenance et automatisé ; `isProven()` pour les sortes que la bibliothèque
  vérifie de nouveau.
- `Mark`, une marque gardée : son identifiant, un ULID, son compte, sa sorte, ce qu'elle affirme, qui l'a donnée, les
  moments où elle a été donnée et vérifiée pour la dernière fois, sa preuve, et, une fois révoquée, quand, par qui et
  pourquoi ; `isStanding()`, `checked()`, `revoked()`, `withoutMember()`, `toArray()`.
- `SubjectRef`, un compte de l'application par type et identifiant, jamais copié ; `fromKey()`, `key()`, `equals()`.
- `RelMeReader`, le lien `rel="me"` de retour trouvé dans une page par l'analyseur HTML de PHP, les liens relatifs
  résolus d'après la page, le premier mégaoctet et les cent premiers liens marqués `me` lus.
- `WebAddress`, la forme comparée d'une adresse web, lue par l'analyseur WHATWG : `http` ou `https` absolue, sans son
  fragment ni la barre oblique qui termine son chemin.
- `DomainName`, un domaine sous sa forme ASCII ; adresses, ports, adresses IP et noms sans point refusés.
- `DomainProof`, l'enregistrement TXT `_<name>.<domain>` ou le fichier `/.well-known/<name>.txt` qui contient
  `<name>=<token>`, et `DomainChallenge`, une preuve qui attend sept jours que le compte la publie.
- `Text`, les déclarations et les raisons : une ligne de 1 à 200 caractères ; une déclaration qui ne dit que
  « verified », « official » ou « certified » est refusée.
- `Contract\VerifierPolicyInterface`, qui peut accorder, déclarer un robot, parler au nom d'un organisme et révoquer ;
  et `NamedVerifiers`, le défaut, d'après des listes de membres.
- `Contract\VerificationMarksStoreInterface` et `InMemoryVerificationMarksStore`.
- `Identifier`, les vérifications des membres, des identifiants de compte et des identifiants de marque.
- Les événements `MarkIssued` et `MarkRevoked`, aux seuls identifiants.
- Les exceptions `InvalidMark`, `MarkNotFound`, `ProofNotFound`, `ChallengeNotFound`, `NotAllowed` et
  `MarkLimitReached`, sous `Exception\VerificationMarksExceptionInterface`.
- Les cibles de fuzz `verification-rel-me` et `verification-domain-proof`, et le banc `VerificationMarksBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
