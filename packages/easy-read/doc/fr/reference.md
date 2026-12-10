<!-- phil-dev source-sha256=63cbbb8b136ccb45ecee06809fff63d63bba00398ed3e980aaf9a5faf017151d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `EasyRead` | Le service : `fingerprint()`, `draft()`, `revise()`, `check()`, `submit()`, `review()`, `withdraw()`, `version()`, `versionsOf()`, `current()`, `exportOf()`, `forgetContent()`, `forgetMember()`. |
| `Level` | Langage clair ou facile à lire ; `requiresPanel()`. |
| `Status` | Brouillon, en relecture, validée, remplacée ou retirée ; `isClosed()`. |
| `ReviewerRole` | Réviseur ou groupe de lecteurs. |
| `Version` | Une version gardée : identifiant, contenu, niveau, langue, public, texte, empreinte de la source, auteur, déclaration, statut, moments, justifications, relectures, retrait, réviseur du texte ; `isAssisted()`, `isWrittenFrom()`, `mayCarryEasyReadLogo()`, `approvals()`, `isWrittenBy()`, `involves()`, `with()`, `withoutMember()`, `toArray()`. |
| `Review` | Une relecture : relecteur, rôle, approbation, commentaire, moment ; `withoutReviewer()`, `toArray()`. |
| `Audience` | Les lecteurs à qui s'adresse une version et leurs obstacles ; `toArray()`. |
| `ContentRef` | Un contenu de l'application par type et identifiant ; `fromKey()`, `key()`, `equals()`. |
| `Checker` | Fait tourner les règles sur un texte ; `ruleIds()`, `check()`. |
| `Report` | Ce que les vérifications ont trouvé et ce que mesure le texte ; `isClean()`, `rules()`, `findingsOf()`, `meanSentenceLength()`, `toArray()`. |
| `Finding` | Une chose qu'une règle a trouvée, et où ; `cut()`, `toArray()`. |
| `Document`, `Sentence` | Un texte lu en paragraphes de phrases, chacune avec ses mots ; `parse()`, `sentences()`, `countSentences()`, `countWords()`, `excerpt()`. |
| `Contract\RuleInterface` | Une règle mesurable. |
| `Rule\SentenceLength`, `Rule\ParagraphLength`, `Rule\LongWords` | Les règles qui mesurent, chacune avec ses `Rule\Limits` par niveau. |
| `Rule\Capitals`, `Rule\NumbersAsWords`, `Rule\SpecialCharacters` | Les autres règles par défaut. |
| `Rule\PassiveVoice` | La voix passive, une règle qu'une application ajoute à sa liste. |
| `Rule\Limits` | La limite d'une règle qui mesure à chaque niveau ; `at()`. |
| `Text` | Les contrôles des lignes et des textes ; `line()`, `body()`. |
| `Identifier` | Les contrôles des membres, des identifiants de contenu, des versions, des langues et des empreintes ; `language()`. |
| `Contract\EasyReadStoreInterface`, `InMemoryEasyReadStore` | Où les versions sont gardées. |
| `Event\VersionDrafted`, `Event\VersionValidated`, `Event\VersionWithdrawn` | Envoyés après qu'une version est rédigée, validée ou retirée, avec des identifiants seulement. |
| `Exception\EasyReadExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidVersion` | Un identifiant, une langue, une empreinte, un public, un texte, une justification, un commentaire, une règle, un nombre de lecteurs ou une page refusés. |
| `Exception\VersionNotFound` | Aucune version de cet identifiant. |
| `Exception\ChecksNotPassed` | Des règles trouvent encore quelque chose sans justification ; `rules`. |
| `Exception\NotAllowed` | L'auteur ou le réviseur d'un texte qui le relit. |
| `Exception\WrongStatus` | Une étape qui ne s'applique pas au statut de la version. |
