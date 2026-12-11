<!-- phil-dev source-sha256=4e6f958a67ed0826c61d7862206f5d864784d33fce78a98bf6393f740f5c3947 -->
# Référence

## `Phil\Assessment\Question`

| Type | Rôle |
|---|---|
| `Question` | Une version d'une question : identifiant, version, énoncé, interaction, rétroaction, stimulus, étiquettes ; `type()`, `withVersion()`. |
| `Stimulus` | Une version d'un texte que plusieurs questions partagent : identifiant, version, titre, texte ; `withVersion()`. |
| `QuestionType` | Les neuf types ; `partialCredits()`, `isMarkedByHand()`. |
| `PartialCredit` | `AllOrNothing`, `PerPart`, `RightMinusWrong`, `Transitions`. |
| `Choice` | Une option par identifiant, avec son texte ; `ids()` en vérifie une liste. |
| `Answer` | Une réponse telle que sa question l'a lue ; `text()`, `list()`, `map()`, `equals()`. |
| `Identifier` | Les règles des identifiants et des textes. |

## `Phil\Assessment\Interaction`

| Type | Rôle |
|---|---|
| `Interaction` | Lit, note et montre un genre de question : `type()`, `partialCredit()`, `answer()`, `score()`, `presentation()`, `solution()`, `toArray()`. |
| `ChoiceInteraction` | Un choix ou plusieurs ; un choix unique peut tirer ses choix : `shown()`, `answerShown()`, `drawShortfall()`. |
| `DrawShortfall` | Une réserve plus petite que son tirage : les choix disponibles et le nombre demandé. |
| `TrueFalseInteraction` | Un énoncé vrai ou faux. |
| `ShortAnswerInteraction`, `AnswerPattern` | Quelques mots comparés à des motifs acceptés, chacun avec son pourcentage. |
| `NumericInteraction` | Un décimal dans une tolérance, dans son `Unit` ou une unité équivalente si elle les admet. |
| `Unit` | Une unité par son symbole : `tryFrom()`, `symbols()`, `convert()` dans sa grandeur. |
| `Dimension` | Longueur, masse, durée ou volume. |
| `MatchingInteraction` | Des prémisses appariées à des cibles. |
| `OrderingInteraction` | Des éléments remis en ordre. |
| `ClozeInteraction`, `Gap` | Un texte à trous, chacun avec les textes qu'il accepte. |
| `EssayInteraction` | Un texte libre noté à la main, avec les consignes de ses correcteurs. |
| `TextMatch` | Interne : la comparaison de textes courts et l'ordre d'une graine. |
| `PartialCreditReader` | Interne : lit le crédit partiel d'une question. |

## `Phil\Assessment\Score`

| Type | Rôle |
|---|---|
| `Decimal` | Un décimal exact tenu en millionièmes ; `of()`, `plus()`, `minus()`, `times()`, `timesRatio()`, `timesInt()`, `timesDecimal()`, `dividedBy()`, `ratio()`, `round()`, comparaisons, `toString()`. |
| `Fraction` | Une part exacte de 0 à 1, gardée réduite ; `of()`, `percent()`, `exceeds()`, `toString()`, `fromString()`. |
| `Credit` | Une part avec ses étapes, ou en attente ; `full()`, `none()`, `of()`, `pending()`. |
| `Step` | Une ligne d'explication : un code et ses paramètres. |

## `Phil\Assessment\Definition`

| Type | Rôle |
|---|---|
| `Assessment` | Des questions avec leurs points, comportement, limite de temps, tentatives, note de passage ; `maximum()`. |
| `AssessmentItem` | Une question d'une évaluation, avec ses points. |
| `Behaviour` | Différé, avec certitude ou non, ou interactif avec ses essais et sa pénalité ; `triesFor()`, `maximumFactor()`. |
| `BehaviourMode` | `Deferred`, `Interactive`. |
| `Certainty` | `Low`, `Medium`, `High` ; `rightFactor()`, `wrongFactor()`. |
| `Accommodation` | Le temps supplémentaire et les essais supplémentaires d'une personne. |

## `Phil\Assessment\Bank`

