<!-- phil-dev source-sha256=756f1629d3cf8080d1ca68f3300f22af56cb9ce78c01322c5230294e29c0c7ab -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `ShareLinks` | Crée les liens, les ouvre pour leurs visiteurs, compte les visites, alerte passé un seuil, révoque et liste les liens |
| `ShareLink` | Un lien nommé vers une ressource ou sa branche, avec le hachage de son jeton, son expiration, son mot de passe, son seuil et sa révocation |
| `ShareLinkStatus` | `Active`, `Expired` ou `Revoked` à un moment |
| `SharedResource` | Ce qu'ouvre un lien : le type et l'identifiant propres à l'application |
| `IssuedLink` | Un nouveau lien, avec la seule copie de son jeton |
| `Opening` | Le lien qu'un visiteur a ouvert, ou le refus |
| `Refusal` | Pourquoi un lien ne s'est pas ouvert, dans l'ordre des vérifications |
| `TokenHasher` | Fait les jetons, reconnaît un jeton bien formé, et donne le hachage à clé par lequel on les retrouve |
| `Visitor` | L'adresse et l'agent utilisateur d'une visite, lus seulement pour son empreinte |
| `VisitCount` | Les ouvertures d'un lien, au total et par visiteurs distincts de chaque jour |
| `ResponseHeaders` | Les en-têtes de chaque page qu'ouvre un lien |
| `Contract\ShareLinkStore` | Où les liens sont gardés, révoqués et expirés compris |
| `Contract\MarksShareLinks` | Un magasin qui écrit l'alerte et la révocation d'un lien chacune de son côté |
| `Contract\RenewsPasswordHash` | Un magasin qui refait aussi le hachage d'un mot de passe, à une ouverture avec le bon |
| `Contract\VisitStore` | Où se comptent les ouvertures et les empreintes de chaque jour |
| `Contract\DailySalts` | Un sel aléatoire par jour, oublié une fois le jour passé |
| `Contract\Hierarchy` | Les conteneurs au-dessus d'une ressource |
| `Contract\SharingPolicy` | Si des liens peuvent ouvrir une ressource |
| `Contract\ThresholdListener` | Averti une fois quand un lien atteint son seuil d'alerte |
| `InMemoryShareLinkStore`, `InMemoryVisitStore`, `InMemoryDailySalts` | Des magasins pour les tests et les scripts |
| `NoHierarchy` | La hiérarchie de ressources sans conteneurs |
| `SharingAllowed` | La politique qui ne désactive jamais le partage |
| `Exception\ShareLinksException` | Chaque exception du paquet |
| `Exception\InvalidShareLink` | Un lien, une ressource, un secret ou un réglage qui enfreint une règle de sa forme |
| `Exception\SharingRefused` | Un lien qui ne peut être créé là où le partage est désactivé, ou un lien inconnu à révoquer |
