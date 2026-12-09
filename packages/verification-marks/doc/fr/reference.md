<!-- phil-dev source-sha256=d64d3c90582d3a9b35125b3a42cf20baa892bb2cd3a36bfe22866f66f949c35b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `VerificationMarks` | Le service : `confirmLink()`, `startDomainProof()`, `confirmDomain()`, `grant()`, `recognizeMember()`, `declareAutomated()`, `revoke()`, `recheckLink()`, `recheckDomain()`, `domainProofOf()`, `dueForRecheck()`, `mark()`, `marksOf()`, `historyOf()`, `has()`, `isAutomated()`, `subjectsWith()`, `exportOf()`, `forgetSubject()`, `forgetMember()`. |
| `Kind` | Lien, domaine, accordée, appartenance ou automatisé ; `isProven()`. |
| `Mark` | Une marque gardée : identifiant, compte, sorte, affirmation, émetteur, moments où elle a été donnée et vérifiée, preuve, révocation ; `isStanding()`, `checked()`, `revoked()`, `withoutMember()`, `toArray()`. |
| `SubjectRef` | Un compte de l'application par type et identifiant ; `fromKey()`, `key()`, `equals()`. |
| `RelMeReader` | Trouve dans une page un lien `rel="me"` de retour vers un profil. |
| `WebAddress` | La forme comparée d'une adresse web ; `normalize()`, `of()`. |
| `DomainName` | Un domaine sous sa forme ASCII ; `of()`. |
| `DomainProof` | Ce qui prouve un domaine : `recordName()`, `value()`, `wellKnownUrl()`, `isFoundIn()` ; `name()` vérifie un nom. |
| `DomainChallenge` | Une preuve de domaine qui attend que le compte la publie ; `isExpiredAt()`. |
| `Text` | Les vérifications des déclarations et des raisons ; `line()`, `statement()`. |
| `Identifier` | Les vérifications des membres, des identifiants de compte et des identifiants de marque. |
| `Contract\VerifierPolicyInterface`, `NamedVerifiers` | Qui accorde, déclare un robot, parle au nom d'un organisme et révoque ; des membres nommés par défaut. |
| `Contract\VerificationMarksStoreInterface`, `InMemoryVerificationMarksStore` | Où sont gardés les marques et les défis en attente. |
| `Event\MarkIssued`, `Event\MarkRevoked` | Répartis après qu'une marque a été donnée ou révoquée, aux seuls identifiants. |
| `Exception\VerificationMarksExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidMark` | Un identifiant, un compte, une adresse, un domaine, un nom, un jeton, une déclaration, une raison, une limite ou un décalage refusé. |
| `Exception\MarkNotFound` | Aucune marque de ce nom, ou aucune en vigueur de la sorte demandée. |
| `Exception\ProofNotFound` | Aucun lien de retour dans la page, ou aucun enregistrement ni fichier qui contient la valeur. |
| `Exception\ChallengeNotFound` | Aucun défi en attente pour le domaine, ou un défi expiré. |
| `Exception\NotAllowed` | La règle a refusé le membre, sans raison. |
| `Exception\MarkLimitReached` | Le compte porte déjà cinquante marques en vigueur. |
