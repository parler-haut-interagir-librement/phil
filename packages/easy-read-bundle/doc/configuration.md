# Configuration

The bundle's configuration lives under `phil_easy_read`. Every option has a default; this example sets each one:

```yaml
# config/packages/phil_easy_read.yaml
phil_easy_read:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_easy_read_
    panel_approvals: 3
    locales: [fr, fr-CA, en]
    rules:
        sentence_length: { enabled: true, plain_language: 20, easy_read: 12 }
        paragraph_length: { enabled: true, plain_language: 6, easy_read: 5 }
        long_words: false
        passive_voice: true
        capitals: true
        numbers_as_words: true
        special_characters: true
        custom: [App\EasyRead\HouseStyle]
    twig:
        logo: /images/easy-to-read.svg
    privacy:
        enabled: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the versions are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `table_prefix` | `phil_easy_read_` | The prefix of the tables `<prefix>version` and `<prefix>review`: a lowercase letter, then up to 39 lowercase letters, digits or `_`. |
| `panel_approvals` | `1` | The approvals of readers an easy-read version needs beside an editor's, 1 to 20. |
| `locales` | `[fr, en]` | The locales the draft form offers, BCP 47 tags such as `fr` or `fr-CA`. |
| `rules.sentence_length` | `plain_language: 25`, `easy_read: 15` | The longest sentence in words, in plain language and in easy read; `false` leaves the rule out. |
| `rules.paragraph_length` | `plain_language: 6`, `easy_read: 5` | The longest paragraph in sentences or lines; `false` leaves the rule out. |
| `rules.long_words` | `plain_language: 15`, `easy_read: 12` | The longest run of letters in a word; `false` leaves the rule out. |
| `rules.passive_voice` | `false` | Runs the passive voice, left out by default: its heuristic also finds the French verbs of motion that take "être", such as "il est parti". |
| `rules.capitals` | `true` | Runs the words in capitals. |
| `rules.numbers_as_words` | `true` | Runs the numbers written in words, in easy read. |
| `rules.special_characters` | `true` | Runs the special characters, in easy read. |
| `rules.custom` | `[]` | The services, each a `RuleInterface` of `phil/easy-read`, of the rules of the house style, run after the others. |
| `twig.logo` | `null` | The address of the easy-to-read logo, shown on the easy-read versions validated by their readers; none when null. |
| `privacy.enabled` | `true` | Answers the export and the erasure of `phil/privacy-bundle`, when installed. |

The rules run in the order of the table, then the custom ones. A wrong value, such as a limit of zero or a locale that
is not a BCP 47 tag, stops the build of the container.

## The easy-to-read logo

The logo belongs to Inclusion Europe, which lets it be used on texts that follow its rules and that readers checked.
The bundle ships no image: set `twig.logo` once the application holds the right to use it. The template shows it only
on a validated easy-read version that readers approved; a plain-language version never carries it.
