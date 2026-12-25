# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\MatchmakingBundle\PhilMatchmakingBundle` | The bundle: its configuration `phil_matchmaking` and its services. |
| `Phil\MatchmakingBundle\Application\Matchmaking` | The service: posting, searching, responding, applications, attendance, response time and the sweep. |
| `Phil\MatchmakingBundle\Application\ContactCards` | Contacts exchanged by QR code: offering, exchanging, notes, forgetting. |
| `Phil\MatchmakingBundle\Application\ContactCodeSigner` | Writes a contact code as the signed address of the page that reads it, and reads one back. |
| `Phil\MatchmakingBundle\Application\SweepResult` | How many searches a sweep expired, how many authors it reminded and how many applications lapsed. |
| `Phil\MatchmakingBundle\Domain\PartnerQuery` | The wanted criteria, the place and the number of partners of a search. |
| `Phil\MatchmakingBundle\Domain\PlacePreference` | Online, near an area, or near an area or online. |
| `Phil\MatchmakingBundle\Domain\PartnerMatch` | One search found, as the searcher may see it. |
| `Phil\MatchmakingBundle\Domain\Introduction` | Two members who both consented to be put in touch. |
| `Phil\MatchmakingBundle\Domain\AcceptanceMode` | At once, or on application. |
| `Phil\MatchmakingBundle\Domain\MatchmakingTerms` | The site's default acceptance mode and answer deadline. |
| `Phil\MatchmakingBundle\Domain\ResponseRecord` | What matchmaking keeps of a response: author, deadline, decision, reason, attendance. |
| `Phil\MatchmakingBundle\Domain\DeclineReason` | Why an application was declined, read by the candidate only. |
| `Phil\MatchmakingBundle\Domain\Attendance` | Whether an introduced partner came, read by the author only. |
| `Phil\MatchmakingBundle\Domain\ResponseTime` | The median time an author takes to answer. |
| `Phil\MatchmakingBundle\Domain\WideningSearch` | A search whose steps run as the searcher waits. |
| `Phil\MatchmakingBundle\Domain\WideningStep` | One query of a widening search, and its wait. |
| `Phil\MatchmakingBundle\Domain\WidenedMatch` | A partner a widening search found, with its step. |
| `Phil\MatchmakingBundle\Domain\ContactCode` | What a QR code offers: a member's contact, until it expires. |
| `Phil\MatchmakingBundle\Domain\ContactExchange` | Two members who swapped contacts, with their private notes. |
| `Phil\MatchmakingBundle\Domain\ExchangeId` | The identifier of an exchange of contacts. |
| `Phil\MatchmakingBundle\Domain\Contract\PartnerListings` | The store of the searches and their acceptance modes. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseRecords` | The store of the records of the responses. |
| `Phil\MatchmakingBundle\Domain\Contract\ContactExchanges` | The store of the exchanges of contacts. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns` | Which members show their response time. |
| `Phil\MatchmakingBundle\Domain\Contract\Participation` | Whether a member may take part. |
| `Phil\MatchmakingBundle\Domain\Event\PartnersIntroduced` | An author accepted a response. |
| `Phil\MatchmakingBundle\Domain\Event\IntroductionEnded` | A partner withdrew an accepted response. |
| `Phil\MatchmakingBundle\Domain\Event\ListingExpiresSoon` | A search nears its expiry. |
| `Phil\MatchmakingBundle\Domain\Event\ResponseDeclined` | An application was declined or lapsed. |
| `Phil\MatchmakingBundle\Domain\Event\ContactsExchanged` | Two members swapped contacts by QR code. |
| `Phil\MatchmakingBundle\Domain\Exception\MatchmakingException` | Every exception of the bundle. |
| `Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused` | The member may not take part. |
| `Phil\MatchmakingBundle\Domain\Exception\UnknownListing` | No search for partners has this identifier. |
| `Phil\MatchmakingBundle\Domain\Exception\UnknownResponse` | No record of a response has this identifier. |
| `Phil\MatchmakingBundle\Domain\Exception\UnknownExchange` | No exchange of contacts has this identifier. |
| `Phil\MatchmakingBundle\Domain\Exception\ExchangeRefused` | An exchange, or a change to one, the rules refuse. |
| `Phil\MatchmakingBundle\Domain\Exception\IdentifierTaken` | A new search or exchange of contacts was given the identifier of another. |
| `Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode` | A scanned code that is malformed, forged or expired. |
| `Phil\MatchmakingBundle\Domain\Exception\InvalidQuery` | A number of results, a limit, a wait, a deadline, an identifier or a contact address out of bounds. |
| `Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable` | A row of a matchmaking table holds a value the bundle never writes. |
| `Phil\MatchmakingBundle\Infrastructure\Participation\GuardianConsentParticipation` | Participation through `phil/guardian-consent`. |
| `Phil\MatchmakingBundle\Infrastructure\Participation\AdultsOnlyParticipation` | Participation for adults only. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalPartnerListings` | The searches and their acceptance modes in `<prefix>listing`. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponseRecords` | The records of the responses in `<prefix>response_record`. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponses` | The responses in `<prefix>response`. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalContactExchanges` | The exchanges of contacts in `<prefix>contact_exchange`, one per pair of members. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables` | The four tables, their names under a prefix, and their schema. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingSchemaListener` | Adds the four tables to the schema the ORM generates. |
| `Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows` | How the stores write a row and read its values back. |
| `Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings` | The searches and the records of their responses in memory, for tests. |
| `Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses` | The responses in memory, for tests. |
| `Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryContactExchanges` | The exchanges of contacts in memory, for tests. |
| `Phil\MatchmakingBundle\Infrastructure\Console\SweepCommand` | `phil:matchmaking:sweep`. |
