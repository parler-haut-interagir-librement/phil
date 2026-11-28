<!-- phil-dev source-sha256=d940c098c486bfe94f79fd1db37b808f0c12967f81b44fb827a8c7c6f591268d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PeerReview` | Le service : remise, répartition, étalonnage, évaluation, commentaires et notes, chacun dans sa phase. |
| `Activity` | Une activité : son identifiant, son calendrier, sa grille et sa politique ; vérifie et note une grille remplie. |
| `ActivityPolicy` | Comment une activité corrige et note. |
| `Schedule` | Les phases datées d'une activité, sans interruption. |
| `PhaseWindow` | Une phase datée, début inclus, fin exclue. |
| `Phase` | Les phases, dans leur ordre. |
| `Strictness` | La vitesse à laquelle la qualité d'une correction baisse avec son écart à la référence. |
| `Submission` | Un travail remis par un auteur. |
| `Allocation` | Un travail attribué à un correcteur. |
| `Allocator` | La répartition aléatoire équilibrée, tirée d'un germe, qui évite les conflits. |
| `Conflict` | Un correcteur qui ne doit pas évaluer le travail d'un auteur. |
| `Assessment` | Une grille remplie et son commentaire, par un correcteur sur un travail. |
| `AssessmentKind` | Pair, soi-même ou enseignant. |
| `Feedback` | Une évaluation telle que son auteur la lit. |
| `Calibration\CalibrationPolicy` | Les exemples, la tolérance, les tentatives, et si l'étalonnage est obligatoire. |
| `Calibration\Example` | Un travail déjà noté et ses scores de référence. |
| `Calibration\CalibrationAttempt` | Une tentative sur un exemple, son écart et son accord ou non. |
| `Calibration\CalibrationStatus` | Les exemples réussis, épuisés et ouverts pour un correcteur. |
| `Grading\Grader` | La double note, indépendamment de tout stockage. |
| `Grading\Grades` | Les notes d'une activité, par travail et par participant. |
| `Grading\WorkGrade` | La note d'un travail et son fondement. |
| `Grading\ReviewQuality` | La qualité d'une correction, sa référence et son écart. |
| `Grading\ParticipantGrade` | Les notes du travail, des corrections et la note finale d'un participant. |
| `Grading\Basis` | Ce sur quoi une note repose : enseignant, pairs ou trop peu. |
| `Grading\Distance` | L'écart entre des scores et une référence, de 0 à 1. |
| `Contract\PeerReviewStore` | Où sont gardés les enregistrements d'une activité. |
| `Memory\InMemoryPeerReviewStore` | Le stockage en mémoire. |
| `Event\SubmissionReceived` | Un travail a été remis. |
| `Event\ReviewersAllocated` | Des correcteurs ont été répartis. |
| `Event\CalibrationAttempted` | Un exemple a été tenté. |
| `Event\AssessmentSubmitted` | Une évaluation a été enregistrée. |
| `Exception\PeerReviewException` | Toutes les exceptions du paquet. |
| `Exception\InvalidInput` | Une valeur jamais acceptée. |
| `Exception\Refused` | Une demande valide refusée dans la phase ou l'état courant. |
| `Exception\NotFound` | Une remise ou un exemple que l'activité n'a pas. |
