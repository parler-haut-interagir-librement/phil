<!-- phil-dev source-sha256=6edea81f1dcc54f6b0d234462818705fe7241012075829058fc27e7c8c209d61 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\MatchmakingBundle\PhilMatchmakingBundle` | Le bundle : sa configuration `phil_matchmaking` et ses services. |
| `Phil\MatchmakingBundle\Application\Matchmaking` | Le service : publier, chercher, répondre, candidatures, présence, temps de réponse et balayage. |
| `Phil\MatchmakingBundle\Application\ContactCards` | Des contacts échangés par code QR : offrir, échanger, noter, oublier. |
| `Phil\MatchmakingBundle\Application\ContactCodeSigner` | Écrit un code de contact comme l'adresse signée de la page qui le lit, et en relit un. |
| `Phil\MatchmakingBundle\Application\SweepResult` | Combien de recherches un balayage a expirées, combien d'auteurs il a rappelés et combien de candidatures ont échu. |
| `Phil\MatchmakingBundle\Domain\PartnerQuery` | Les critères voulus, le lieu et le nombre de partenaires d'une recherche. |
| `Phil\MatchmakingBundle\Domain\PlacePreference` | En ligne, près d'un secteur, ou près d'un secteur ou en ligne. |
| `Phil\MatchmakingBundle\Domain\PartnerMatch` | Une recherche trouvée, telle que celui qui cherche peut la voir. |
| `Phil\MatchmakingBundle\Domain\Introduction` | Deux membres qui ont tous deux consenti à être mis en contact. |
| `Phil\MatchmakingBundle\Domain\AcceptanceMode` | Tout de suite, ou sur candidature. |
| `Phil\MatchmakingBundle\Domain\MatchmakingTerms` | Le mode d'acceptation par défaut et le délai de réponse du site. |
| `Phil\MatchmakingBundle\Domain\ResponseRecord` | Ce que les mises en relation gardent d'une réponse : auteur, délai, décision, motif, présence. |
| `Phil\MatchmakingBundle\Domain\DeclineReason` | Pourquoi une candidature a été refusée, lu du seul candidat. |
| `Phil\MatchmakingBundle\Domain\Attendance` | Si un partenaire mis en contact est venu, lu du seul auteur. |
| `Phil\MatchmakingBundle\Domain\ResponseTime` | Le temps médian qu'un auteur prend pour répondre. |
| `Phil\MatchmakingBundle\Domain\WideningSearch` | Une recherche dont les étapes se lancent à mesure que l'on attend. |
| `Phil\MatchmakingBundle\Domain\WideningStep` | Une requête d'une recherche élargie, et son attente. |
| `Phil\MatchmakingBundle\Domain\WidenedMatch` | Un partenaire qu'une recherche élargie a trouvé, avec son étape. |
| `Phil\MatchmakingBundle\Domain\ContactCode` | Ce qu'offre un code QR : le contact d'un membre, jusqu'à son expiration. |
| `Phil\MatchmakingBundle\Domain\ContactExchange` | Deux membres qui ont échangé leurs contacts, avec leurs notes privées. |
| `Phil\MatchmakingBundle\Domain\ExchangeId` | L'identifiant d'un échange de contacts. |
| `Phil\MatchmakingBundle\Domain\Contract\PartnerListings` | Le magasin des recherches et de leurs modes d'acceptation. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseRecords` | Le magasin des traces des réponses. |
| `Phil\MatchmakingBundle\Domain\Contract\ContactExchanges` | Le magasin des échanges de contacts. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns` | Quels membres montrent leur temps de réponse. |
| `Phil\MatchmakingBundle\Domain\Contract\Participation` | Si un membre peut participer. |
| `Phil\MatchmakingBundle\Domain\Event\PartnersIntroduced` | Un auteur a accepté une réponse. |
| `Phil\MatchmakingBundle\Domain\Event\IntroductionEnded` | Un partenaire a retiré une réponse acceptée. |
| `Phil\MatchmakingBundle\Domain\Event\ListingExpiresSoon` | Une recherche approche de son expiration. |
| `Phil\MatchmakingBundle\Domain\Event\ResponseDeclined` | Une candidature a été refusée ou a échu. |
| `Phil\MatchmakingBundle\Domain\Event\ContactsExchanged` | Deux membres ont échangé leurs contacts par code QR. |
| `Phil\MatchmakingBundle\Domain\Exception\MatchmakingException` | Chaque exception du bundle. |
| `Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused` | Le membre ne peut pas participer. |
| `Phil\MatchmakingBundle\Domain\Exception\UnknownListing` | Aucune recherche de partenaires n'a cet identifiant. |
| `Phil\MatchmakingBundle\Domain\Exception\UnknownResponse` | Aucune trace de réponse n'a cet identifiant. |
| `Phil\MatchmakingBundle\Domain\Exception\UnknownExchange` | Aucun échange de contacts n'a cet identifiant. |
| `Phil\MatchmakingBundle\Domain\Exception\ExchangeRefused` | Un échange, ou un changement à un échange, que les règles refusent. |
| `Phil\MatchmakingBundle\Domain\Exception\IdentifierTaken` | Une nouvelle recherche ou un nouvel échange de contacts a reçu l'identifiant d'un autre. |
| `Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode` | Un code lu mal formé, contrefait ou expiré. |
| `Phil\MatchmakingBundle\Domain\Exception\InvalidQuery` | Un nombre de résultats, une limite, une attente, un délai, un identifiant ou une adresse de contact hors limites. |
| `Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable` | Une ligne d'une table du jumelage porte une valeur que le bundle n'écrit jamais. |
| `Phil\MatchmakingBundle\Infrastructure\Participation\GuardianConsentParticipation` | La participation par `phil/guardian-consent`. |
| `Phil\MatchmakingBundle\Infrastructure\Participation\AdultsOnlyParticipation` | La participation réservée aux adultes. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalPartnerListings` | Les recherches et leurs modes d'acceptation dans `<prefix>listing`. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponseRecords` | Les traces des réponses dans `<prefix>response_record`. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponses` | Les réponses dans `<prefix>response`. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalContactExchanges` | Les échanges de contacts dans `<prefix>contact_exchange`, un par paire de membres. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables` | Les quatre tables, leurs noms sous un préfixe, et leur schéma. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingSchemaListener` | Ajoute les quatre tables au schéma que l'ORM génère. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows` | Comment les magasins écrivent une ligne et en relisent les valeurs. |
| `Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings` | Les recherches et les traces de leurs réponses en mémoire, pour les tests. |
| `Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses` | Les réponses en mémoire, pour les tests. |
| `Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryContactExchanges` | Les échanges de contacts en mémoire, pour les tests. |
| `Phil\MatchmakingBundle\Infrastructure\Console\SweepCommand` | `phil:matchmaking:sweep`. |
