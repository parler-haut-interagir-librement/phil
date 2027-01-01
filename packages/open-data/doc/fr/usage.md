<!-- phil-dev source-sha256=b3dd42850b303f7e0eb63d30a536da5a6e0ed3b2a144919f6ba81d63c76cf668 -->
<!-- phil-dev source-sha256=0 -->
# Utilisation

## Déclarer les jeux de données

Un jeu de faits qui ne concernent personne, un budget par exemple, prend n'importe quelles colonnes :

```php
use Phil\OpenData\Dataset;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\Licence;

$budget = Dataset::nonPersonal(
    id: 'budget-2026',
    title: 'Budget 2026',
    description: 'The budget voted for 2026, by item.',
    licence: Licence::CcBy,
    publisher: 'City of Rimouski',
    fields: [
        new Field('item', FieldType::String, 'Item'),
        new Field('amount', FieldType::Number, 'Amount', 'In Canadian dollars.'),
    ],
    keywords: ['budget', 'finances'],
);
```

Un jeu tiré de renseignements personnels est un agrégat : des dimensions, puis un compte par ligne. Il nomme sa ligne
du registre des anonymisations, où l'organisation consigne, selon l'article 9 du règlement québécois (chapitre A-2.1,
r. 0.1), les renseignements anonymisés, les fins établies d'avance (article 3), la personne compétente qui supervise
(article 4), les techniques et les mesures de protection (article 6), la date de l'analyse des risques (article 7) et
de ses réévaluations (article 8). La bibliothèque ne calcule aucun risque : cette analyse est le travail d'une personne.

```php
$members = Dataset::aggregate(
    id: 'members-by-region',
    title: 'Members by region',
    description: 'How many members live in each administrative region, on the day of the version.',
    licence: Licence::CcBy,
    publisher: 'The club',
    dimensions: [new Field('region', FieldType::String, 'Region')],
    count: new Field('members', FieldType::Integer, 'Members'),
    anonymizationId: '0193f6a2c7d84b1e9a4f2d6c8b0e1f37',
    threshold: 5,
);
```

Le seuil est de 5 par défaut et jamais moins de 3. Un seuil plus haut convient aux catégories plus rares ou aux
populations plus petites : l'analyse des risques dit lequel.

## Publier une version

```php
use Phil\OpenData\OpenData;

$openData = new OpenData([$budget, $members], $versionStore, $anonymizationStatuses);

$version = $openData->publish('members-by-region', '2026-12-16', [
    ['region' => 'Bas-Saint-Laurent', 'members' => 42],
    ['region' => 'Gaspésie', 'members' => 3],
], $now);
```

Chaque ligne donne exactement les champs du jeu, par leur nom ; une cellule est vérifiée par son champ : un texte UTF-8
d'au plus 10 000 caractères, un entier (un `int`, ou son texte décimal), un nombre fini, un booléen, ou une date
(`YYYY-MM-DD` ou un `DateTimeInterface`). `null` est une valeur manquante, une cellule vide. Rien n'est gardé quand une
ligne est refusée.

Le jour est celui de l'instantané : jamais dans l'avenir, toujours après la dernière version. Une version n'est jamais
réécrite ; une correction est une version plus récente, et la précédente reste disponible telle quelle.

Le fichier CSV suit la RFC 4180 : UTF-8 sans indicateur d'ordre des octets, une ligne d'en-tête des noms de champs,
des fins de ligne CRLF. Une cellule texte qui commence par `=`, `+`, `-`, `@`, l'un de ces signes en pleine largeur, une
tabulation ou un retour à la ligne est précédée d'une apostrophe, pour qu'un tableur l'affiche plutôt que de l'exécuter.

## Agrégats de renseignements personnels

Un agrégat n'est publié que tant que sa ligne du registre le dit anonymisé : `publish()` le refuse quand la
réévaluation est due, quand la ligne n'a jamais été analysée ou que sa réévaluation a échoué, et quand la ligne
n'existe pas.

Les lignes d'un agrégat sont uniques par leurs dimensions, et un compte est un entier de zéro ou plus. Avant d'écrire
le fichier :

1. chaque compte de 1 au seuil moins un est supprimé, une cellule vide ;
2. une rangée du tableau, ce sont les lignes qui ne diffèrent que par une dimension ; un lecteur qui en connaît le
   total, par un autre tableau ou une version antérieure, retrouve un compte supprimé seul dans sa rangée. Tant
   qu'une rangée contient exactement un compte supprimé, son plus petit autre compte est donc supprimé aussi, le plus
   petit au-dessus de zéro d'abord, jusqu'à ce qu'aucune rangée n'en contienne un seul.

De deux comptes égaux, le premier selon ses dimensions est pris, quel que soit l'ordre des lignes.

Un lecteur met aussi une nouvelle version à côté de celles encore publiées ; `publish()` le fait donc aussi :

- parmi les comptes qu'il peut prendre, il prend d'abord un compte qu'une version antérieure supprime : une correction
  garde ainsi les mêmes cellules vides, au lieu de montrer dans un fichier ce que l'autre cache ;
- un compte qu'une version antérieure montre avec la même valeur ne cache rien, et un autre est supprimé avec le petit ;
- tant qu'aucun compte montré dans les deux versions ne diffère, les comptes supprimés avant le restent, même
  au-dessus du seuil ;
