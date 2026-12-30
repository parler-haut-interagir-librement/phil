<!-- phil-dev source-sha256=c179faaeb4c6e379b2683d5c2622557d1d976514918416517ebfd549d612852a -->
# Questions et réponses

Une question appartient à une **section** : un cours, un groupe, une catégorie, tout ce que l'application nomme par un
identifiant de lettres, de chiffres, de `.`, de `_`, de `:`, de `/` ou de `-`. Le bundle garde les questions de toutes
les sections dans les mêmes tables et ne lit jamais rien d'autre d'une section : la politique décide ce qu'une section
permet.

```php
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Questions;

$question = $questions->ask('member-7', 'course-12', 'How do I read a stack trace?', $body);
$answer = $answers->answer($question->id(), 'member-3', $text);
$answers->accept($answer->id(), 'member-7');
```

Les membres sont des identifiants stables, jamais des adresses courriel. Un titre compte de 10 à 150 caractères sur une
seule ligne ; un corps compte de 1 à 30 000 caractères, sauts de ligne et tabulations permis, dans le format que
l'application affiche — le bundle le garde comme du texte et ne l'affiche jamais.

## Qui fait quoi

| Action | Qui |
|---|---|
| Poser une question, répondre, voter | Tout membre que la politique permet dans la section |
| Réviser une question ou une réponse | Son auteur, ou un modérateur |
| Supprimer une question | Son auteur tant qu'elle n'a pas de réponse, ou un modérateur |
| Supprimer une réponse | Son auteur tant qu'elle n'est pas acceptée, ou un modérateur |
| Accepter une réponse, ou retirer l'acceptation | L'auteur de la question, ou un modérateur à sa place |
| Fermer ou rouvrir une question | Un modérateur |

Une action refusée lance `ActionNotAllowed` avec la raison ; chaque exception du paquet implémente
`QaExceptionInterface`.

## Les réponses

Une question ouverte reçoit des réponses ; une question fermée lance `AnswerRefused`. Un membre répond une seule fois à
une question et révise ensuite cette réponse, sauf si `one_answer_per_member` est faux. Une question reçoit au plus
1 000 réponses. Chaque réponse recompte les réponses de sa question et est sa dernière activité, que le tri Active et
la clé Hot lisent.

## Les blocages

Quand `user_blocks` nomme le service de `phil/user-blocks`, un blocage entre deux membres, qui que ce soit qui l'ait
pris, refuse que l'un réponde aux questions de l'autre ou vote pour ses messages : `ActionNotAllowed`, dont le message
ne nomme pas le blocage. Réviser une réponse, l'accepter et reprendre un vote restent possibles, et une mise en ignoré
ou une sourdine ne refuse rien. Les deux lisent toujours la page ; l'application cache ce qu'un membre bloque ou ignore
quand elle l'affiche.

## La réponse acceptée

L'auteur de la question accepte une réponse ; en accepter une autre remplace la première, et accepter de nouveau la
même ne change rien. Un modérateur peut accepter à la place de l'auteur, et l'acceptation nomme alors le modérateur. La
question garde la réponse acceptée et qui l'a acceptée ; la page montre cette réponse d'abord. Seul un modérateur
supprime une réponse acceptée, ce qui laisse la question sans réponse acceptée.

## La fermeture et les doublons

Un modérateur ferme une question avec un motif — `duplicate`, `off_topic`, `needs_details` ou `opinion_based` — et la
rouvre plus tard. Un doublon nomme la question qu'il répète, de la même section ; quand cette question est elle-même un
doublon fermé, le doublon pointe plutôt vers sa question canonique, de sorte qu'une chaîne de doublons ne se forme
jamais. Une question n'est jamais le doublon d'elle-même, ni d'une question qui en est le doublon. `CloseRefused` dit
pourquoi une fermeture est refusée.

## Les pages

`QaPages` lit, et ne change rien.

```php
use Phil\QaBundle\Domain\Enum\AnswerSort;
use Phil\QaBundle\Domain\Enum\QuestionSort;

$list = $pages->questions('course-12', QuestionSort::Hot, limit: 30, offset: 0);
$page = $pages->page($questionId, AnswerSort::Votes);
$voted = $pages->votedBy('member-9', $page);   // the identifiers of the posts member-9 voted for
```

| `QuestionSort` | Ordre |
|---|---|
| `Newest` | La plus récente d'abord |
| `Active` | La dernière réponse, ou la publication quand il n'y en a pas, d'abord |
| `Unanswered` | Seulement les questions sans réponse, la plus récente d'abord |
| `Top` | Le plus de votes d'abord |
| `Hot` | La clé Hot stockée de `phil/ranking` d'abord |

