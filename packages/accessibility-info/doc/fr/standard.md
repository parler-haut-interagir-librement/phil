<!-- phil-dev source-sha256=b9d02af10b8b6d862d65ae09b3182315731724ed2cbb447b66ddfab40778f446 -->
# CAN-ASC-5.2.1

[CAN-ASC-5.2.1:2026, Prestation de services accessible](https://accessible.canada.ca/standards-and-technical-guides/standards-and-technical-guides-database/can-asc-5212026-accessible-service-delivery),
publiée par Normes d'accessibilité Canada en 2026, fixe ce que fait un fournisseur de services pour que les personnes
en situation de handicap obtiennent ses services, s'en servent et en profitent. La bibliothèque couvre ce que la norme
demande de publier sur un lieu ou un événement ; ses autres exigences — la formation (article 16), l'accessibilité des
plateformes numériques (article 12), l'environnement bâti lui-même (13.3 et 13.4) — relèvent de l'organisation, pas
d'un modèle de données.

Les renvois ci-dessous suivent le texte intégral de la norme, lu le 2026-12-21 : un paragraphe, puis l'élément de sa
liste. `Gap::clause()` donne l'article et `Gap::reference()` le paragraphe et l'élément.

| Renvoi | Ce que demande la norme | Où la bibliothèque le garde | Manque |
|---|---|---|---|
| 10.3.1, 10.4.1, 10.4.2 | Formats accessibles, et méthodes de rechange fournies sur demande, convenues avec la personne, sans frais supplémentaires et sans délai indu | `Offer` avec `Availability::OnRequest` et son préavis ; `View\Answer::needsArranging()` | — |
| 11.2.2 | Les renseignements essentiels établis en consultation avec des personnes en situation de handicap | `Consultation` | — |
| 11.4.1, 11.4.2 | Services d'interprétation en personne — langues des signes, intervention pour personnes sourdaveugles — ou virtuels quand la présence n'est pas possible | `Feature::AmericanSignLanguage`, `QuebecSignLanguage`, `Intervenor` | — |
| 11.5.1 | Un processus public pour les interruptions temporaires prévues ou non : ses étapes, leur annonce, qui fait quoi | `disruptionProcedure` | `DisruptionProcedure` |
| 11.5.2 c), d), e) | Un avis d'interruption avec sa durée estimée, les solutions de rechange et un contact pour de l'aide immédiate | `Disruption`, chaque partie exigée | — |
| 13.2 a) i | Un plan et une description de l'aménagement et de l'orientation | `map` et `layout` | `Map`, `Layout` |
| 13.2 a) ii | Descriptions écrites, photos et descriptions d'images, entrées et sorties accessibles comprises | `Photo`, chacune avec sa description ; `Entrance` | `Photos`, `Entrances` |
| 13.2 a) iii | Une description de l'évacuation d'urgence, du type d'alarmes incendie et des ascenseurs | `emergencyExits`, `fireAlarms`, `elevators` | `EmergencyExits`, `FireAlarms`, `Elevators` |
| 13.2 a) iv | Le contact d'un employé pour les questions, les demandes d'accommodement et les méthodes de rechange | `Contact` | `Contact` |
| 13.2 b) i | Les éléments i à iii de 13.2 a) élaborés en consultation avec des personnes en situation de handicap ou les organismes qui les représentent | `Consultation` | `Consultation` |
| 13.3.2, 13.3.3 | Files et aires d'attente près de l'entrée principale, avec des sièges prioritaires ; appareils libre-service conformes à CSA/ASC B651.2:25 | `Feature::AccessibleQueue`, `RestSeating`, `AccessibleSelfService` | — |
| 13.5 | Une aire de soulagement des chiens-guides et d'assistance près de l'entrée la plus proche du service, d'au moins 2 600 mm sur 2 600 mm | `Feature::ServiceDogReliefArea` | `ServiceDogReliefArea` |
| 14.1 b), d) | Personnes de soutien admises sans preuve du besoin et sans frais ni autres charges | `supportPersonsFree` | `SupportPersons` |
| 15.1, 15.2 | Chiens-guides et d'assistance admis, gardés avec la personne, et sans les frais des animaux de compagnie | `ServiceDogs::admitted()` | `ServiceDogs` |
| 15.4 | Là où la loi les exclut, le fait rendu public ; là où la santé et la sécurité les excluent, les parties du service décrites ; une méthode de rechange convenue à l'avance | `ServiceDogs::restricted()` avec sa solution de rechange | `ServiceDogs` |
| 17, annexe A | Un processus pour recevoir les commentaires sur le service accessible, en accuser réception, y donner suite et y répondre, commentaires anonymes compris | `feedback` | `Feedback` |

Le paragraphe 13.2 c) demande que les renseignements de 13.2 a) soient fournis sur demande en format accessible, et
11.2.3 qu'ils soient écrits en langage clair : l'application les rend, et peut offrir sur demande des versions
`Feature::LargePrint`, `Braille` ou `PlainLanguage`. L'annexe A de l'article 17 dit ce que contient le processus de
commentaires — une personne désignée par son titre de poste, des commentaires anonymes, la poste, le téléphone et le
courriel, un accusé de réception — : `feedback` le décrit dans les mots de l'organisation, et la bibliothèque n'en
vérifie pas les parties.

Les mesures suivent le conseil du vocabulaire [A11yJSON](https://sozialhelden.github.io/a11yjson) : un visiteur
juge d'après les mesures, pas d'après une étiquette. La bibliothèque ne les compare pas à CSA/ASC B651:23, que 13.3.1,
13.4 et 13.5 citent pour l'environnement bâti : une porte plus étroite que ce qu'exige B651 est tout de même publiée
telle qu'elle est.