| Type | Rôle |
|---|---|
| `QuestionRepository` | Garde les versions des questions et des stimuli. |
| `InMemoryQuestionRepository` | Les versions en mémoire ; `all()`. |
| `QuestionBank` | `save()`, `saveStimulus()`, `exists()` : de nouvelles versions, jamais un changement sur place. |

## `Phil\Assessment\Attempt`

| Type | Rôle |
|---|---|
| `Attempt` | La tentative d'une personne : `start()`, `record()`, `triesLeft()`, `end()`, `expireIfDue()`, `mark()`, `secondsLeft()`, `isPastDeadline()`, `item()`, `seedFor()` la graine d'une question. |
| `AttemptItem` | Une question d'une tentative : la version montrée, ses points, son stimulus, ses essais, sa note à la main. |
| `ItemTry` | Une réponse enregistrée, avec sa certitude et son instant. |
| `ManualMark` | Une note donnée à la main, avec son correcteur, son commentaire et son instant. |
| `EndReason` | `Submitted`, `TimeExpired`, `AdaptiveStop`. |

## `Phil\Assessment\Grading`

| Type | Rôle |
|---|---|
| `Grader` | `grade()` note une tentative ; `credit()` donne le crédit de la dernière réponse. |
| `AttemptResult` | Les notes d'une tentative, son total, son total maximal, si elle attend, si elle est réussie. |
| `ItemResult` | La note d'une question, sa note maximale, ses étapes. |
| `ItemStatistics` | `of()` : facilité et discrimination de chaque version d'une question. |
| `QuestionStatistics` | Les chiffres d'une version ; `distinguishesPoorly()`. |
| `DistractorAnalysis` | `of()` : les choix de chaque question à choix selon les groupes fort et faible ; `groupSize()` : 27 % des tentatives, arrondi à la demie supérieure. |
| `DistractorTable` | Les choix d'une version, les réponses omises de chaque groupe ; `toReview()`. |
| `ChoiceCount` | Un choix, s'il est bon, son compte dans chaque groupe et les tentatives de chacun qui l'ont vu ; `deservesReview()`. |
| `MarkerAgreement` | `of()` : l'accord exact de deux correctrices, les désaccords et les copies qui attendent une seconde note ; `comparable()`, `percent()`. |
| `Disagreement` | Une copie notée différemment, avec les deux notes. |

## `Phil\Assessment\Format`

| Type | Rôle |
|---|---|
| `AssessmentDocument` | Le format d'échange `phil-assessment/1` ; `fromJson()`, `toJson()`. |
| `QuestionFormat` | Une question et un stimulus en champs, et inversement. |
| `AssessmentFormat` | Une évaluation et une adaptation en champs, et inversement. |
| `AttemptFormat` | Une tentative en champs que garde un stockage, et inversement. |
| `Fields` | Interne : les champs typés d'un document décodé. |

## `Phil\Assessment\Import`

| Type | Rôle |
|---|---|
| `QuestionImportProfile` | Le profil d'import du fichier CSV des questions, et `limits()`, les bornes du fichier lu. |
| `QuestionImportTarget` | La banque comme cible de phil/import-wizard. |
| `QuestionRowRule` | La vérification d'une ligne entière dans la simulation. |
| `QuestionRows` | Une ligne lue comme une question. |

## `Phil\Assessment\Exception`

| Type | Rôle |
|---|---|
| `AssessmentException` | L'interface de toutes les exceptions de la bibliothèque. |
| `InvalidQuestion` | Une question, un stimulus, une évaluation ou une partie qui enfreint une règle. |
| `InvalidAnswer` | Une réponse qu'une question ne peut pas lire ; `reason`. |
| `AttemptRefused` | Une opération qu'une tentative refuse ; `reason`, l'une de ses constantes. |
| `InvalidDocument` | Un document ou une tentative stockée qu'on ne peut pas lire, avec le chemin de sa faute. |
| `InvalidDecimal` | Un décimal qu'on ne peut pas lire, ou une opération hors de la plage. |
| `UnknownQuestion` | Une question, une version ou un stimulus que la banque n'a pas. |
| `InvalidRow` | Une ligne du fichier CSV qui n'est pas une question, avec sa colonne. |
