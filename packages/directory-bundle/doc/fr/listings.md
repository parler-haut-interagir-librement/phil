<!-- phil-dev source-sha256=da31a3f2182b89a09ae52d4f315a760ea148ff0ca2bb3f77c5bf86e1b9966174 -->
# Fiches

Une fiche est une racine de contenu de `phil/content-bundle`, avec une ligne par version, par étape et par locale. Ses
champs sont les capacités de content-bundle — titre et description de l'extrait, *slug*, corps en Markdown, flux de
travail, référencement — et six capacités du répertoire :

| Capacité | Clé des données | Colonne |
|---|---|---|
| Contact | `contact` : le tableau de `ContactCardArray` | `contact` (`phil_contact`) |
| Adresse | `address` : le tableau de `AddressArray` | `address` (`phil_address`) |
| Position | `location` : `"45.5,-73.6"` | `location_latitude`, `location_longitude` |
| Liens | `related` : des identifiants de fiches par relation, `{"played_at": ["0190…"]}` | `related` (JSON) |
| Ce que son genre ajoute | `fields` : des valeurs par champ ; `categories` : une liste de clés ou d'identifiants ; `openingHours` : le tableau de `OpeningHoursArray` | `fields`, `categories`, `opening_hours` (JSON) |
| Auteur de la version | `editedBy` : l'identifiant de l'utilisateur | `edited_by` |

## Qui peut faire quoi

| Action | Qui | Attribut de *voter* |
|---|---|---|
| Rédiger une fiche | toute personne connectée, qui en devient l'auteur | — |
| La modifier | son auteur, ses rédacteurs, les administrateurs | `phil_directory.edit` |
| Nommer ou retirer des rédacteurs | son auteur, les administrateurs | `phil_directory.editors` |
| Décider qui la trouve | son auteur, les administrateurs | `phil_directory.editors` |
| Dire qu'elle est fermée | son auteur, les administrateurs | `phil_directory.editors` |
| La publier, ou la refuser avec un motif | les administrateurs | `phil_directory.publish` |
| Dire qu'elle est toujours à jour | son auteur, ses rédacteurs, les administrateurs | `phil_directory.edit` |
| La lire | tout le monde, une fois publiée | — |

Un refus du *voter* porte sa raison, qui ne nomme personne.

Un rédacteur est un identifiant d'utilisateur de 1 à 255 octets ; une fiche en a jusqu'à 50. Nommer l'auteur ou un
rédacteur deux fois ne change rien.

```php
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;

$reference = $directory->create('podcast', 'fr', ['excerptTitle' => 'Le Gnome', 'slug' => 'le-gnome'], new Actor('ada'));
$directory->addEditor($reference, 'grace', new Actor('ada'));
$directory->edit($reference, 'fr', ['excerptDescription' => 'Un balado.'], new Actor('grace'));
$directory->publish($reference, 'fr', new Actor('admin', admin: true));
```

Une action refusée lève `ListingRefused`, une `DomainError` ; les refus propres à content-bundle lèvent
`InvalidContent`, et une adresse qu'une autre fiche a déjà lève `SlugTaken`. Le contrôleur les affiche comme des erreurs
de formulaire : une adresse prise est dite au champ de l'adresse, dans la langue de la personne.

## Fiches liées

`related` contient les fiches qu'une fiche nomme, selon les relations de son genre ([configuration](configuration.md)).
Lorsqu'il est fourni, il remplace tout l'ensemble ; `null` le vide, et son absence le conserve. `Directory` le vérifie
avant d'écrire :

- chaque relation s'écrit sur le genre de la fiche — une autre est un `ListingRefused` ;
- chaque fiche existe, est du genre `to` de la relation, et n'est pas la fiche elle-même ;
- une fiche au plus pour une relation qui n'est pas `multiple` ;
- une relation que la configuration ne déclare plus est écartée.

