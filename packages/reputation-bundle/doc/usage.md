# Usage

## Recognizing

`Recognitions` makes every change:

```php
public function helpful(Answer $answer, Recognitions $recognitions): Response
{
    $this->denyAccessUnlessGranted('ANSWER_VIEW', $answer);
    $recognitions->recognize('helpful', $this->getUser()->getUserIdentifier(), $answer->authorId(), 'answer:'.$answer->id());

    return $this->redirectToRoute('app_answer', ['id' => $answer->id()]);
}
```

Take the author from your own data, never from the request, and check that the peer may see the contribution: the bundle
knows neither. A recognition of oneself throws `SelfRecognitionRefused`.

| Method | What it does |
|---|---|
| `recognize()` | Records a recognition, once per peer, kind and contribution. |
| `retract()` | Withdraws it, with exactly what it gave. |
| `markNotHelpful()`, `withdrawNotHelpful()` | A private signal to the author, worth no points. |
| `correct()` | Corrects the points by hand, with a reason of 500 characters at most the member reads. Check the right first. Give it the key of your form as `once`, and a double click corrects once. |
| `forget()` | Forgets a member, and what they gave others. |

Call it outside a transaction of your own, or after its commit: inside, the lock is released and the events leave before
your transaction commits. The library's `Reputation` is also a service, for reading; its changes run without the lock.

## Reading

`Standings::of($member)` gives the points from the cache, `Histories::of($member, $reader)` the history as that reader
may see it. Show a member's points to others only if that member chose it.

## The pages

| Route | Who | What |
|---|---|---|
| `phil_reputation_history` | The signed-in member | Their points, the rules, their history and the "not helpful" signals. |
| `phil_reputation_member` | The moderators | A member's points and history, and the form that corrects them. |
| `phil_reputation_serial_votes` | The moderators | The latest 100 serial votes annulled. |

The page of a member opens for any identifier the library accepts, since the bundle does not know your members: it then
shows the starting points.

The voter answers two attributes: `PHIL_REPUTATION_REVIEW`, and `PHIL_REPUTATION_CORRECT` on a member's identifier. Both
ask for the role `pages.moderator_role`, and nobody corrects their own points. A history never names the peers.

## Personal data

The table keeps who recognized whom. With phil/privacy-bundle, the export gives a member what they received and what
they gave, without naming anyone else. The erasure deletes both: the points of those they had recognized fall by as
much. The corrections they made as a moderator stay, and name `[erased]`. Block the account first: a recognition it
gives at the very instant of its erasure may outlive it.

When a contribution is deleted, its recognitions stay in the ledger, hidden from the history.
