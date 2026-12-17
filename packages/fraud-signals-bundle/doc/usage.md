# Usage

## Assessing a submission

The `Phil\FraudSignals\FraudAssessor` service reads a submission with every signal and returns an assessment: the
decision, the decision full enforcement would give, the scores and the findings, each with its stable reason code and
an English sentence. Build the submission when the order is placed or the sign-up sent, from the facts the application
has; a missing fact makes its signals find nothing.

```php
use Phil\FraudSignals\{Decision, FraudAssessor, Submission};

final readonly class PlaceOrder
{
    public function __construct(private FraudAssessor $fraud) {}

    public function __invoke(Order $order, Request $request): void
    {
        $assessment = $this->fraud->assess(Submission::order(
            email: $order->email(),
            ip: $request->getClientIp(),
            billingCountry: $order->billingCountry(),
            shippingCountry: $order->shippingCountry(),
            cardCountry: $order->cardCountry(),
            shippingAddress: $order->shippingAddress(),
            paymentFingerprint: $order->paymentFingerprint(),
            cardAttempts: $order->cardAttempts(),
        ));

        match ($assessment->decision) {
            Decision::Accept => $order->confirm(),
            Decision::Review => $order->confirmAndFlag($assessment->reasons()),
            Decision::Hold => $order->holdForReview($assessment->reasons()),
        };
    }
}
```

The assessment holds no fact of the submission: its reasons and scores may be stored beside the order for the person
who reviews it. Each call counts the submission in the velocity signals: assess an order once, when it is placed.

## Observing first

`policy.observe` is `true` until the application sets it, and the recipe writes it too: nothing is held or reviewed
before the application has set its scores. The signals run, count and report, the decision stays `accept`, and a warning
on the `fraud_signals` channel names the signals and the decision they would give, never a fact of the submission. Read
the warnings and the assessments for a while, adjust the weights and the scores, then set `observe` to `false`. To try
one new signal or one new list once the others decide, name it in `policy.observing`.

## The lists

The bundle distributes no list. The application chooses each one, under its licence, and gives its address:

```yaml
phil_fraud_signals:
    signals:
        ip_lists:
            tor: { url: 'https://lists.example/tor-exit-nodes.txt', weight: 10 }
```

`bin/console phil:fraud-signals:fetch-lists` downloads every list that has an address, checks it as the signal will
read it — at most 4 MiB, one address, network or domain per line —, then replaces its file whole: a worker reads the
old list or the new one, never half of one. A list that fails keeps its previous file, the others are still downloaded,
and the command ends in failure. Name signals to download only theirs: `phil:fraud-signals:fetch-lists ip.tor`.
Schedule the command as often as the lists change, with cron or Symfony Scheduler.

A list without an address is a file the application writes itself. Until its file exists, a list reads as empty, with
a warning; a file that is not a list is refused, as the library refuses it. A list is read again when its file
changes, at the next submission, without restarting the workers: the bundle compares the modification time, the size
and the inode of the file, and keeps each version it analyses in `cache.system`, so that a list is analysed once per
version for every worker and request.

An IP address on such a list is often a person protecting their privacy: keep the weight of these signals low, and let
them add to other signals rather than hold anyone on their own.
