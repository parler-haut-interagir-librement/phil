# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Services to give or replace

| Interface | Role |
|---|---|
| `Phil\MatchmakingBundle\Domain\Contract\PartnerListings` | The store of the searches and their acceptance modes. It may return more than asked, never less: the bundle checks again the kind, the visibility and the place of the listings it reads. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseRecords` | The store of what matchmaking keeps of each response. It may return more than asked, never less: the bundle checks again the deadline of the applications it lets lapse, and the author and decision of the records it times. |
| `Phil\MatchmakingBundle\Domain\Contract\ContactExchanges` | The store of the exchanges of contacts. Its list of a member's exchanges is checked again. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns` | Which members chose to show their response time; needed with `response_time: true`. |
| `Phil\Listings\Contract\ResponseStore` | The store of the responses. |
| `Phil\Listings\Contract\BlockList` | The application's blocks. |
| `Phil\Listings\Contract\MemberAges` | The application's members' ages. |
| `Phil\MatchmakingBundle\Domain\Contract\Participation` | Who may take part; alias it to your own service to replace both participations the bundle ships. |

`add()` of `PartnerListings`, `ContactExchanges` and `ResponseStore` writes a new entry, or changes nothing and answers
false when its identifier is taken — for an exchange, when its pair of members has one too. Make it one step, such as an
`INSERT` under a unique key: a `SELECT` then a write lets two requests at the same instant replace each other's entry.

## Events

Each event carries identifiers only, so that it may travel through a message bus.

| Event | When |
|---|---|
| `PartnersIntroduced` | An author accepted a response: open the conversation. |
| `IntroductionEnded` | A partner withdrew an accepted response: close what the introduction opened. |
| `ListingExpiresSoon` | A search nears its expiry and may still be extended: remind its author. |
| `ResponseDeclined` | An application was declined, by its author or because its deadline passed: tell the candidate, who alone may read the reason. |
| `ContactsExchanged` | Two members swapped contacts by QR code. |
