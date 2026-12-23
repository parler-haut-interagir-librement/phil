# Votes and reputation

## Votes

A member votes for a question or an answer, once, and takes the vote back later:

```php
$votes->vote($postId, 'member-9');     // true; false when member-9 had voted for it already
$votes->unvote($postId, 'member-9');   // true; false when there was no vote
```

There are no votes against: a post nobody finds useful stays low. A member never votes for their own post, which throws
`VoteRefused`, and the policy may refuse a vote in a section, as a [block](questions-and-answers.md#blocks) does between
two members. A vote for a question changes its Hot key; a vote for an answer changes its place on the page.

The count on a post is read again from the votes after each change, rather than added to, so that two votes at the same
instant never lose one.

## Recognitions

A vote and an accepted answer **recognize** the author of the post, through `RecognitionsInterface`:

| Reason | When | Peer | Member |
|---|---|---|---|
| `question_upvoted` | A vote for a question | The voter | The author of the question |
| `answer_upvoted` | A vote for an answer | The voter | The author of the answer |
| `answer_accepted` | An answer accepted | Who accepted it | The author of the answer |

The subject of a recognition is `qa:question:<id>` or `qa:answer:<id>`. A member is never recognized for their own
post — accepting one's own answer recognizes nobody. Taking a vote back, withdrawing or replacing the accepted answer,
deleting a post and forgetting a voter each withdraw exactly what was granted: the same reason, peer, member and
subject.

By default, recognitions go nowhere. With `reputation.service`, they become the reputation of `phil/reputation`: each
reason a kind of its rules, `helpful` for a vote and `accepted` for an accepted answer, under its daily cap, its floor
and its detection of serial voting. A reason set to null in `reputation.kinds` gives no reputation.

```yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
        kinds:
            question_upvoted: ~
            answer_accepted: solved
```

The reputation in turn feeds `phil/trust-levels` as one more metric, so that a level of the ladder may ask for answers
the community found useful. When an account is erased, the application also calls `Reputation::forgetVoter()` and
`forgetMember()`: the ledger of the reputation is its own.
