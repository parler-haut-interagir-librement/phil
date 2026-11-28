# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Choose the shape of a draw | Pass a `CyclePolicy` to `Drawer::draw()` or `Repairer::withdraw()` |
| Draw from another source of randomness | Pass a `Random\Randomizer` over any engine; keep `Random\Engine\Secure` in production |
| Draw verifiably | Use `DrawSeed` and `Drawer::drawWithSeed()` |
| Try more shuffles before the matching, or look further when joining loops | Pass `shuffleAttempts` and `searchBudget` to `Drawer` |
| Add rules of your own — an age, a distance, a budget | Turn them into `forbid()` or `keepApart()` calls before drawing; the drawer reads rules, not people |
| Store draws and rules | Use `JsonCodec`, or `Draw::pairs()` and `Draw::fromPairs()` for a table |

## What is stable

- The values of `CyclePolicy` (`single`, `prefer-single`, `any`), fit for a database column.
- The JSON shape of version 1 of `JsonCodec`: a later shape takes another version.
- The draw a seed gives, for the same participants, rules and policy: changing it would make revealed seeds unverifiable,
  so it changes only with a major version, said in the CHANGELOG.

## Exceptions

Every exception implements `Exception\SecretSantaException`:

- `Exception\InvalidInput`: an identifier out of bounds, a participant listed twice, fewer than two or more than 1,000
  participants, more rules than allowed, settings out of bounds, a draw that is not one gift per participant;
- `Exception\NoValidDraw`: no draw or no repair satisfies the rules, with the participant to look at when there is
  one;
- `Exception\InvalidEncoding`: a stored draw or set of rules that the codec refuses.
