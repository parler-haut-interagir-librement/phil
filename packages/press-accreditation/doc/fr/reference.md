<!-- phil-dev source-sha256=79f923045b1b3622e0df85d13c66dee451ab2a131f1fd51e5d7aee6349d81e9a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PressDesk` | Le bureau valide d'un événement : politique, demandes, badges et retombées ; ses décisions, ses vues et sa purge. |
| `AccreditationRequest` | La demande d'une personne et sa piste d'audit ; les décisions que son statut permet. |
| `Step` | Un changement d'une demande : son statut, quand, quel réviseur, pourquoi. |
| `AccreditationPolicy` | Ce que le bureau accrédite et demande : rôles, preuves, dernier jour, places. |
| `Coverage` | Une retombée qu'un média accrédité a publiée au sujet de l'événement. |
| `Role` | Ce que fait une personne accréditée à l'événement. |
| `Medium` | Où paraît la couverture. |
| `Status` | Où en est une demande. |
| `Reason` | Pourquoi une demande est refusée ou une accréditation retirée. |
| `View\Badge` | Ce qu'un badge et la liste de l'entrée montrent d'une personne accréditée. |
| `Format\PressDeskJson` | La forme rangée d'un bureau, en JSON ou en tableau. |
| `Exception\PressAccreditationException` | Chaque exception que lance la bibliothèque. |
| `Exception\InvalidAccreditation` | Un bureau, une demande, une de leurs parties ou une forme rangée qui enfreint une règle, avec la place et le motif. |
| `Exception\RefusedTransition` | Une décision que l'état d'une demande ne permet pas. |
| `Exception\UnknownApplicant` | Une décision qui nomme une personne sans demande. |
