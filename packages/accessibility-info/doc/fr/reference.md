<!-- phil-dev source-sha256=bdd8429809fc578dd51fd4d100eb8dcded0d3ac022ada78ad02815fec0d7f463 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `AccessibilityInfo` | Les renseignements valides d'un lieu ou d'un événement ; ses changements, manques, entrées sans marche, interruptions en cours et réponses. |
| `Subject` | Un lieu ou un événement. |
| `Level` | Le résumé fauteuil roulant, aux valeurs d'OpenStreetMap : oui, limité, non. |
| `Entrance` | Une entrée et sortie, avec ses marches, sa hauteur de marche, sa largeur de porte, sa rampe et sa porte automatique. |
| `Toilet` | Une salle de toilettes, où elle est et ce qu'elle a. |
| `Offer` | Un soutien offert, toujours là ou sur demande, avec les jours de préavis pour le demander. |
| `Feature` | Les soutiens et installations, en clés stables, avec leur libellé anglais. |
| `Availability` | Fourni, ou sur demande. |
| `Photo` | Une photo du lieu et sa description. |
| `Sensory` | Le bruit, les lumières clignotantes et une description. |
| `Noise` | Calme, modéré, bruyant ou variable. |
| `FireAlarm` | Sonore, visuelle, tactile ou message vocal. |
| `Contact` | Qui répond aux questions et aux demandes d'accommodement : un courriel, un téléphone ou les deux. |
| `Consultation` | Qui a revu les renseignements, et quand. |
| `ServiceDogs` | Admis partout, ou restreints là où la loi ou la sécurité l'exige, avec la solution de rechange. |
| `Disruption` | Un avis qu'un élément est hors service, avec sa fin estimée, ses solutions de rechange et son contact. |
| `Gap` | Un morceau que CAN-ASC-5.2.1 demande de publier et qui manque, avec son article (`clause()`) et son paragraphe (`reference()`). |
| `View\Answer` | Ce que disent les renseignements d'un besoin nommé par un visiteur. |
| `View\SchemaOrg` | Les valeurs `amenityFeature` de schema.org des renseignements. |
| `Format\AccessibilityInfoJson` | La forme rangée des renseignements, en JSON ou en tableau. |
| `Exception\AccessibilityInfoException` | Chaque exception que lance la bibliothèque. |
| `Exception\InvalidAccessibilityInfo` | Des renseignements, une partie ou une forme rangée qui brisent une règle, avec la place et la raison. |
| `Exception\UnknownEntry` | Un retrait qui nomme une entrée absente des renseignements. |
