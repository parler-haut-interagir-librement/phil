<!-- phil-dev source-sha256=74e3196c868aa75cce96a16b216cfe9436c38f763bd695ab2b90c556866b4059 -->
# Écrire les crédits

`Credits` ne change jamais : chaque méthode rend de nouveaux crédits. Ce qui enfreint une règle lance `InvalidCredits`,
dont le `path` nomme l'endroit quand les crédits sont lus de leur forme rangée.

## Contributeurs

```php
use Phil\Credits\Contributor;

$ann = Contributor::person('Ann Writer', sortName: 'Writer, Ann', url: 'https://ann.example/');
$sam = Contributor::person('Sam Essai');
$kim = Contributor::person('Kim Merci');
$studio = Contributor::organization('Studio Boréal');
```

Le nom est celui sous lequel la personne demande d'être créditée, un nom de plume au besoin. Un contributeur
appartient à une œuvre : la bibliothèque n'a pas de profil partagé entre les œuvres. Une adresse est en `http` ou en
`https`, sans nom d'utilisateur ni mot de passe.

La même personne peut être créditée dans plusieurs groupes. Les exports la nomment une fois, avec tous ses rôles : deux
crédits visent le même contributeur quand ils ont le même genre et le même nom, sauf si leurs deux pages diffèrent.

## Rôles

Un rôle est un cas de `Relator`, un code du vocabulaire MARC, ou un rôle nommé avec ses propres mots :

```php
use Phil\Credits\{Credit, LocalizedText, Relator, Role};

$playtester = Role::named(LocalizedText::of(['en' => 'Playtester', 'fr' => 'Tests de jeu']));

Credit::of($ann, [Relator::Author, Relator::Cartographer]);
Credit::of($studio, [Relator::Publisher]);
Credit::of($sam, [$playtester], note: LocalizedText::of(['en' => 'chapters 1 to 3', 'fr' => 'chapitres 1 à 3']));
Credit::of($kim); // thanked, without a role
```

Le deuxième argument de `Role::named()` est le code MARC le plus proche, pour EPUB, qui ne prend que des codes, pour
l'auteur du PDF et pour la propriété de schema.org. Omettez-le quand aucun code n'est juste : aucun vaut mieux qu'un
faux. Les rôles français nomment le travail fait, « Illustration », plutôt que la personne, pour qu'aucun ne porte de
genre : `Relator::Editor` est « Direction éditoriale », et `Relator::EditorialDirector`, au-dessus, « Direction
éditoriale générale ».

Un `LocalizedText` répond dans la langue demandée, sinon dans une forme plus courte de celle-ci, une autre de ses
régions, l'anglais ou la première de ses langues en ordre alphabétique.

## Groupes

```php
use Phil\Credits\{CreditGroup, Credits, LocalizedText, StandardGroup};

$credits = Credits::of()
    ->withGroup(CreditGroup::standard(StandardGroup::Writing, [Credit::of($ann, [Relator::Author])]))
    ->withGroup(CreditGroup::standard(StandardGroup::Playtesting, [Credit::of($sam, [$playtester])], showRoles: false))
    ->withGroup(CreditGroup::of('guild', LocalizedText::of(['en' => 'The guild', 'fr' => 'La guilde']), [Credit::of($kim)]));

$credits = $credits->withGroupOrder(['playtesting', 'writing', 'guild']);
```

Les groupes et les crédits restent dans l'ordre donné. `withGroup()` remplace, à sa place, le groupe qui a le même
identifiant. `showRoles: false` cache le rôle de chaque ligne quand l'intertitre le dit déjà ; les exports l'écrivent
quand même.

## Œuvres utilisées

Une `Attribution` est l'œuvre d'une autre personne : une photo, une police, un texte. Sa mention est ce que son auteur
demande de voir, et suffit pour publier. Ses droits sont à part :

