<!-- phil-dev source-sha256=7cd6de6021dc4c6ca4364d52ab8c1d83d659b9f6ed0948d3755f709930745fcc -->
# Activités

Une `Activity` contient un identifiant, un `Schedule`, une grille et une `ActivityPolicy`. Chaque appel de `PeerReview`
reçoit l'activité et lit sa phase sur l'horloge.

## Phases

| Phase | Ce qui se passe | Datée |
|---|---|---|
| `NotStarted` | Rien encore. | Avant la première fenêtre |
| `Submission` | Les auteurs remettent leur travail, et le remettent de nouveau. | Toujours |
| `Calibration` | Les correcteurs tentent les exemples déjà notés ; les correcteurs sont répartis. | Quand la politique étalonne |
| `Assessment` | Les correcteurs évaluent les travaux qui leur sont attribués, et le leur quand on le demande ; les enseignants évaluent ; les correcteurs sont répartis. | Toujours |
| `Grading` | Les enseignants évaluent ce qui le demande ; les auteurs lisent leurs commentaires. | Facultative |
| `Closed` | Les auteurs lisent leurs commentaires ; plus rien ne change. | Après la dernière fenêtre |

Un `PhaseWindow` va de son début, inclus, à sa fin, exclue ; les instants sont gardés en UTC. Un `Schedule` prend les
fenêtres dans leur ordre, chaque phase une seule fois, chacune commençant quand la précédente finit, si bien qu'un
instant tombe toujours dans exactement une phase. Un calendrier date toujours la remise et l'évaluation. Une activité
date une phase d'étalonnage exactement quand sa politique a une `CalibrationPolicy`.

## Grille

La grille est une liste de 1 à 50 `Criterion` de `phil/proposal-review`, aux identifiants distincts, chacun sur sa
propre échelle et avec son poids. Chaque évaluation — celle d'un pair, celle d'un auteur sur son propre travail, celle
d'un enseignant — et chaque exemple d'étalonnage la remplit : chaque critère une fois, dans son échelle, et rien
d'autre. `Activity::check()` refuse tout le reste avec `InvalidInput` ; `Activity::score()` donne le score pondéré
d'une grille remplie, de 0 à 1, chaque critère étant d'abord ramené à 0–1 sur sa propre échelle.

## Politique

| Réglage | Valeur par défaut | Sens |
|---|---|---|
| `reviewsPerSubmission` | 3 | Les pairs qui évaluent chaque travail, et les travaux que chaque correcteur évalue ; de 1 à 20. |
| `selfAssessment` | false | Si chaque auteur évalue aussi son propre travail. |
| `aggregation` | `Median` | Comment les scores des pairs forment la note d'un travail, et la référence des pairs pour une correction. |
| `teacherPrevails` | true | Si l'évaluation d'un enseignant remplace celle des pairs dans la note du travail et dans la référence de ses corrections. |
| `strictness` | `Fair` | La vitesse à laquelle la qualité d'une correction s'éloigne de sa référence. |
| `minimumComparisons` | 2 | Les autres évaluations du même travail nécessaires pour noter une correction contre les pairs ; de 1 à 20. |
| `workWeight` | 80 | La part du travail dans la note finale, en pourcentage ; les corrections ont le reste. |
| `revealReviewers` | false | Si les auteurs voient quel pair a écrit chaque évaluation. |
| `calibration` | null | La `CalibrationPolicy`, quand le calendrier date sa phase. |

## Remise

`submit()` remet un travail pendant la phase de remise, nommé par son identifiant, son auteur et une référence
facultative à l'endroit où l'application le garde (de 1 à 2 048 octets sans caractère de contrôle). Le remettre de
nouveau sous le même identifiant le remplace. Un auteur remet un seul travail : un second identifiant pour le même
auteur, ou un identifiant qui appartient à un autre auteur, est refusé. Un auteur est une personne ou une équipe,
nommée par un identifiant stable.

