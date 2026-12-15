<!-- phil-dev source-sha256=ee8cb1a621af3469739fa58bb114623eabf5b8904d3a5ebd792a9aa85be3303e -->
# CAN-ASC-5.2.1

[CAN-ASC-5.2.1:2026, Prestation de services accessible](https://accessible.canada.ca/creating-accessibility-standards/summary-can-asc-5212026-accessible-service-delivery),
publiée par Normes d'accessibilité Canada en 2026, fixe ce que fait un fournisseur de services pour que les personnes
en situation de handicap obtiennent ses services, s'en servent et en profitent. La bibliothèque couvre ce que la norme
demande de publier sur un lieu ou un événement ; ses autres exigences — la formation, l'accessibilité des plateformes
numériques, l'environnement bâti lui-même — relèvent de l'organisation, pas d'un modèle de données.

| Article | Ce que demande la norme | Où la bibliothèque le garde | Manque |
|---|---|---|---|
| 10 | Méthodes de rechange et formats accessibles sur demande, sans frais et sans délai indu | `Offer` avec `Availability::OnRequest` et son préavis ; `View\Answer::needsArranging()` | — |
| 11 | Des étapes claires, rendues publiques, pour une interruption temporaire | `disruptionProcedure` | `DisruptionProcedure` |
| 11 | Un avis d'interruption avec sa durée estimée, ses solutions de rechange et un contact pour de l'aide immédiate | `Disruption`, chaque partie exigée | — |
| 11 | Services d'interprétation et d'intervention | `Feature::AmericanSignLanguage`, `QuebecSignLanguage`, `Intervenor` | — |
| 13 | Un plan et une description de l'aménagement et de l'orientation | `map` et `layout` | `Map`, `Layout` |
| 13 | Descriptions écrites, photos et descriptions d'images, entrées et sorties accessibles comprises | `Photo`, chacune avec sa description ; `Entrance` | `Photos`, `Entrances` |
| 13 | Une description de l'évacuation d'urgence, du type d'alarmes incendie et des ascenseurs | `emergencyExits`, `fireAlarms`, `elevators` | `EmergencyExits`, `FireAlarms`, `Elevators` |
| 13 | Un contact pour les questions, les demandes d'accommodement et les méthodes de rechange | `Contact` | `Contact` |
| 13 | Des renseignements élaborés en consultation avec des personnes en situation de handicap | `Consultation` | `Consultation` |
| 13 | Files d'attente et aires d'attente accessibles ; appareils libre-service accessibles | `Feature::AccessibleQueue`, `AccessibleSelfService` | — |
| 13 | Aires de soulagement des chiens-guides et d'assistance près des entrées de service | `Feature::ServiceDogReliefArea` | `ServiceDogReliefArea` |
| 14 | Personnes de soutien admises sans preuve du besoin et sans frais | `supportPersonsFree` | `SupportPersons` |
| 15 | Chiens-guides et d'assistance admis sans documents ni frais ; une solution convenue là où la loi ou la sécurité les exclut | `ServiceDogs::admitted()` ou `ServiceDogs::restricted()` avec sa solution de rechange | `ServiceDogs` |
| 17 | Un processus pour recevoir les commentaires sur le service accessible, en accuser réception et y répondre | `feedback` | `Feedback` |

La norme demande que les renseignements soient offerts en formats numériques et accessibles, en langage clair :
l'application les rend, et peut offrir sur demande des versions `Feature::LargePrint`, `Braille` ou `PlainLanguage`.

Les mesures suivent le conseil du vocabulaire [A11yJSON](https://sozialhelden.github.io/a11yjson) : un visiteur
juge d'après les mesures, pas d'après une étiquette. La bibliothèque ne les compare pas à CSA/ASC B651, que la norme
cite pour l'environnement bâti : une porte plus étroite que ce qu'exige B651 est tout de même publiée telle qu'elle
est.
