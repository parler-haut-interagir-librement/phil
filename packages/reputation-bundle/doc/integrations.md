# Integrations

## Trust levels

With phil/trust-levels-bundle, the reputation joins the activity your source measures, as the metric `reputation`: a
level asks for `at_least: {reputation: 200}` next to counts of acts. The reputation alone opens no right.

```yaml
phil_trust_levels:
    evaluation:
        activity_source: App\Trust\ActivitySource
```

A member your source does not measure stays unmeasured. When the points of a member move, their level is evaluated, by
the message `EvaluateMember` when the application has a bus. A failure is logged and the recognition stays.

## Moderation

A peer whose recognitions of one member reach the threshold in a day sees them annulled. Name the target type under
which your application registered its members as a `ModerationTarget`, and the peer enters the queue of
phil/moderation-bundle:

```yaml
phil_reputation:
    moderation:
        target_type: member
        reason: other
```

The report is filed under the source `watched_words`, the one the moderation reads as an automated detection. It names
the peer and not the member they recognized, whom the page of the serial votes shows. Nothing is sanctioned without a
person.

## Questions and answers

phil/qa-bundle gives reputation for the votes and the accepted answers once it knows the service:

```yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
```

The bundle then runs those recognitions under its lock and in one transaction, and their events leave after the commit,
as with `Recognitions`. An implementation of `RecognitionsInterface` of your own is left as it is: call `Recognitions`
in it.
