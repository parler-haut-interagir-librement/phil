# Reference

## `Phil\Assessment\Question`

| Type | Role |
|---|---|
| `Question` | One version of a question: identifier, version, stem, interaction, feedback, stimulus, tags; `type()`, `withVersion()`. |
| `Stimulus` | One version of a text several questions share: identifier, version, title, text; `withVersion()`. |
| `QuestionType` | The nine types; `partialCredits()`, `isMarkedByHand()`. |
| `PartialCredit` | `AllOrNothing`, `PerPart`, `RightMinusWrong`, `Transitions`. |
| `Choice` | An option by identifier, with its text; `ids()` checks a list of them. |
| `Answer` | An answer as its question read it; `text()`, `list()`, `map()`, `equals()`. |
| `Identifier` | The rules of the identifiers and of the texts. |

## `Phil\Assessment\Interaction`

| Type | Role |
|---|---|
| `Interaction` | Reads, marks and shows one kind of question: `type()`, `partialCredit()`, `answer()`, `score()`, `presentation()`, `solution()`, `toArray()`. |
| `ChoiceInteraction` | One choice or several; a single choice may draw its choices: `shown()`, `answerShown()`, `drawShortfall()`. |
| `DrawShortfall` | A pool smaller than its draw: the choices available and the number asked. |
| `TrueFalseInteraction` | A statement that is true or false. |
| `ShortAnswerInteraction`, `AnswerPattern` | A few words compared to accepted patterns, each with its percent. |
| `NumericInteraction` | A decimal within a tolerance, in its `Unit` or an equivalent one if it admits them. |
| `Unit` | A unit by its symbol: `tryFrom()`, `symbols()`, `convert()` within its dimension. |
| `Dimension` | Length, mass, time or volume. |
| `MatchingInteraction` | Premises matched to targets. |
| `OrderingInteraction` | Items put back in order. |
| `ClozeInteraction`, `Gap` | A text with gaps, each with the texts it accepts. |
| `EssayInteraction` | A free text marked by hand, with the guidance of its markers. |
| `TextMatch` | Internal: the comparison of short texts and the order of a seed. |
| `PartialCreditReader` | Internal: reads the partial credit of a question. |

## `Phil\Assessment\Score`

| Type | Role |
|---|---|
| `Decimal` | An exact decimal held in millionths; `of()`, `plus()`, `minus()`, `times()`, `timesRatio()`, `timesInt()`, `timesDecimal()`, `dividedBy()`, `ratio()`, `round()`, comparisons, `toString()`. |
| `Fraction` | An exact share from 0 to 1, kept reduced; `of()`, `percent()`, `exceeds()`, `toString()`, `fromString()`. |
| `Credit` | A share with its steps, or pending; `full()`, `none()`, `of()`, `pending()`. |
| `Step` | A line of an explanation: a code and its parameters. |

## `Phil\Assessment\Definition`

| Type | Role |
|---|---|
| `Assessment` | Questions with their points, behaviour, time limit, attempts, pass mark; `maximum()`. |
| `AssessmentItem` | A question of an assessment, with its points. |
| `Behaviour` | Deferred, with certainty or not, or interactive with its tries and penalty; `triesFor()`, `maximumFactor()`. |
| `BehaviourMode` | `Deferred`, `Interactive`. |
| `Certainty` | `Low`, `Medium`, `High`; `rightFactor()`, `wrongFactor()`. |
| `Accommodation` | A person's extra time and extra tries. |

## `Phil\Assessment\Bank`

| Type | Role |
|---|---|
| `QuestionRepository` | Keeps the versions of the questions and of the stimuli. |
| `InMemoryQuestionRepository` | The versions in memory; `all()`. |
| `QuestionBank` | `save()`, `saveStimulus()`, `exists()`: new versions, never a change in place. |

## `Phil\Assessment\Attempt`

| Type | Role |
|---|---|
| `Attempt` | One person's attempt: `start()`, `record()`, `triesLeft()`, `end()`, `expireIfDue()`, `mark()`, `secondsLeft()`, `isPastDeadline()`, `item()`, `seedFor()` a question's seed. |
| `AttemptItem` | A question of an attempt: the version it showed, its points, its stimulus, its tries, its mark by hand. |
| `ItemTry` | An answer recorded, with its certainty and its instant. |
| `ManualMark` | A mark given by hand, with its marker, its comment and its instant. |
| `EndReason` | `Submitted`, `TimeExpired`, `AdaptiveStop`. |

## `Phil\Assessment\Grading`

| Type | Role |
|---|---|
| `Grader` | `grade()` marks an attempt; `credit()` gives the credit of the last answer. |
| `AttemptResult` | The marks of an attempt, its total, its highest total, whether it waits, whether it passes. |
| `ItemResult` | The mark of a question, its highest mark, its steps. |
| `ItemStatistics` | `of()`: facility and discrimination of each version of a question. |
| `QuestionStatistics` | The figures of one version; `distinguishesPoorly()`. |
| `DistractorAnalysis` | `of()`: the options of each choice question as the stronger and the weaker groups chose them; `groupSize()`: 27 % of the attempts, rounded half up. |
| `DistractorTable` | The options of one version, the omitted answers of each group; `toReview()`. |
| `ChoiceCount` | One option, whether it is right, its count in each group and the attempts of each shown it; `deservesReview()`. |
| `MarkerAgreement` | `of()`: the exact agreement of two markers, the disagreements and the copies awaiting a second mark; `comparable()`, `percent()`. |
| `Disagreement` | A copy marked differently, with both marks. |

## `Phil\Assessment\Format`

| Type | Role |
|---|---|
| `AssessmentDocument` | The exchange format `phil-assessment/1`; `fromJson()`, `toJson()`. |
| `QuestionFormat` | A question and a stimulus as fields, and back. |
| `AssessmentFormat` | An assessment and an accommodation as fields, and back. |
| `AttemptFormat` | An attempt as the fields a storage keeps, and back. |
| `Fields` | Internal: the typed fields of a decoded document. |

## `Phil\Assessment\Import`

| Type | Role |
|---|---|
| `QuestionImportProfile` | The import profile of the CSV file of questions, and `limits()`, the bounds of the file read. |
| `QuestionImportTarget` | The bank as the target of phil/import-wizard. |
| `QuestionRowRule` | The check of a whole row in the dry run. |
| `QuestionRows` | A row read as a question. |

## `Phil\Assessment\Exception`

| Type | Role |
|---|---|
| `AssessmentException` | The interface of every exception of the library. |
| `InvalidQuestion` | A question, a stimulus, an assessment or a part that breaks a rule. |
| `InvalidAnswer` | An answer a question cannot read; `reason`. |
| `AttemptRefused` | An operation an attempt refuses; `reason`, one of its constants. |
| `InvalidDocument` | A document or a stored attempt that cannot be read, with the path of its fault. |
| `InvalidDecimal` | A decimal that cannot be read, or an operation beyond the range. |
| `UnknownQuestion` | A question, a version or a stimulus the bank lacks. |
| `InvalidRow` | A row of the CSV file that is not a question, with its column. |
