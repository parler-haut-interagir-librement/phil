# Integrating

## Recording the revision

The library decides; the application writes. An acceptance gives the text the content becomes and the co-author, and
the application records the revision. Read the current text, accept, and record the revision **under the same lock or
in the same transaction**, so that nobody edits the content between the review and the revision:

```php
$connection->transactional(function () use ($edits, $answers, $id, $reviewer): void {
    $answer = $answers->lockForUpdate($id);
    $acceptance = $edits->accept($suggestionId, $reviewer, $answer->body());
    $answers->saveRevision($answer, $acceptance->text, author: $reviewer, coauthor: $acceptance->coauthor());
});
```

For a UJO block, pass the block's text and write the merged text back into that block. When the store and the content
live in the same database, one transaction holds both the decision and the revision.

## A suggested schema

The library ships only the in-memory store. A store on a database implements `Contract\SuggestionStoreInterface`; one
table is enough:

```sql
CREATE TABLE suggested_edit (
    id           CHAR(26)     NOT NULL PRIMARY KEY, -- ULID: sorts by creation
    subject      VARCHAR(191) NOT NULL,
    block        VARCHAR(64)  NULL,
    author       VARCHAR(191) NULL,                 -- null once erased
    base         MEDIUMTEXT   NOT NULL,
    proposed     MEDIUMTEXT   NOT NULL,
    tokenizer    VARCHAR(16)  NOT NULL,             -- Tokenizer::value
    summary      VARCHAR(500) NOT NULL,             -- characters, not bytes
    submitted_at DATETIME(6)  NOT NULL,
    status       VARCHAR(16)  NOT NULL,             -- SuggestionStatus::value
    reviewer     VARCHAR(191) NULL,
    decided_at   DATETIME(6)  NULL,
    reason       VARCHAR(500) NULL,
    INDEX suggested_edit_target (status, subject, block),
    INDEX suggested_edit_author (status, author),
    INDEX suggested_edit_reviewer (reviewer)
);
```

`pending($limit, $after)` reads `WHERE status = 'pending' AND id > :after ORDER BY id LIMIT :limit`: a page costs the
same wherever it starts.

`decide($decided)` writes the decision with `UPDATE suggested_edit SET … WHERE id = :id AND status = 'pending'` and
returns whether a row changed. Two reviewers who decide the same suggestion at once, or a reviewer and the author who
withdraws it, never both win: the second is told the suggestion no longer waits, its event is never dispatched, and the
merged text of a second acceptance is never written.

## Reputation

The library does not depend on `phil/reputation`: a listener of four lines grants the kind `edit_approved` of its
default rules to the author when a reviewer accepts:

```php
public function __invoke(SuggestionAccepted $event): void
{
    if (null !== $event->author) {
        $this->reputation->recognize('edit_approved', $event->reviewer, $event->author, 'suggested-edit:'.$event->id);
    }
}
```

## Events

Every event is dispatched after the store saved the change, and carries identifiers only: a listener that needs the
texts reads the suggestion from the store. `SuggestionSubmitted` tells the reviewers of the subject, `SuggestionRejected`
and `SuggestionAccepted` the author.
