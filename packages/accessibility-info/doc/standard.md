# CAN-ASC-5.2.1

[CAN-ASC-5.2.1:2026, Accessible Service Delivery](https://accessible.canada.ca/creating-accessibility-standards/summary-can-asc-5212026-accessible-service-delivery),
published by Accessibility Standards Canada in 2026, sets what a service provider does so that people with
disabilities obtain, use and benefit from its services. The library covers what the standard asks to publish about a
place or an event; its other requirements — training, the accessibility of digital platforms, the built environment
itself — belong to the organisation, not to a data model.

| Clause | What the standard asks | Where the library holds it | Gap |
|---|---|---|---|
| 10 | Alternate methods and accessible formats on request, at no cost and without undue delay | `Offer` with `Availability::OnRequest` and its notice; `View\Answer::needsArranging()` | — |
| 11 | Clear steps, shared publicly, for a temporary disruption | `disruptionProcedure` | `DisruptionProcedure` |
| 11 | A disruption notice with its estimated duration, its alternatives and a contact for immediate help | `Disruption`, each part required | — |
| 11 | Interpretation and intervenor services | `Feature::AmericanSignLanguage`, `QuebecSignLanguage`, `Intervenor` | — |
| 13 | A map and a description of the layout and of how to find one's way | `map` and `layout` | `Map`, `Layout` |
| 13 | Written descriptions, photographs and image descriptions, including accessible entries and exits | `Photo`, each with its description; `Entrance` | `Photos`, `Entrances` |
| 13 | A description of emergency egress, of the type of fire alarms and of the elevators | `emergencyExits`, `fireAlarms`, `elevators` | `EmergencyExits`, `FireAlarms`, `Elevators` |
| 13 | A contact for questions, accommodation requests and alternate methods | `Contact` | `Contact` |
| 13 | Information developed in consultation with people with disabilities | `Consultation` | `Consultation` |
| 13 | Accessible queuing lines and waiting areas; accessible self-service devices | `Feature::AccessibleQueue`, `AccessibleSelfService` | — |
| 13 | Guide dog and service dog relief areas near service entrances | `Feature::ServiceDogReliefArea` | `ServiceDogReliefArea` |
| 14 | Support persons admitted without proof of need and without a fee | `supportPersonsFree` | `SupportPersons` |
| 15 | Guide dogs and service dogs admitted without documents or fees; an agreed alternative where the law or safety keeps them out | `ServiceDogs::admitted()` or `ServiceDogs::restricted()` with its alternative | `ServiceDogs` |
| 17 | A process to receive, acknowledge and answer feedback on accessible service | `feedback` | `Feedback` |

The standard asks that the information be shared in digital and accessible formats, in plain language: the
application renders it, and may offer `Feature::LargePrint`, `Braille` or `PlainLanguage` versions on request.

The measurements follow the advice of the [A11yJSON](https://sozialhelden.github.io/a11yjson) vocabulary: a
visitor judges from the measures, not from a label. The library does not check them against CSA/ASC B651, which the
standard cites for the built environment: a door narrower than B651 requires is still published as it is.