```php
$directory->create('larp', 'fr', ['excerptTitle' => 'La Saga', 'related' => ['played_at' => [$site->resourceId]]], $admin);

foreach ($directory->related($site, 'fr') as $group) {
    $group->title();     // "Larps played here": the inverse title, on the larp site
    $group->listings;    // the published larps that name the site, by slug
}
```

`related()` donne les fiches publiées qu'une fiche nomme, puis celles qui la nomment, un `RelatedListings` par relation
et par sens, en laissant de côté ceux qui n'en ont aucune. Les relations propres à la fiche sont lues au moment de
servir sa page, le long de la chaîne de repli de la locale ; les fiches montrées sont celles qui sont publiées dans la
locale avec un *slug*, comme dans la liste d'un genre, lues par leurs identifiants en une seule requête. Celles qui la
nomment sont recherchées d'abord (`RelatedLookup`, dont l'adaptateur Doctrine est `DoctrineRelatedLookup`) :
l'identifiant et la colonne `related` des lignes actives de l'autre genre qui en ont, lus comme tableaux sans hydrater
d'entité, leur JSON étant parcouru en PHP — aucune requête portable ne cherche dans une colonne JSON. Seules ces fiches
sont ensuite lues comme fiches publiées, par leurs identifiants, et conservées lorsque leur ligne publiée nomme la
fiche : les fiches hydratées suivent les fiches liées, et non la taille du genre. `relationsFrom($genre)` donne les
relations qu'offre le formulaire d'un genre.

## La liste d'un genre

`Directory::published($genre, $locale, $offset = 0, $limit = null, $reader = Reader::SiteListings)` donne les fiches
d'un genre publiées dans une locale, par *slug*, en une seule lecture des lignes publiées de content-bundle
(`PublishedRowQuery`, filtré sur la colonne du genre et sur qui trouve la fiche pour le `Reader` donné), au besoin une
page de celles-ci. Une fiche publiée sans *slug* n'a pas de page vers laquelle faire un
lien : elle est laissée de côté dans la liste, dans les fiches liées et dans le plan du site.

`published()` prend aussi `category`, la clé d'une catégorie du genre, pour garder les fiches qui y sont ou qui sont en
dessous, et `withClosed: false` pour laisser de côté celles qui sont fermées.

## Ce que son genre ajoute

