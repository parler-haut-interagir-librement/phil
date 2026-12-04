<!-- phil-dev source-sha256=794befc85ec64211059bb745e340df74653b5d7917e673f0aae7a1ad108565da -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Invitations` | Le service : inviter, partager, ouvrir, accepter, décliner, renvoyer, révoquer, lister, compter ce qui reste, purger. |
| `InvitationPolicy` | La validité, les quotas par personne qui invite, les renvois et les usages par défaut d'un lien partagé. |
| `Invitation` | Une invitation telle que la tient le magasin, et son état à un moment. |
| `InvitationKind` | `Personal` ou `Shared`. |
| `InvitationStatus` | `Pending`, `Accepted`, `Full`, `Declined`, `Revoked` ou `Expired`. |
| `Grant` | Le rôle et les groupes que donne l'acceptation, gardés en JSON. |
| `IssuedInvitation` | Une invitation avec son jeton et son lien en clair, cachés des dumps, jamais sérialisée. |
| `OpenedInvitation` | Une invitation lue depuis son lien, avec son état. |
| `Acceptor` | La personne qui accepte : un membre et l'adresse que l'application a vérifiée. |
| `Acceptance` | Une personne qui a accepté, et quand. |
| `AcceptedInvitation` | L'invitation après l'usage, l'acceptation, et si cet appel l'a inscrite. |
| `AcceptOutcome` | Ce qu'a fait l'acceptation atomique d'un magasin. |
| `Refusal` | Pourquoi une invitation ne peut être acceptée ni déclinée, avec son explication. |
| `EmailAddress` | Une adresse courriel lue strictement, sous la seule forme que compare la bibliothèque. |
| `AddressHasher` | Le condensé à clé d'une adresse, à part des condensés de jetons. |
| `Identifier` | Les vérifications des portées, des membres et des identifiants d'invitation. |
| `InMemoryInvitationStore` | Le magasin en mémoire, pour les tests et les scripts. |
| `Contract\InvitationStoreInterface` | Là où vivent les invitations, chaque changement atomique. |
| `Dbal\DbalInvitationStore` | Le magasin dans deux tables d'une connexion Doctrine DBAL. |
| `Exception\InvitationsExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidInvitation` | Une valeur hors de ses bornes. |
| `Exception\AlreadyInvited` | L'adresse tient une invitation en attente ou acceptée dans la portée. |
| `Exception\QuotaExceeded` | La personne qui invite a atteint une limite, ou l'invitation a été renvoyée autant de fois que permis. |
| `Exception\AcceptanceRefused` | Une invitation que la personne ne peut accepter, avec son `Refusal`. |
| `Exception\UnknownInvitation` | Aucune invitation n'a cet identifiant. |
