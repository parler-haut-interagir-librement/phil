# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `EasyRead` | The service: `fingerprint()`, `draft()`, `revise()`, `check()`, `submit()`, `review()`, `withdraw()`, `version()`, `versionsOf()`, `current()`, `exportOf()`, `forgetContent()`, `forgetMember()`. |
| `Level` | Plain language or easy read; `requiresPanel()`. |
| `Status` | Draft, in review, validated, superseded or withdrawn; `isClosed()`. |
| `ReviewerRole` | Editor or panel. |
| `Version` | A version kept: identifier, content item, level, locale, audience, text, source fingerprint, author, disclosure, status, moments, justifications, reviews, withdrawal, reviser; `isAssisted()`, `isWrittenFrom()`, `mayCarryEasyReadLogo()`, `approvals()`, `isWrittenBy()`, `involves()`, `with()`, `withoutMember()`, `toArray()`. |
| `Review` | One review: reviewer, role, approval, comment, moment; `withoutReviewer()`, `toArray()`. |
| `Audience` | The readers a version is written for and their barriers; `toArray()`. |
| `ContentRef` | A content item of the application by type and identifier; `fromKey()`, `key()`, `equals()`. |
| `Checker` | Runs the rules over a text; `ruleIds()`, `check()`. |
| `Report` | What the checks found and what the text measures; `isClean()`, `rules()`, `findingsOf()`, `meanSentenceLength()`, `toArray()`. |
| `Finding` | One thing a rule found, and where; `cut()`, `toArray()`. |
| `Document`, `Sentence` | A text read as paragraphs of sentences, each with its words; `parse()`, `sentences()`, `countSentences()`, `countWords()`, `excerpt()`. |
| `Contract\RuleInterface` | One measurable rule. |
| `Rule\SentenceLength`, `Rule\ParagraphLength`, `Rule\LongWords` | The measuring rules, each with its `Rule\Limits` by level. |
| `Rule\Capitals`, `Rule\NumbersAsWords`, `Rule\SpecialCharacters` | The other default rules. |
| `Rule\PassiveVoice` | The passive voice, a rule an application adds to its list. |
| `Rule\Limits` | The limit of a measuring rule at each level; `at()`. |
| `Text` | The checks of lines and bodies; `line()`, `body()`. |
| `Identifier` | The checks of members, content identifiers, versions, locales and fingerprints; `language()`. |
| `Contract\EasyReadStoreInterface`, `InMemoryEasyReadStore` | Where the versions are kept. |
| `Event\VersionDrafted`, `Event\VersionValidated`, `Event\VersionWithdrawn` | Dispatched after a version is drafted, validated or withdrawn, with identifiers only. |
| `Exception\EasyReadExceptionInterface` | Every exception of the package. |
| `Exception\InvalidVersion` | An identifier, a locale, a fingerprint, an audience, a text, a justification, a comment, a rule, a limit of readers or a page refused. |
| `Exception\VersionNotFound` | No such version. |
| `Exception\ChecksNotPassed` | Rules still find something without a justification; `rules`. |
| `Exception\NotAllowed` | The author or the reviser of a text reviewing it. |
| `Exception\WrongStatus` | A step that does not apply to the version's status. |