Chaque ordre se replie sur la plus récente, puis sur l'identifiant, de sorte qu'une page ne se brouille jamais entre
deux lectures. Une liste retourne de 1 à 200 questions.

La page d'une question contient la question, sa réponse acceptée à part, et les autres réponses par votes — le tri Best
de `phil/ranking`, de sorte que quelques votes comptent moins que beaucoup, les égalités départagées par la plus
récente — ou les plus récentes ou les plus anciennes d'abord.

## Les données structurées

`QaPageJsonLd::of()` donne le `QAPage` de schema.org d'une page, pour les moteurs de recherche : la question, ses
comptes de réponses et de votes, la réponse acceptée, et jusqu'à 20 autres réponses comme réponses suggérées.
L'application nomme les auteurs et donne l'adresse de la page, sans fragment ; l'adresse de chaque réponse est cette
page avec `#answer-<id>`. `QaPageJsonLd::encode()` échappe `<`, `>`, `&` et les guillemets, de sorte qu'aucun message
ne ferme l'élément `<script>`.

```twig
<script type="application/ld+json">{{ qa_json_ld|raw }}</script>
```

```php
$json = QaPageJsonLd::encode(QaPageJsonLd::of($page, $names->of(...), $url));
```

## La politique

`QaPolicyInterface` décide, pour chaque section, qui pose des questions, répond et vote, et qui modère :

```php
use Phil\QaBundle\Application\Contract\QaPolicyInterface;
use Phil\QaBundle\Domain\Enum\QaAction;

final readonly class CoursePolicy implements QaPolicyInterface
{
    public function refusal(QaAction $action, string $member, string $section): ?string
    {
        return $this->enrolments->isEnrolled($member, $section) ? null : 'Only the learners of the course take part.';
    }

    public function moderates(string $member, string $section): bool
    {
        return $this->enrolments->teaches($member, $section);
    }
}
```

## Les événements

Chaque changement envoie un événement PSR-14 qui ne porte que des identifiants : `QuestionAsked`, `QuestionClosed`
(avec le motif et la question canonique), `QuestionReopened`, `QuestionDeleted`, `AnswerPosted`, `AnswerDeleted`,
`AnswerAccepted`, `AnswerUnaccepted` et `AcceptanceReminderDue`. Un écouteur lit le reste dans les services, pour une
notification ou un index de recherche.

## Les tâches planifiées

`QaMaintenance` fait des lots bornés, de 1 à 1 000 lignes, pour le planificateur de l'application :

- `refreshKeys()` recalcule les clés Hot stockées avant qu'elles tombent à zéro, les plus anciennement calculées
  d'abord. Une clé décroît avec le temps ; une question au-delà de l'horizon de `phil/ranking` garde une clé à zéro et
  n'est plus lue.
- `remindAcceptance()` marque les questions répondues sans réponse acceptée dont le délai `reminder_days` est écoulé,
  envoie `AcceptanceReminderDue` pour chacune, et retourne leurs identifiants. Une question est rappelée une seule fois
  au plus, et jamais quand `reminder_days` est nul.

```php
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsPeriodicTask(frequency: '10 minutes')]
final readonly class RefreshQaKeys
{
    public function __invoke(): void
    {
        $this->maintenance->refreshKeys();
    }
}
```

## Oublier un compte

`QaMaintenance::forgetMember()` retire les votes d'un membre effacé, en reprenant ce que chacun a donné et en recomptant
les messages, puis confie ses questions et ses réponses — ainsi que les acceptations et les fermetures qu'il a faites —
au membre `stand_in`. Les messages restent, de sorte que les réponses des autres gardent leur question ; l'application
efface par les services le texte qu'elle juge personnel. Elle retourne les votes retirés et les messages confiés au
remplaçant.

## Données personnelles

Avec phil/privacy-bundle 0.6.4 ou plus récent, `QaPrivacy` participe aux demandes d'un membre en tant que module `qa`,
sans rien à configurer. La personne concernée est l'identifiant du membre, comparé octet par octet : `ann` n'est pas
`Ann`.

L'export donne ses questions, ses réponses et ses votes. L'effacement est `QaMaintenance::forgetMember()`, décrit plus
haut : les votes sont retirés, et les messages sont confiés au membre `stand_in`. Le texte des messages reste : une
application qui le juge personnel le modifie ou le supprime avant de demander l'effacement, pendant que les messages
nomment encore leur auteur.