## Répartition

`allocate()` tire les correcteurs une seule fois, pendant la phase d'étalonnage ou d'évaluation, parmi les travaux
remis. Les auteurs sont mélangés en cercle et chacun corrige les travaux des auteurs qui le suivent : chaque travail
reçoit exactement `reviewsPerSubmission` correcteurs et chaque auteur corrige exactement autant de travaux, jamais le
sien. Le mélange tire du germe — de 1 à 255 octets — si bien que le même germe et les mêmes travaux donnent la même
répartition, quel que soit l'ordre dans lequel le stockage les liste : publier le germe ensuite permet à chacun de
vérifier qu'il n'a pas été arrangé. Gardez le germe secret jusqu'à ce que la répartition soit faite.

Un `Conflict` déclare un correcteur qui ne doit pas évaluer le travail d'un auteur : coéquipiers, proches. Un mélange
qui rompt un conflit est suivi d'un autre, 64 fois au plus ; au-delà, la répartition est refusée et les travaux en
conflit sont attribués à la main. La répartition demande un travail de plus que les corrections demandées, et répartit
10 000 travaux au plus.

`allocateTo()` attribue un travail à un correcteur à la main pendant les mêmes phases — un auteur en retard, un
remplacement, un correcteur extérieur à la classe — mais jamais à son auteur. `allocationsOf()` liste les travaux
attribués à un correcteur.

## Étalonnage

Une `CalibrationPolicy` contient de 1 à 20 `Example` : des travaux que les enseignants ont évalués, dont les scores sont
la référence. Pendant la phase d'étalonnage, `attemptCalibration()` note un exemple : la tentative garde son écart à la
référence, de 0 à 1, et si elle est d'accord, c'est-à-dire si l'écart est au plus la tolérance (0,15 par défaut). Un
correcteur tente chaque exemple jusqu'à ce qu'il soit d'accord ou que `maxAttempts` (3 par défaut, 10 au plus)
s'épuisent ; un exemple réglé n'est pas tenté de nouveau.

`calibrationStatus()` dit les exemples réussis, épuisés et encore ouverts. `revealedReference()` donne la référence d'un
exemple seulement une fois qu'il est réglé pour le correcteur, pour qu'elle ne puisse pas être copiée dès la première
tentative. Quand l'étalonnage est `required` (la valeur par défaut), un correcteur n'évalue un pair qu'une fois chaque
exemple réglé ; épuiser ses tentatives règle aussi un exemple, pour que personne ne soit bloqué, et les notes disent
qui était d'accord sur tous.

## Évaluation

`assess()` enregistre une évaluation pendant la phase d'évaluation : un travail attribué au correcteur, ou le propre
travail du correcteur quand la politique demande l'autoévaluation. `assessAsTeacher()` enregistre l'évaluation d'un
enseignant pendant la phase d'évaluation ou de notation ; un enseignant est quiconque l'application laisse l'appeler,
mais jamais l'auteur du travail. Chaque évaluation remplit la grille et peut porter un commentaire en texte UTF-8, de
20 000 octets au plus. Évaluer de nouveau un travail remplace l'évaluation antérieure du même correcteur.

## Commentaires

`feedbackFor()` donne à un auteur les évaluations de son travail dès la phase de notation : celles des enseignants
d'abord, puis celles des pairs, puis les siennes, chaque genre dans l'ordre où il a été remis. L'identifiant d'un pair
est omis à moins que la politique ne révèle les correcteurs ; ceux d'un enseignant et de l'auteur lui-même sont gardés.

## Événements

Avec un répartiteur d'événements, `PeerReview` annonce `SubmissionReceived`, `ReviewersAllocated` (les correcteurs qui
ont reçu du travail, une seule fois chacun, et le nombre), `CalibrationAttempted` et `AssessmentSubmitted`. Les
événements ne portent que des identifiants : jamais de scores, de commentaires ni de références.
