# Levels and rules

## Two levels

| Level | After | For | Validated by |
|---|---|---|---|
| `Level::PlainLanguage` | ISO 24495-1:2023, CAN-ASC-3.1:2025 | The public at large: readers who find, understand and use the text the first time | An editor |
| `Level::EasyRead` | The European easy-to-read rules of Inclusion Europe | Readers with an intellectual disability or learning difficulties | An editor and readers the text is written for |

The two are kept apart: a plain-language text is not an easy-read one, and only an easy-read version validated by its
readers may carry the easy-to-read logo, as the rules of Inclusion Europe require (`Version::mayCarryEasyReadLogo()`).
A content item may hold one validated version per level and per locale.

## The audience

Every version names its `Audience`: a description of its readers, such as "parents of a new pupil" or "adults learning
French", and 1 to 20 barriers between them and the source, such as "long sentences", "legal terms" or "French is not
their first language". CAN-ASC-3.1 and ISO 24495-1 both start there, before a word is written; the reviewers read the
text against it.

## The rules

The checker runs measurable rules, each pointing at a sentence or a paragraph, in the manner of a prose linter such as
Vale. No single readability score decides: the formulas made for English, such as Flesch, do not hold for French, and
whether readers understand is for them to say. The rules read the language of the version's locale, `fr` of `fr-CA`.

| Rule | Finds | Plain language | Easy read | Languages |
|---|---|---|---|---|
| `sentence-length` | Sentences longer than the limit, in words | 25 | 15 | All |
| `paragraph-length` | Paragraphs longer than the limit, in sentences or lines | 6 | 5 | All |
| `long-words` | Words with a run of letters longer than the limit, each once | 15 | 12 | All |
| `passive-voice`, not a default rule | A form of "être" or "to be" followed by a participle | Yes | Yes | French, English |
| `capitals` | Words in capitals, each once | Acronyms never explained | All of them | All |
| `numbers-as-words` | Numbers written in words, such as "trois" or "three" | No | Yes | French, English |
| `special-characters` | The semicolon, `&`, `%`, `§`, `#`, `*`, the ellipsis and brackets | No | Yes | All |

How the text is read:

- **Paragraphs** are separated by a blank line. **Each line** of a paragraph is read on its own, since an easy-read
  text puts one idea, or one item of a list, per line.
- A **sentence** ends with ".", "!", "?" or "…", a closing quote or bracket allowed after it, before a space. An
  abbreviation such as "M." ends a sentence too, which errs on the side of shorter sentences.
- A **word** is a run of letters and digits with the apostrophes and hyphens inside it: "l'école" and "c'est-à-dire"
  are one word each. A long word is measured by its longest run of letters: "l'administration" counts 14.
- An acronym is **explained** in plain language when the text holds it beside a bracket somewhere, as in "Canada
  Revenue Agency (CRA)" or "CRA (Canada Revenue Agency)". Easy read finds every word in capitals, explained or not.
- The **passive voice** is a heuristic on the shape of words: French verbs of motion that take "être" ("il est parti")
  and adjectives that end like a participle are found too, and a justification keeps them. Common words that only look
  like a participle, such as "ici", "petit", "open" or "often", are left out. The rule stays out of the default rules
  for that reason: an application that wants it adds `Rule\PassiveVoice` to its own list.
- **Numbers in words** leave out "un", "une" and "one", which are also articles and pronouns, and "neuf", which is also
  "new". A part of a compound counts, as in "vingt-deux".

## The report

`Checker::check()` and `EasyRead::check()` give a `Report`:

- `findings`: each `Finding` with its rule, its paragraph and sentence counted from 1 (the sentence 0 for a whole
  paragraph), an excerpt of at most 80 characters, and, for a measuring rule, the measure and the limit it went past;
- `rules()`, the rules that found something, in order; `findingsOf()`, the findings of one rule; `isClean()`;
- `paragraphs`, `sentences`, `words` and `meanSentenceLength()`, measures for the writer, never criteria;
- `truncated`, true when the text gave more than 1 000 findings: the rest are not kept.

## Changing the rules

`Checker` takes the list of rules to run, in order. Pass the default rules with other limits, leave one out, add
`Rule\PassiveVoice`, or add a rule of the house style that implements `Contract\RuleInterface`:

```php
use Phil\EasyRead\Checker;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\Limits;
use Phil\EasyRead\Rule\SentenceLength;

$checker = new Checker([
    new SentenceLength(new Limits(20, 12)),
    new Capitals(),
    $houseStyle,
]);
```

A rule's identifier is 1 to 40 lowercase letters, digits or `-`, unique among the rules of the checker; the findings
carry it, and a justification names it.
