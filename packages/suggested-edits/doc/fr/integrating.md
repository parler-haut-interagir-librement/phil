<!-- phil-dev source-sha256=4ac54768274228358f9c5d43d435c16ae8ecfa67ac8387b6bff185077cab606e -->
# Intégrer

## Enregistrer la révision

La librairie décide ; l'application écrit. Une acceptation donne le texte que devient le contenu et le coauteur, et
l'application enregistre la révision. Lisez le texte actuel, acceptez et enregistrez la révision **sous le même verrou
ou dans la même transaction**, pour que personne ne modifie le contenu entre la relecture et la révision :

```php
$connection->transactional(function () use ($edits, $answers, $id, $reviewer): void {
    $answer = $answers->lockForUpdate($id);
    $acceptance = $edits->accept($suggestionId, $reviewer, $answer->body());
    $answers->saveRevision($answer, $acceptance->text, author: $reviewer, coauthor: $acceptance->coauthor());
});
```

Pour un bloc UJO, passez le texte du bloc et réécrivez le texte fusionné dans ce bloc. Quand le magasin et le contenu
vivent dans la même base de données, une transaction tient à la fois la décision et la révision.

## Un schéma conseillé

La librairie ne livre que le magasin en mémoire. Un magasin sur une base de données implémente
`Contract\SuggestionStoreInterface` ; une table suffit :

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

`pending($limit, $after)` lit `WHERE status = 'pending' AND id > :after ORDER BY id LIMIT :limit` : une page coûte
autant où qu'elle commence.

`decide($decided)` écrit la décision par `UPDATE suggested_edit SET … WHERE id = :id AND status = 'pending'` et dit si
une ligne a changé. Deux personnes qui relisent et décident la même suggestion en même temps, ou une personne qui relit
et l'auteur qui la retire, ne gagnent jamais toutes les deux : la seconde apprend que la suggestion n'attend plus, son
événement n'est jamais envoyé, et le texte fusionné d'une seconde acceptation n'est jamais écrit.

## Réputation

La librairie ne dépend pas de `phil/reputation` : un écouteur de quatre lignes accorde à l'auteur le genre
`edit_approved` de ses règles par défaut quand une personne qui relit accepte :

```php
public function __invoke(SuggestionAccepted $event): void
{
    if (null !== $event->author) {
        $this->reputation->recognize('edit_approved', $event->reviewer, $event->author, 'suggested-edit:'.$event->id);
    }
}
```

## Événements

Chaque événement est réparti une fois le changement enregistré par le magasin, et ne porte que des identifiants : un
écouteur qui a besoin des textes lit la suggestion dans le magasin. `SuggestionSubmitted` prévient les personnes qui
relisent le sujet, `SuggestionRejected` et `SuggestionAccepted` l'auteur.
