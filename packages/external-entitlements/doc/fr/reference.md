<!-- phil-dev source-sha256=f9b241db8955a3c97002453d3c1b6135882a267c01308171cd4d0f6de3dafd89 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Entitlement` | Une fonction qu'un membre d'une source détient d'un début à une fin, ou sans fin ; s'il la détient à un moment. |
| `Membership` | Ce qu'un adaptateur a lu d'un soutien : état, niveaux et fin de la période payée. |
| `MembershipStatus` | Actif, échu, annulé, révoqué, ou aucun pour un abonné qui n'a jamais payé. |
| `FeatureMap` | Les fonctions qu'accorde chaque niveau d'une source, et celles de tout soutien qui paie. |
| `Ledger` | Applique une adhésion, relit une source, et dit quelles fonctions un membre détient à un moment. |
| `Change` | Un droit que le registre a enregistré, avec celui qu'il a remplacé. |
| `ChangeKind` | Accordé, prolongé, raccourci ou terminé. |
| `Contract\EntitlementStore` | Où les droits sont gardés, un par source, membre et fonction. |
| `InMemoryEntitlementStore` | Un magasin en mémoire, pour les tests et les scripts ponctuels. |
| `Patreon\PatreonMember` | Lit une ressource de membre de l'API v2 de Patreon en une adhésion. |
| `Patreon\PatreonWebhook` | Vérifie la signature d'un webhook de Patreon et lit l'adhésion qu'il rapporte. |
| `Patreon\PatreonMembers` | Lit chaque membre d'une campagne par l'API v2 de Patreon, page après page. |
| `Kofi\KofiPayment` | Lit un paiement de Ko-fi en une adhésion d'un mois ; l'identifiant de membre d'une adresse, le niveau d'un nom de palier. |
| `Kofi\KofiWebhook` | Vérifie le jeton de vérification d'un webhook de Ko-fi et lit le paiement qu'il rapporte. |
| `GitHubSponsors\GitHubSponsorship` | Lit le contenu d'un webhook `sponsorship` de GitHub en une adhésion. |
| `GitHubSponsors\GitHubSponsorsWebhook` | Vérifie la signature d'un webhook de GitHub Sponsors et lit la commandite qu'il rapporte. |
| `GitHubSponsors\GitHubSponsors` | Lit chaque commanditaire actif d'un utilisateur ou d'une organisation par l'API GraphQL de GitHub. |
| `OpenCollective\OpenCollectiveMembers` | Lit chaque contributeur récurrent actif d'un collectif par l'API GraphQL v2 d'Open Collective. |
| `Exception\ExternalEntitlementsException` | Chaque exception que lève la bibliothèque. |
| `Exception\InvalidEntitlement` | Un droit, une adhésion, une table de fonctions ou un réglage qui enfreint une règle. |
| `Exception\InvalidPayload` | Un document de plateforme qui n'est pas ce que décrit son API, avec l'endroit et la raison. |
| `Exception\RejectedWebhook` | Un webhook dont la signature ne concorde pas, ou dont l'événement manque. |
| `Exception\SourceUnavailable` | Une plateforme qui n'a pu être lue jusqu'au bout. |
