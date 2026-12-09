<!-- phil-dev source-sha256=03b325638ed9a5fd01de92cfb57cd71e21634ae103429e843f9ff3ded58ad40f -->
# Déroulement

Une version passe du brouillon à la relecture puis à la validation, et cède la place à la version validée suivante du
même contenu, du même niveau et de la même langue. Une version retirée ou remplacée est gardée, jamais effacée.

| Statut | Atteint par | Ensuite |
|---|---|---|
| `Status::Draft` | `draft()`, `revise()`, un refus | `revise()`, `submit()`, `withdraw()` |
| `Status::InReview` | `submit()` | `review()`, `revise()`, `withdraw()` |
| `Status::Validated` | La dernière approbation qu'il lui faut | `withdraw()` ; remplacée par la version validée suivante |
| `Status::Superseded` | La version validée suivante du même contenu, du même niveau et de la même langue | Rien |
| `Status::Withdrawn` | `withdraw()` | Rien |

## Rédiger

```php
$version = $easyRead->draft(
    'ana',                              // the author, a member of the application
    new ContentRef('notice', '7'),      // the content item
    EasyRead::fingerprint($source),     // the state of the source it is written from
    Level::PlainLanguage,
    'fr-CA',
    new Audience('Tenants of the city', ['Legal terms', 'Long sentences']),
    $text,
);
```

Le texte est de l'UTF-8 de 1 à 100 000 caractères, ses fins de ligne ramenées à `\n`, sans caractère de contrôle autre
que les fins de ligne et les tabulations. L'empreinte est n'importe quel numéro de révision de l'application, ou
`EasyRead::fingerprint()` du texte source.

`revise()` remplace le texte d'un brouillon ou d'une version en relecture, qui revient au brouillon : ses relectures et
ses justifications sont effacées, puisqu'elles parlaient de l'ancien texte. Le membre qui la révise est gardé comme son
réviseur de texte.

## Vérifier et soumettre

`check()` donne le rapport du texte de la version. `submit()` envoie un brouillon en relecture une fois que chaque
règle qui trouve encore quelque chose porte une justification :

```php
$easyRead->submit($version->id, [
    'capitals' => 'The name of the program is kept as the law writes it.',
]);
```

Une règle qui trouve encore quelque chose sans justification refuse la soumission avec `ChecksNotPassed`, dont `rules`
les nomme. Les justifications des règles qui ne trouvent rien sont écartées ; une qui ne nomme aucune règle du
vérificateur est refusée.

## Relire

```php
$easyRead->review('editor-1', $version->id, ReviewerRole::Editor, true, 'Clear and faithful to the source.');
$easyRead->review('reader-1', $version->id, ReviewerRole::Panel, false, 'I do not know the word "lease".');
```

- Une **approbation** compte pour la validation. Une version en langage clair est validée par l'approbation d'un
  réviseur ; une version en facile à lire, par celle d'un réviseur et par autant d'approbations dans le rôle de groupe
  de lecteurs que le service en demande, une par défaut.
- Un **refus** dit quoi changer, et renvoie la version au brouillon ; ses relectures restent pour que son auteur les
  lise.
- Une deuxième relecture du même membre dans la même ronde remplace la première.
- **L'auteur et le réviseur** du texte ne le relisent jamais : `NotAllowed`.
- L'application dit quel rôle tient une personne. La bibliothèque ne décide pas qui fait partie d'un groupe de
  lecteurs : les règles du facile à lire demandent que ce soient des personnes à qui le texte s'adresse.

À la validation, la version validée du même contenu, du même niveau et de la même langue est remplacée, et
`VersionValidated` nomme les deux.

## Un texte rédigé par un outil

Un outil, comme un modèle de langage, peut rédiger le texte. `draft()` et `revise()` prennent alors la référence de sa
déclaration, telle que la garde phil/creation-disclosure ; `Version::isAssisted()` le dit. Les règles et les relectures
sont les mêmes : l'outil aide, des personnes valident.

## Montrer la version à côté de sa source

```php
$version = $easyRead->current($notice, Level::PlainLanguage, 'fr-CA', EasyRead::fingerprint($source));
```

`current()` donne la version validée. Avec l'empreinte de la source telle qu'elle est, une version écrite à partir d'un
état plus ancien n'est pas donnée : la source a changé, et une nouvelle version se rédige. `Version::isWrittenFrom()`
dit la même chose de n'importe quelle version.

## Retirer

`withdraw()` ferme une version qui ne l'est pas encore, avec le membre et une raison ; elle est gardée, et
`VersionWithdrawn` est envoyé.

## Les données d'un membre

- `exportOf()` donne les versions qu'un membre a écrites, révisées, relues dans leur ronde en cours ou retirées.
- `forgetMember()` retire son nom des versions et des relectures ; les versions restent.
- `forgetContent()` supprime toutes les versions d'un contenu qui est supprimé.

Les événements portent des identifiants seulement : la version, la clé du contenu, le niveau et la langue.