- quand chaque autre compte de la rangée est déjà public, inchangé, rien ne peut cacher le petit : `publish()` lève
  `PublicationRefused`, qui nomme le jour de la version antérieure. Retirez celle-ci, ou publiez moins de dimensions.

Quand le seuil a monté, une version encore publiée peut montrer un compte devenu trop petit, inchangé dans la nouvelle.
`publish()` retire lui-même chacune de ces versions, dans la même transaction que l'ajout de la nouvelle : son fichier
est effacé, son adresse répond 410 Gone, et l'historique garde son jour, avec le moment et la raison.
`Version::$withdrew` donne leurs jours, pour le dire à la personne qui publie :

```php
foreach ($version->withdrew as $day) {
    $notices[] = sprintf('Version of %s withdrawn. %s', $day, $openData->version($version->datasetId, $day)?->withdrawalReason);
}
```

Quand une autre version fait encore refuser la publication, rien n'est retiré. Un retrait n'atteint pas les copies déjà
téléchargées. Une version antérieure qui montre un autre petit compte pour la même ligne, ou un petit compte d'une ligne
qui a quitté le tableau, reste publiée : après une hausse du seuil, lisez l'historique, et appelez `withdraw()` s'il en
montre un.

Une version retirée, ou qui a d'autres colonnes, n'est pas comparée. Un zéro supprimé faute d'un autre compte est
accepté, comme dans un seul tableau : un lecteur peut le deviner.

Les zéros restent : ils n'isolent personne. `Version::$suppressed` donne le nombre de comptes supprimés par les deux
étapes.

La suppression protège un jeu de données et ses versions. Deux agrégats découpés dans la même population selon des
dimensions différentes peuvent encore trahir un compte par différence : l'analyse des risques regarde chaque tableau
publié, et ce qui est public ailleurs.

## Revoir et retirer

Lancez la revue chaque jour, par exemple depuis le planificateur :

```php
foreach ($openData->review($now) as $withdrawal) {
    $logger->notice('Open data withdrawn', ['dataset' => $withdrawal->datasetId, 'reason' => $withdrawal->reason]);
}
```

Chaque agrégat dont la ligne n'est pas anonymisée ce jour-là est retiré avec toutes ses versions : les fichiers sont
effacés, le jour, la taille, le nombre de lignes et le SHA-256 de chacune restent, avec le moment et la raison du
retrait. Un renseignement qui n'est plus anonymisé redevient un renseignement personnel, que rien ne garde sans une
fin. Une réévaluation due retire aussi, puisque rien ne montre que le renseignement est encore anonymisé ;
`withdrawWhenOverdue: false` garde un tel agrégat publié jusqu'à ce que le registre le dise non anonymisé, ou jusqu'à
l'appel de `withdraw()`. Une nouvelle version publie le jeu de nouveau dès que la ligne est de nouveau anonymisée ; les
versions retirées restent retirées.

`withdraw()` retire un jeu à la main, avec toutes ses versions et une raison.

## Lire le registre de phil/privacy-bundle

```php
use Phil\OpenData\AnonymizationStatus;
use Phil\OpenData\Contract\AnonymizationStatuses;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationStatus as RegisterStatus;

final readonly class PrivacyRegisterStatuses implements AnonymizationStatuses
{
    public function __construct(private AnonymizationRegister $register) {}

    public function statusOf(string $anonymizationId, DateTimeImmutable $today): AnonymizationStatus
    {
        return match ($this->register->find($anonymizationId)?->status($today)) {
            null => AnonymizationStatus::Unknown,
            RegisterStatus::Anonymised => AnonymizationStatus::Anonymised,
            RegisterStatus::ReassessmentDue => AnonymizationStatus::ReassessmentDue,
            RegisterStatus::NotAnonymised => AnonymizationStatus::NotAnonymised,
        };
    }
}
```

La ligne s'écrit avec `phil:privacy:anonymization`. Son registre n'a aucun statut pour une réévaluation qui échoue : la
ligne reste due jusqu'à ce qu'une nouvelle analyse soit consignée, et la revue retire l'agrégat pour ce motif, sauf si
`withdrawWhenOverdue` vaut `false`. Appelez `withdraw()` dès qu'une réévaluation échoue, sans attendre la revue.

## Servir les fichiers et les catalogues

`Contract\DatasetUrls` donne les adresses absolues de la page d'un jeu, du fichier CSV et du `datapackage.json` d'une
version. L'application sert :

| Adresse | Contenu |
|---|---|
| Le CSV d'une version | `$openData->version($id, $day)->csv`, `text/csv; charset=utf-8` ; une version retirée répond 410 Gone |
| Son `datapackage.json` | `DataPackage::json($dataset, $version, $urls)` |
| Le catalogue | `DcatCatalog::json($url, $title, $publisher, $homepage, $openData->published(), $urls, 'fr-CA')`, `application/ld+json` |
| La page d'un jeu | Ses textes, `$openData->history($id)`, et le nœud `SchemaOrgDataset::of($published, $urls)` dans le graphe de la page |

Le catalogue ne liste que les jeux qui ont une version encore publiée, chacun avec sa dernière version : émis le jour
de sa plus ancienne version encore publiée, modifié le jour de la plus récente.
