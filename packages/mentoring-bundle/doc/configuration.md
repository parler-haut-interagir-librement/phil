# Configuration

The bundle's configuration lives under `phil_mentoring`; each option has a default, so the bundle needs no file:

```yaml
# config/packages/phil_mentoring.yaml
phil_mentoring:
    max_mentees: 5
    max_suggestions: 10
```

| Option | Default | Bounds | What it does |
|---|---|---|---|
| `max_mentees` | `5` | 1 to 100 | The most mentorships a mentor's profile may declare to hold at once; a larger capacity is refused. |
| `max_suggestions` | `10` | 1 to 50 | The most mentors one suggestion returns, whatever limit the caller asks for. |

Other bounds are fixed, so that no request grows without limit: a suggestion reads at most 1,000 open mentors
(`Mentoring::CANDIDATES`), a listing returns at most 100 rows (`Mentoring::MAX_LIST`), a profile declares at most 20
topics and 10 languages, an agreement at most 10 goals of 200 characters, a meeting lasts at most 24 hours and a note
holds at most 10,000 characters.
