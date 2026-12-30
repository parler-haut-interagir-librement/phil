# Questions and answers

A question belongs to a **section**: a course, a group, a category, whatever the application names by an identifier of
letters, digits, `.`, `_`, `:`, `/` or `-`. The bundle keeps the questions of every section in the same tables and
never reads anything else of a section: the policy decides what a section allows.

```php
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Questions;

$question = $questions->ask('member-7', 'course-12', 'How do I read a stack trace?', $body);
$answer = $answers->answer($question->id(), 'member-3', $text);
$answers->accept($answer->id(), 'member-7');
```

Members are stable identifiers, never email addresses. A title is 10 to 150 characters on one line; a body is 1 to
30,000 characters, line breaks and tabs allowed, in the format the application renders — the bundle stores it as text
and never renders it.

## Who does what

| Action | Who |
|---|---|
| Ask, answer, vote | Any member the policy allows in the section |
| Revise a question or an answer | Its author, or a moderator |
| Delete a question | Its author while it has no answer, or a moderator |
| Delete an answer | Its author while it is not accepted, or a moderator |
| Accept an answer, or withdraw the acceptance | The author of the question, or a moderator in their stead |
| Close or reopen a question | A moderator |

An action refused throws `ActionNotAllowed` with the reason; every exception of the package implements
`QaExceptionInterface`.

## Answers

An open question takes answers; a closed one throws `AnswerRefused`. A member answers a question once and revises
that answer afterwards, unless `one_answer_per_member` is false. A question takes at most 1,000 answers. Each answer
counts again the answers of its question and is its latest activity, which the Active sort and the Hot key read.

## Blocks

With `user_blocks` naming the service of `phil/user-blocks`, a block between two members, whoever took it, refuses that
one answer the questions of the other or vote for their posts: `ActionNotAllowed`, whose message does not name the
block. Revising an answer, accepting it and taking a vote back stay possible, and an ignore or a mute refuses nothing.
Both still read the page; the application hides what a member blocks or ignores when it renders it.

## The accepted answer

The author of the question accepts one answer; accepting another replaces it, and accepting the same one again changes
nothing. A moderator may accept in the author's stead, and the acceptance then names the moderator. The question keeps
the accepted answer and who accepted it; the page shows that answer first. An accepted answer is deleted only by a
moderator, which leaves the question without an accepted answer.

## Closing and duplicates

A moderator closes a question with a reason — `duplicate`, `off_topic`, `needs_details` or `opinion_based` — and
reopens it later. A duplicate names the question it repeats, of the same section; when that question is itself a
closed duplicate, the closed one points to its canonical question instead, so that a chain of duplicates never forms.
A question never duplicates itself, nor a question that duplicates it. `CloseRefused` says why a closing is refused.

## The pages

`QaPages` reads, and changes nothing.

```php
use Phil\QaBundle\Domain\Enum\AnswerSort;
use Phil\QaBundle\Domain\Enum\QuestionSort;

$list = $pages->questions('course-12', QuestionSort::Hot, limit: 30, offset: 0);
$page = $pages->page($questionId, AnswerSort::Votes);
$voted = $pages->votedBy('member-9', $page);   // the identifiers of the posts member-9 voted for
```

| `QuestionSort` | Order |
|---|---|
| `Newest` | The newest first |
| `Active` | The latest answer, or the publication when there is none, first |
| `Unanswered` | Only the questions without an answer, the newest first |
| `Top` | The most votes first |
| `Hot` | The stored Hot key of `phil/ranking` first |

Every order falls back to the newest, then to the identifier, so that a page never shuffles between two reads. A
listing returns 1 to 200 questions.

The page of a question holds the question, its accepted answer apart, and the other answers by votes — the Best sort of
`phil/ranking`, so that a few votes count less than many, ties to the newest — or the newest or the oldest first.

## Structured data

`QaPageJsonLd::of()` gives the schema.org `QAPage` of a page, for search engines: the question, its answer and vote
counts, the accepted answer, and up to 20 other answers as suggested answers. The application names the authors and
gives the address of the page, without a fragment; each answer's address is that page with `#answer-<id>`.
`QaPageJsonLd::encode()` escapes `<`, `>`, `&` and the quotes, so that no post closes the `<script>` element.

```twig
<script type="application/ld+json">{{ qa_json_ld|raw }}</script>
```

```php
$json = QaPageJsonLd::encode(QaPageJsonLd::of($page, $names->of(...), $url));
```

## The policy

`QaPolicyInterface` decides, for each section, who asks, answers and votes, and who moderates:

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

## Events

Each change dispatches a PSR-14 event that carries identifiers only: `QuestionAsked`, `QuestionClosed` (with the reason
and the canonical question), `QuestionReopened`, `QuestionDeleted`, `AnswerPosted`, `AnswerDeleted`, `AnswerAccepted`,
`AnswerUnaccepted` and `AcceptanceReminderDue`. A listener reads the rest from the services, for a notification or a
search index.

## The scheduled work

`QaMaintenance` does bounded batches, from 1 to 1,000 rows, for the application's scheduler:

- `refreshKeys()` computes again the Hot keys stored before they settle to zero, the oldest computed first. A key decays
  with time; a question past the horizon of `phil/ranking` keeps a zero key and is no longer read.
- `remindAcceptance()` marks the answered questions without an accepted answer whose `reminder_days` passed, dispatches
  `AcceptanceReminderDue` for each, and returns their identifiers. A question is reminded once at most, and never when
  `reminder_days` is null.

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

## Forgetting an account

`QaMaintenance::forgetMember()` removes the votes of an erased member, withdrawing what each gave and counting the posts
again, then gives their questions and answers — and the acceptances and closings they made — to the `stand_in` member.
The posts stay, so that the answers of the others keep their question; the application erases the text it considers
personal through the services. It returns the votes removed and the posts given to the stand-in.

## Personal data

With phil/privacy-bundle 0.6.4 or later, `QaPrivacy` takes part in a member's requests as the module `qa`; there is
nothing to configure. The data subject is the identifier of the member, compared byte by byte: `ann` is not `Ann`.

The export gives their questions, their answers and their votes. The erasure is `QaMaintenance::forgetMember()`,
described above: the votes go, and the posts are given to the `stand_in` member. The text of the posts stays: an
application that considers it personal edits or deletes it before it asks for the erasure, while the posts still name
their author.