```php
use Phil\Credits\{Attribution, CreativeCommons, License, LocalizedText, Rights};

$credits = $credits
    ->withAttribution(Attribution::of('cover-photo', 'Photo: Léo Trait / Agence Nord'))
    ->withAttribution(Attribution::of(
        'map',
        'Map by Zoé Carte',
        Rights::licensed(License::creativeCommons(CreativeCommons::BySa), 'Zoé Carte', 2024),
        title: 'The Northern Coast',
        url: 'https://maps.example/north',
        changes: LocalizedText::of(['en' => 'cropped and recoloured', 'fr' => 'recadrée et recolorée']),
    ));

$credits->attributionsToConfirm(); // the cover photo
```

Sans droits, une attribution est à confirmer : la page dit que ses conditions de réutilisation ne sont pas précisées, et
`attributionsToConfirm()` la donne à la rédaction.

## Droits

| Fabrique | Sens | Sur la page |
|---|---|---|
| `Rights::toConfirm()` | Personne n'a vérifié ; la valeur par défaut | Conditions de réutilisation non précisées. |
| `Rights::reserved($holder)` | Tous droits réservés | © 2027 Ann Writer. Tous droits réservés. |
| `Rights::licensed($license)` | Sous une licence | Sous licence CC BY-SA 4.0. |
| `Rights::permission($holder)` | Le titulaire a permis cet usage, et aucun au lecteur | Utilisé avec permission. |
| `Rights::publicDomain()` | Aucun droit ne reste, ou on y a renoncé | Domaine public. |

Chacune prend `conditions`, un texte en mots. `License::of('ORC License', $url)` nomme toute autre licence. La
bibliothèque vérifie la forme des droits, pas s'ils sont vrais : elle ne donne aucun avis juridique.

## IA générative

```php
use Phil\CreationDisclosure\{CreationDisclosure, DigitalSourceType, Part};

$credits = $credits->withDisclosure(
    CreationDisclosure::of(Part::Text, Part::Image)->declare(Part::Text, DigitalSourceType::HumanEdits),
);
```

La page dit alors, partie par partie, ce que l'œuvre doit à l'IA générative ; une partie que personne n'a déclarée
s'affiche comme non déclarée. Aucun rôle ne crédite une IA : les personnes qui ont fait l'œuvre sont ses contributeurs.

## Traducteurs

`TranslatorCredits` fait un groupe de ce que `phil/translation-bundle` donne pour un document. Il sépare les personnes qui
ont traduit de celles qui ont révisé :

```php
use Phil\Credits\Translation\TranslatorCredits;

$credits = $credits->withGroup(TranslatorCredits::group($translations->credits('article:42', $language)));
```

`$translations` est le service `Translations` du bundle, et `$language` un `LanguageTag` de `phil/translation-memory`. Le
bundle écarte déjà une personne qui a refusé d'être créditée.

## Beaucoup d'entrées

`withAttribution()` et `withGroup()` revérifient chaque identifiant à chaque appel. À partir de quelques centaines
d'œuvres, construisez d'abord la liste et donnez-la une fois : `Credits::of($rights, $groups, $attributions)`, et
`$group->with(...$credits)` pour les lignes d'un groupe.

## Limites

| Quoi | Au plus |
|---|---|
| Groupes | 100 |
| Crédits | 5 000 dans un groupe, 10 000 en tout |
| Rôles d'un crédit | 20 |
| Œuvres utilisées | 5 000 |
| Un nom, un nom de licence | 200 caractères |
| Un titulaire, un titre | 300 caractères |
| Une mention, un texte traduit | 500 caractères |
| Langues d'un texte | 50 |
| Une adresse | 2 048 octets |

Un texte est une ligne en UTF-8, où il y a quelque chose à lire. Il est gardé dans la forme NFC d'Unicode : « Léo » saisi
sur deux appareils est un seul nom. Les caractères de contrôle et les marques qui renversent le sens du texte autour
d'elles sont refusés.
