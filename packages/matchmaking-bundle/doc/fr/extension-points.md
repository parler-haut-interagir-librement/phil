<!-- phil-dev source-sha256=d6698f13cdf39556ce5de1d9fe82dafd9935c9a3e8090a0a1843595b46a7c5e4 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Services à donner ou à remplacer

| Interface | Rôle |
|---|---|
| `Phil\MatchmakingBundle\Domain\Contract\PartnerListings` | Le magasin des recherches et de leurs modes d'acceptation. Il peut rendre plus que demandé, jamais moins : le bundle vérifie de nouveau la sorte, la visibilité et le lieu des annonces qu'il lit. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseRecords` | Le magasin de ce que le jumelage garde de chaque réponse. Il peut rendre plus que demandé, jamais moins : le bundle vérifie de nouveau le délai des candidatures qu'il laisse échoir, et l'auteur et la décision des traces qu'il chronomètre. |
| `Phil\MatchmakingBundle\Domain\Contract\ContactExchanges` | Le magasin des échanges de contacts. Sa liste des échanges d'un membre est vérifiée de nouveau. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns` | Quels membres ont choisi de montrer leur temps de réponse ; nécessaire avec `response_time: true`. |
| `Phil\Listings\Contract\ResponseStore` | Le magasin des réponses. |
| `Phil\Listings\Contract\BlockList` | Les blocages de l'application. |
| `Phil\Listings\Contract\MemberAges` | L'âge des membres de l'application. |
| `Phil\MatchmakingBundle\Domain\Contract\Participation` | Qui peut participer ; donnez-lui comme alias votre propre service pour remplacer les deux participations que le bundle livre. |

`add()` de `PartnerListings`, `ContactExchanges` et `ResponseStore` écrit une nouvelle entrée, ou ne change rien et
répond false quand son identifiant est pris — pour un échange, aussi quand sa paire de membres en a déjà un. Faites-en
une seule étape, comme un `INSERT` sous une clé unique : un `SELECT` puis une écriture laisse deux requêtes au même
instant remplacer l'entrée l'une de l'autre.

## Événements

Chaque événement ne porte que des identifiants, pour pouvoir passer par un bus de messages.

| Événement | Quand |
|---|---|
| `PartnersIntroduced` | Un auteur a accepté une réponse : ouvrez la conversation. |
| `IntroductionEnded` | Un partenaire a retiré une réponse acceptée : fermez ce que la mise en contact a ouvert. |
| `ListingExpiresSoon` | Une recherche approche de son expiration et peut encore être prolongée : rappelez-le à son auteur. |
| `ResponseDeclined` | Une candidature a été refusée, par son auteur ou parce que son délai est passé : prévenez le candidat, seul à pouvoir lire le motif. |
| `ContactsExchanged` | Deux membres ont échangé leurs contacts par code QR. |
