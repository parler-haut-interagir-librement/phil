# The algorithm

The package implements FSRS-6, the sixth version of the Free Spaced Repetition Scheduler, from its published
description. `Fsrs` holds the formulas; `Scheduler` calls them. Both are pure functions of the weights.

## The memory model

A card that has been reviewed has two figures:

- its **stability** S, in days: the time after which the probability of recall falls to 90 %. It runs from 0.001 to
  36,500 days;
- its **difficulty** D, from 1 to 10: how hard the card is for this learner. A higher difficulty makes stability grow
  more slowly.

The probability of recall, or **retrievability**, after `t` days is

```text
R(t, S) = (1 + factor · t / S) ^ decay
decay   = −w20
factor  = 0.9 ^ (1 / decay) − 1
```

`factor` is chosen so that R(S, S) = 90 %. The interval at which recall falls to the desired retention `r` is

```text
I(r, S) = S / factor · (r ^ (1 / decay) − 1)
```

so that, at a retention of 90 %, the interval is the stability itself.

## The four answers

| Rating | Value | Meaning |
|---|---|---|
| `Again` | 1 | Forgotten |
| `Hard` | 2 | Recalled with serious difficulty |
| `Good` | 3 | Recalled |
| `Easy` | 4 | Recalled without effort |

`G` below is the value of the rating.

## The first review

```text
S0(G) = w[G − 1]                         (w0 to w3)
D0(G) = w4 − e^(w5 · (G − 1)) + 1        clamped from 1 to 10
```

## A later review

The difficulty moves with the answer, damped as it nears 10, then reverts slightly toward the initial difficulty of an
easy first answer:

```text
D′  = D − w6 · (G − 3) · (10 − D) / 9
D″  = w7 · D0(Easy) + (1 − w7) · D′      clamped from 1 to 10
```

The stability uses the difficulty **before** the review and the probability of recall R at the moment of the review:

- **after a recall** (Hard, Good or Easy):

  ```text
  S′ = S · (1 + e^w8 · (11 − D) · S^−w9 · (e^(w10 · (1 − R)) − 1) · hard · easy)
  ```

  with `hard = w15` for Hard and `easy = w16` for Easy, 1 otherwise. A review at the moment of the last one (R = 1)
  leaves the stability; a card nearly forgotten gains the most.

- **after a lapse** (Again):

  ```text
  S′ = min(w11 · D^−w12 · ((S + 1)^w13 − 1) · e^(w14 · (1 − R)),  S / e^(w17 · w18))
  ```

- **on the day of the previous review** (same-day review, when `enableShortTerm` is on):

  ```text
  S′ = S · e^(w17 · (G − 3 + w18)) · S^−w19        never below S for Good or Easy
  ```

Every stability is kept from 0.001 to 36,500 days.

## The weights

`Parameters::DEFAULT_WEIGHTS` holds the published FSRS-6 defaults. They fit a learner nobody has data on; an optimiser
trained on a learner's review logs — FSRS publishes one — gives weights closer to that learner. The package checks that
each weight lies within `Parameters::WEIGHT_BOUNDS`, the range in which every formula stays finite:

| Weights | Bounds |
|---|---|
| w0 to w3 | 0.001 to 100 |
| w4 | 1 to 10 |
| w5, w6 | 0.001 to 4 |
| w7 | 0.001 to 0.75 |
| w8 | 0 to 4.5 |
| w9 | 0 to 0.8 |
| w10 | 0.001 to 3.5 |
| w11 | 0.001 to 5 |
| w12 | 0.001 to 0.25 |
| w13 | 0.001 to 0.9 |
| w14 | 0 to 4 |
| w15 | 0 to 1 |
| w16 | 1 to 6 |
| w17, w18 | 0 to 2 |
| w19 | 0 to 0.8 |
| w20 | 0.1 to 0.8 |

A nineteen-weight FSRS-5 vector is accepted and read with w19 = 0 and w20 = 0.5: the FSRS-5 forgetting curve, under
the FSRS-6 rules for same-day reviews and lapses.

## Days

The scheduler counts whole days of 86,400 seconds since the last review, as the weights were trained: 47 hours count
as one day, 23 hours as none, whatever the time zone. `Scheduler::retrievability()`, for display and for the queue,
uses fractional days instead.
