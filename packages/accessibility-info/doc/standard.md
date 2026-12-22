# CAN-ASC-5.2.1

[CAN-ASC-5.2.1:2026, Accessible Service Delivery](https://accessible.canada.ca/standards-and-technical-guides/standards-and-technical-guides-database/can-asc-5212026-accessible-service-delivery),
published by Accessibility Standards Canada in 2026, sets what a service provider does so that people with
disabilities obtain, use and benefit from its services. The library covers what the standard asks to publish about a
place or an event; its other requirements — training (clause 16), the accessibility of digital platforms (clause 12),
the built environment itself (13.3 and 13.4) — belong to the organisation, not to a data model.

The references below follow the full text of the standard, read on 2026-12-21: a subclause, then the item of its list.
`Gap::clause()` gives the clause and `Gap::reference()` the subclause and item.

| Reference | What the standard asks | Where the library holds it | Gap |
|---|---|---|---|
| 10.3.1, 10.4.1, 10.4.2 | Accessible formats, and alternate methods of service delivery provided on request, agreed with the person, at no additional cost and without undue delay | `Offer` with `Availability::OnRequest` and its notice; `View\Answer::needsArranging()` | — |
| 11.2.2 | Essential information identified in consultation with people with disabilities | `Consultation` | — |
| 11.4.1, 11.4.2 | Interpretation services in person — signed languages, Deafblind intervenor — or virtual where in person is not feasible | `Feature::AmericanSignLanguage`, `QuebecSignLanguage`, `Intervenor` | — |
| 11.5.1 | A public process for planned and unplanned temporary disruptions: its steps, how they are announced, who does what | `disruptionProcedure` | `DisruptionProcedure` |
| 11.5.2 c), d), e) | A disruption notice with its estimated duration, the alternatives and a contact for immediate assistance | `Disruption`, each part required | — |
| 13.2 a) i | A map and a description of the layout and wayfinding | `map` and `layout` | `Map`, `Layout` |
| 13.2 a) ii | Written descriptions, photographs and image descriptions, including accessible entry and exit ways | `Photo`, each with its description; `Entrance` | `Photos`, `Entrances` |
| 13.2 a) iii | A description of emergency egress, of the type of fire alarms and of the elevators | `emergencyExits`, `fireAlarms`, `elevators` | `EmergencyExits`, `FireAlarms`, `Elevators` |
| 13.2 a) iv | The contact of an employee for questions, accommodation requests and alternate methods | `Contact` | `Contact` |
| 13.2 b) i | Items i to iii of 13.2 a) developed in consultation with people with disabilities or the organizations that represent them | `Consultation` | `Consultation` |
| 13.3.2, 13.3.3 | Queuing lines and waiting areas near the main entrance, with prioritized seating; self-service devices complying with CSA/ASC B651.2:25 | `Feature::AccessibleQueue`, `RestSeating`, `AccessibleSelfService` | — |
| 13.5 | A guide dog or service dog relief area near the entrance closest to the service, at least 2,600 mm by 2,600 mm | `Feature::ServiceDogReliefArea` | `ServiceDogReliefArea` |
| 14.1 b), d) | Support persons admitted without proof of need and without fees or other charges | `supportPersonsFree` | `SupportPersons` |
| 15.1, 15.2 | Guide dogs and service dogs admitted, kept with the person, and without the fees of pets | `ServiceDogs::admitted()` | `ServiceDogs` |
| 15.4 | Where the law keeps them out, the fact made public; where health and safety does, the parts of the service described; an alternate method agreed in advance | `ServiceDogs::restricted()` with its alternative | `ServiceDogs` |
| 17, annex A | A process to receive, acknowledge, address and answer feedback on accessible service delivery, anonymous feedback included | `feedback` | `Feedback` |

Subclause 13.2 c) asks that the information of 13.2 a) be given in an accessible format on request, and 11.2.3 that it
be written in plain language: the application renders it, and may offer `Feature::LargePrint`, `Braille` or
`PlainLanguage` versions on request. Annex A of clause 17 lists what the feedback process holds — a designated person
by position title, anonymous feedback, mail, telephone and email, an acknowledgment —: `feedback` describes it in the
organisation's words, and the library does not check those parts.

The measurements follow the advice of the [A11yJSON](https://sozialhelden.github.io/a11yjson) vocabulary: a
visitor judges from the measures, not from a label. The library does not check them against CSA/ASC B651:23, which
13.3.1, 13.4 and 13.5 cite for the built environment: a door narrower than B651 requires is still published as it is.
