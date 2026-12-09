# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `VerificationMarks` | The service: `confirmLink()`, `startDomainProof()`, `confirmDomain()`, `grant()`, `recognizeMember()`, `declareAutomated()`, `revoke()`, `recheckLink()`, `recheckDomain()`, `domainProofOf()`, `dueForRecheck()`, `mark()`, `marksOf()`, `historyOf()`, `has()`, `isAutomated()`, `subjectsWith()`, `exportOf()`, `forgetSubject()`, `forgetMember()`. |
| `Kind` | Link, domain, granted, membership or automated; `isProven()`. |
| `Mark` | A mark kept: identifier, account, kind, claim, issuer, moments issued and checked, proof, revocation; `isStanding()`, `checked()`, `revoked()`, `withoutMember()`, `toArray()`. |
| `SubjectRef` | An account of the application by type and identifier; `fromKey()`, `key()`, `equals()`. |
| `RelMeReader` | Finds a `rel="me"` link back to a profile in a page. |
| `WebAddress` | The compared form of a web address; `normalize()`, `of()`. |
| `DomainName` | A domain in its ASCII form; `of()`. |
| `DomainProof` | What proves a domain: `recordName()`, `value()`, `wellKnownUrl()`, `isFoundIn()`; `name()` checks a name. |
| `DomainChallenge` | A domain proof waiting for the account to publish it; `isExpiredAt()`. |
| `Text` | The checks of statements and reasons; `line()`, `statement()`. |
| `Identifier` | The checks of members, account identifiers and mark identifiers. |
| `Contract\VerifierPolicyInterface`, `NamedVerifiers` | Who grants, declares a robot, speaks for an organization and revokes; named members by default. |
| `Contract\VerificationMarksStoreInterface`, `InMemoryVerificationMarksStore` | Where the marks and the pending challenges are kept. |
| `Event\MarkIssued`, `Event\MarkRevoked` | Dispatched after a mark is issued or revoked, with identifiers only. |
| `Exception\VerificationMarksExceptionInterface` | Every exception of the package. |
| `Exception\InvalidMark` | An identifier, an account, an address, a domain, a name, a token, a statement, a reason, a limit or an offset refused. |
| `Exception\MarkNotFound` | No such mark, or none standing of the kind asked. |
| `Exception\ProofNotFound` | No link back in the page, or no record or file holding the value. |
| `Exception\ChallengeNotFound` | No pending challenge for the domain, or one that expired. |
| `Exception\NotAllowed` | The policy refused the member, without a reason. |
| `Exception\MarkLimitReached` | The account holds fifty standing marks already. |