`fields`, `categories`, `openingHours`, `contacts` et `prices` sont acceptés quand le genre a l'option
([configuration](configuration.md#ce-quun-genre-ajoute)), et refusés par un `ListingRefused` sinon. Chacun remplace ce
qui était là ; `null` l'efface, et son absence le garde. Les champs obligatoires du schéma sont vérifiés à la création
d'une fiche, donnés ou non.

```php
$directory->create('museum', 'en', [
    'excerptTitle' => 'Museum of clocks',
    'slug' => 'clocks',
    'fields' => ['founded' => 1902, 'themes' => ['History', 'Science']],
    'categories' => ['science'],
    'openingHours' => ['timezone' => 'America/Toronto', 'week' => [1 => '09:00-17:00'], 'specials' => []],
], $admin);
```

Une catégorie fusionnée dans une autre reste juste : une version qui en nomme une disparue montre les catégories
actuelles de la fiche.

## L'adresse et la fiche de contact

La page d'une fiche montre son adresse postale, ses courriels, ses numéros de téléphone, ses adresses web et ses
messageries quand son genre a `contact_details: true`. Ni le nom ni le titre de la fiche de contact ne sont montrés. Le
formulaire dit si ces coordonnées seront publiques.

C'est `false` par défaut : les fiches déjà publiées peuvent contenir des coordonnées qu'aucune page ne montrait.
Ouvrez-le pour les commerces et les lieux ; prévenez d'abord les auteurs.

## Les cartes de contact des personnes et des rôles

Avec `contacts: true`, une fiche a jusqu'à 50 cartes de contact, dans l'ordre que choisit son auteur : la personne qui
répond à la presse, celle qui prend les réservations. Chacune a un nom, un titre, des courriels, des numéros de
téléphone, des adresses web et des messageries, et reste **réservée tant que sa case n'est pas cochée** : une carte
réservée se lit seulement dans le formulaire et le brouillon, par ceux qui écrivent la fiche et les administrateurs.
`contact_details` n'y change rien.

```php
use Phil\Contact\ContactCard;
use Phil\Contact\Email;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;

$directory->edit($reference, 'en', ['contacts' => [
    ListingContact::of(ContactCard::of('Ada', title: 'Press', emails: [Email::of('press@example.org')]), public: true)->toArray(),
    ListingContact::of(ContactCard::of('Grace', title: 'Bookings'), account: 'grace')->toArray(),
]], $actor);
```

`account` est l'identifiant de la personne sur le site, quand elle en a un : c'est ce qui lui donne sa carte dans une
exportation, et la supprime dans un [effacement](#les-identifiants-dutilisateur-et-leur-effacement). Il n'est jamais
public.

`Directory::find()` et `served()` donnent seulement les cartes publiques, sans les comptes. Les lignes que renvoient
`published()` et `nearby()`, et la version en ligne lue par le `ContentManager` de `phil/content-bundle`, **gardent
toutes les cartes** : passez `getContacts()` dans `ListingContact::shown()` avant de les montrer ou de les mettre dans une
API.

## Les prix

Avec `prices: true`, une fiche a jusqu'à 50 prix, dans l'ordre que choisit son auteur. Chacun a un libellé, un montant
exact avec sa devise ou « gratuit », et une courte note. La page les montre comme une liste de termes, qu'un lecteur
d'écran lit prix par prix et qu'un écran étroit montre sans défilement horizontal.

```php
$directory->edit($reference, 'en', ['prices' => [
    ['label' => 'Adult', 'amount' => '25.50', 'currency' => 'CAD', 'note' => 'Taxes included'],
    ['label' => 'Under 12', 'free' => true],
]], $actor);
```

Un montant est une chaîne, jamais un nombre à virgule flottante. Zéro est refusé : ce qui ne coûte rien dit `free`, et un
prix que personne ne connaît est laissé de côté.

## Les fiches fermées

Ce qu'une fiche présente peut fermer pour de bon. Son auteur ou un administrateur le dit sur la page de ses rédacteurs,
avec le jour quand il est connu. L'effet est immédiat, comme pour qui la trouve :

```php
$directory->close($reference, new DateTimeImmutable('2026-11-02'), new Actor('ada'));
$directory->close($reference, null, new Actor('ada'));   // closed, nobody knows since when
$directory->reopen($reference, new Actor('ada'));
```

Sa page reste à son adresse et dans le plan du site, et dit qu'elle est fermée ; les listes et les fiches qui lui sont
liées aussi. `list_closed: false` sur son genre la laisse hors de la liste du genre. Un jour à venir est refusé, selon le
fuseau horaire où le jour arrive en premier.

## Qui trouve une fiche

L'auteur d'une fiche décide qui la trouve, avec l'`Indexing` de phil/indexing-consent : `Listing` implémente
`HasIndexingConsent`. Le choix se fait sur la page de ses rédacteurs, et prend effet tout de suite, sans attendre une
publication : il appartient à la fiche, pas à une version.

| Choix | La liste de son genre, les fiches liées | La recherche du site | Le plan du site | Sa page |
|---|---|---|---|---|
| `Listed` | montrée | trouvée | listée | indexée |
| `NotIndexed` | montrée | trouvée | laissée de côté | `noindex, noarchive` |
| `Unlisted` | laissée de côté | laissée de côté | laissée de côté | `noindex, noarchive` |

**Une nouvelle fiche est `Unlisted`**, qu'une personne ou `Directory::create()` l'écrive : la publier donne une adresse
à sa page, et son auteur décide quand les autres la trouvent. Le formulaire le dit, et où le changer. Un genre qui a
[`listed: true`](configuration.md#ce-quun-genre-ajoute) commence ses fiches à `Listed`.

La recherche du site est `phil/search-bundle`, que `phil/content-bundle` alimente. `VisibleListings` retire les fiches non
listées de ses résultats à chaque recherche : le choix ne demande pas de refaire l'index. Une application qui lit l'index
sans passer par `Search` les retire elle-même.

La page d'une fiche qui n'est pas listée dit `noindex, noarchive` aux robots, dans son en-tête `X-Robots-Tag` et sa
`<meta name="robots">` ; elle reste joignable à son adresse, pour que les robots lisent la directive. La page porte le
choix sur sa requête sous `IndexingPolicy::REQUEST_ATTRIBUTE`, et phil/structured-data-bundle n'imprime alors aucun
JSON-LD pour elle.

```php
use Phil\IndexingConsent\Indexing;

$directory->changeIndexing($reference, Indexing::NotIndexed, new Actor('ada'));
$directory->listing($reference)->indexing();       // Indexing::NotIndexed
$directory->listing($reference)->isSiteListed();   // true
```

Seuls l'auteur et les administrateurs le changent ; toute autre personne est refusée par un `ListingRefused`. Le choix
est gardé dans deux colonnes de la fiche, sa valeur et si le site la liste, sur lesquelles filtrent les requêtes des
lignes publiées : la liste d'un genre et les fiches liées gardent ce que permet `Reader::SiteListings`, le plan du site
ce que permet `Reader::Sitemap`, dans la même requête unique.

## Publication et historique

Chaque modification est une version, exactement comme pour tout contenu : modifier une version publiée commence un
nouveau brouillon, et la version publiée reste en ligne jusqu'à ce qu'un administrateur publie la suivante. Chaque
version enregistre qui l'a modifiée, dans `editedBy`.

Par défaut, la modification d'un auteur ou d'un rédacteur reste un brouillon ; celle d'un administrateur est publiée
sur-le-champ. Avec `publish_every_change`, chaque modification est publiée sur-le-champ.

`Directory::history()` énumère les versions d'une fiche dans une locale, de la plus récente à la plus ancienne, chacune
avec son numéro, son titre, la personne qui l'a modifiée et le moment de sa publication, lues en une seule requête.
`Directory::find()` lit la fiche publiée d'un *slug* ; un ancien *slug* donne la page avec `movedTo`, à laquelle le
contrôleur répond par une 301. Une fiche retirée n'a pas de page, et garde son adresse pour le jour où elle revient en
ligne.

## Publier et retirer à un moment choisi

Avec `phil/scheduled-transitions-bundle`, une fiche est mise en ligne, puis retirée, au moment fixé. Avant son heure,
elle n'est ni dans la liste de son genre, ni parmi les fiches liées, ni dans le plan du site, ni dans la recherche du
site, et sa page est introuvable. L'horaire est celui de `phil/content-bundle`, pour une fiche comme pour tout contenu :

```sh
composer require phil/scheduled-transitions-bundle
```

```yaml
# config/packages/framework.yaml
framework:
    workflows: true
```

Le bundle s'enregistre dans `config/bundles.php`, et `doctrine:migrations:diff` écrit la migration de sa table. Le
registre des flux de travail, `framework.workflows`, sert à une transition échue à trouver le flux des contenus : sans
lui, la transition échoue.

```php
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\ContentBundle\Application\Publication\Publication;

$reference = $directory->create('museum', 'en', ['excerptTitle' => 'Museum of clocks', 'slug' => 'clocks'], new Actor('ada'));

$listing = Publication::of($reference, 'en');
$zone = new DateTimeZone('America/Toronto');
$schedule->schedule($listing, 'publish', new DateTimeImmutable('2027-01-04 09:00', $zone));   // PublicationSchedule $schedule
$schedule->schedule($listing, 'unpublish', new DateTimeImmutable('2027-02-01 17:30', $zone));
$schedule->cancel($listing, 'unpublish');
```

**Une tâche de fond applique ce qui est échu** : sans l'une de ces deux, rien n'est mis en ligne.

- Un processus de fond, avec `symfony/scheduler` et `symfony/messenger` :
  `bin/console messenger:consume scheduler_phil_transitions`, gardé en marche par systemd ou Supervisor.
- Ou une ligne de cron, chaque minute :

```bash
* * * * * bin/console phil:scheduled-transitions:run --limit=100
```

- **L'application vérifie qui peut planifier** : `PublicationSchedule` ne demande rien à personne. Demandez d'abord au
  *voter* `phil_directory.publish` sur la fiche.
- **Ce qui est mis en ligne est le brouillon approuvé en le planifiant.** Quand son auteur ou un rédacteur le modifie avant
  l'heure, la fiche reste hors ligne, et l'exécution le dit et échoue ; planifiez-la de nouveau après l'avoir relue.
- Ce qu'un administrateur écrit est publié sur-le-champ, comme toute modification avec `publish_every_change`. Une fiche
  rédigée pour plus tard s'écrit avec `new Actor($user)`, sans `admin: true`.
- Qui trouve une fiche et si elle est fermée n'attendent pas l'heure : cela appartient à la fiche, pas à une version.

## Les identifiants d'utilisateur et leur effacement

Une fiche conserve l'identifiant de son auteur et de ses rédacteurs, et chaque version l'identifiant de la personne qui
l'a écrite (`editedBy`) : la chaîne que porte l'acteur, que `Actors` tire du `getUserIdentifier()` du jeton de sécurité.
La page des rédacteurs montre l'auteur à ceux qui gèrent les rédacteurs, et l'historique montre l'auteur de chaque
version à l'auteur, aux rédacteurs et aux administrateurs de la fiche. Lorsque cet identifiant est une adresse de
courriel, ces personnes voient les adresses les unes des autres : une application qui ne le veut pas donne à ses
utilisateurs un identifiant opaque, ou remplace les gabarits `editors` et `history` pour afficher plutôt un nom
d'affichage.

Les identifiants sont conservés aussi longtemps que la fiche et ses versions, c'est-à-dire à vie : l'historique est
celui de la fiche.

Quand `phil/privacy-bundle` est installé, ses demandes d'accès et d'effacement couvrent le répertoire, comme l'exigent
la Loi 25 et le RGPD : `Infrastructure\Privacy\DirectoryPrivacy`, le module `directory`, exporte les fiches que la
personne a rédigées ou modifie, avec son rôle, chaque version qu'elle a signée avec ce qu'elle dit et le motif de son
refus, ses [demandes](claims-and-reports.md#les-demandes) et ses cartes de contact, sans nommer les autres ; son
effacement retire son identifiant des fiches et des versions, avec les motifs de leurs refus, et supprime ses demandes
et ses cartes de contact, dans toutes les versions. Une carte est la sienne quand son compte est son identifiant, ou
quand un de ses courriels l'est. La personne concernée
est l'identifiant que porte l'acteur, `getUserIdentifier()` : une application dont les demandes nomment la personne
autrement, ou qui n'a pas ce bundle, efface l'identifiant elle-même :

```php
$directory->eraseUser('ada@example.com');   // how many listings and versions changed, and claims went
```

`eraseUser()` retire l'identifiant des fiches qu'il a rédigées — elles n'ont plus d'auteur, et les administrateurs
nomment leurs rédacteurs — et de celles qu'il modifie, et vide le `editedBy` de chaque version qu'il a écrite, brouillon
ou publiée, et supprime ses demandes, en une seule transaction (`UserErasure`, dont l'adaptateur Doctrine est
`DoctrineUserErasure`). Les fiches et leurs versions restent, avec ce qu'elles disent.

`DoctrineUserErasure` appelle `flush()` toutes les 500 fiches et versions parcourues (`DoctrineUserErasure::BATCH`) et
détache celles qu'il a chargées, pour que son unité de travail tienne dans un lot quelle que soit la taille du
répertoire. Une fiche ou une version que l'appelant a chargée avant `eraseUser()` reste gérée et voit l'effacement ;
toute entité d'une autre classe aussi, et une modification que l'appelant leur a faite part avec l'effacement.
