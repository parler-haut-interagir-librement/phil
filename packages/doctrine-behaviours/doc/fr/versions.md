<!-- phil-dev source-sha256=baa867512626b646c41c1a8b07de9e9aeac652724ee077670d0c1757a500d02d -->
# Versions

| Type | Genre | Rôle |
|---|---|---|
| `Contract\Versionable` | interface | Le numéro, l'indicateur de version figée, ce que garde une version |
| `VersionableEntity` | trait | Les colonnes `version_number` et `version_frozen` |
| `Contract\AttributedVersion` | interface | Un `Versionable` qui nomme l'auteur de l'état qu'il porte |
| `VersionListener` | écouteur : `onFlush` | Crée la version suivante d'un enregistrement figé quand un champ versionné change |
| `Versions` | service | Liste, fige, revient en arrière |
| `Version\RecordVersion` | entité | Une version figée, dans la table `phil_record_version`, son `frozen_at` et son `redacted_at` de type `datetime_utc_immutable` |
| `Contract\VersionRestoreGuard` | interface | Le droit de revenir à une version passée |
| `AllowVersionRestore`, `RefuseVersionRestore` | gardes | Tout le monde, ou personne |
| `Contract\PersonalFields` | interface | Quels champs d'une classe contiennent des renseignements personnels |
| `NoPersonalFields`, `ListedPersonalFields` | champs personnels | Aucun, ou ceux listés par classe |
| `PersonalFieldPolicy` | énumération | Ce qu'une version garde des champs personnels : `Exclude`, `Encrypt` ou `Keep` |
| `Contract\VersionCipher` | interface | Scelle et ouvre les champs personnels sous `Encrypt` |
| `VersionEraser` | service | Retire les champs personnels des versions d'une personne, d'un enregistrement, ou de toutes les versions |
| `VersionStore` | service | Lit, supprime et cède les versions de plusieurs enregistrements d'une classe |
| `CorrectionWindow` | objet-valeur | Les secondes qui suivent une publication pendant lesquelles une correction ne laisse aucune version, 300 par défaut |
| `Exception\UnknownVersion`, `Exception\VersionRestoreDenied`, `Exception\InvalidVersionedState`, `Exception\VersionErased` | exceptions | |

Chaque entité active les versions en implémentant `Versionable`, et dit ce que garde une version :

```php
#[ORM\Entity]
class Rule implements Versionable
{
    use VersionableEntity;

    public function versionSubjectId(): string { return (string) $this->id; }
    public function versionedState(): array { return ['title' => $this->title, 'body' => $this->body]; }
    public function applyVersionedState(array $state): void { $this->title = $state['title']; $this->body = $state['body']; }
}
```

## Le principe

- L'enregistrement est la version en cours de travail, numérotée à partir de un.
- **Une version figée n'est jamais modifiée.** `Versions::freeze()` écrit un instantané de l'enregistrement ; dès lors,
  le changement suivant d'un champ versionné crée le numéro suivant, et l'instantané reste ce qu'il était.
- Un changement de toute autre chose, un horodatage, un état de publication, ne crée rien.
- L'événement qui fige une version relève de la décision de l'application. La publication est le cas habituel ; un
  écouteur sur `workflow.<name>.entered.published` appelle `freeze()`.

| Appel | Effet |
|---|---|
| `freeze($record)` | Vide ce qui est en attente, puis écrit l'instantané, ou rend celui qui existe |
| `list($record, $limit, $before)` | Les versions figées, la plus récente en premier, 50 par défaut ; avec `$before`, celles d'un numéro plus petit, soit la page suivante |
| `get($record, $number)` | Une version figée, ou `null` |
| `isFrozen($record, $number)` | Si ce numéro a un instantané |
| `restore($record, $number)` | Revient à une version passée, sous la garde, et vide |
| `revise($record, $change)` | Verrouille l'enregistrement, applique le changement et garde l'état d'avant ; voir [Modifier sur place](#modifier-sur-place) |
| `move($from, $to)` | Donne les versions d'un enregistrement à celui qui le remplace, qui continue depuis son numéro |

`versionedState()` a pour clés des champs et des associations mappés, les seuls changements qui peuvent créer une
version : une clé que l'entité ne mappe pas est refusée par `InvalidVersionedState`. Ses valeurs sont ce que tient JSON,
et une base peut rendre les clés dans un autre ordre, MySQL par exemple. Un enregistrement nomme ses versions par sa
table racine et son identifiant, qui survivent à un renommage de la classe.

La page suivante commence avant le dernier numéro de la page lue : une version écrite entre-temps ne répète aucune ligne
et n'en saute aucune.

```php
$page = $versions->list($record, 20);
$next = [] === $page ? [] : $versions->list($record, 20, array_last($page)->number());
```

## Modifier sur place

Un message, un commentaire ou une réponse se modifie sur place, et chaque modification mérite d'être gardée. `revise()`
le fait dans une seule transaction : elle verrouille la ligne et la relit, applique le changement, puis écrit sous son
numéro ce que l'enregistrement portait avant.

```php
$former = $versions->revise($message, static function () use ($message, $text, $editor): bool {
    $message->write($text, $editor);

    return true;   // false for a correction that leaves no version
});
```

- Elle rend la version écrite, ou `null` : un changement qui laisse `versionedState()` tel quel ne garde rien.
- **Deux modifications au même moment ne perdent aucun texte.** La seconde attend la première, puis lit ce qu'elle a
  écrit : le texte de la première devient une version. Le changement s'applique à l'enregistrement relu ; ce qu'il avait
  en attente est abandonné.
- Une exception du changement est relancée, la transaction est annulée et le gestionnaire d'entités reste ouvert.
- Un enregistrement supprimé entre-temps lance l'`EntityNotFoundException` de Doctrine, et le changement n'est pas
  appelé.
- `created_by` de la version nomme l'auteur de l'état d'avant quand l'enregistrement implémente `AttributedVersion`, et
  la personne connectée sinon.

`CorrectionWindow` dit si une correction arrive assez tôt après la publication pour ne rien laisser ;
`new CorrectionWindow(0)` garde chaque modification, et une journée est son maximum.

`VersionStore` travaille sur plusieurs enregistrements à la fois, par lots de 500 : `of($class, $ids)` donne leurs
versions par identifiant, la plus récente d'abord, `delete($class, $ids)` les supprime avec leurs enregistrements, et
`reattribute($class, $from, $to)` cède les versions d'un membre effacé. Supprimer un enregistrement ne supprime pas ses
versions : appelez `delete()` avec lui.

## Revenir en arrière

`restore()` ne réécrit aucun historique. La version en cours de travail est d'abord figée, pour que rien ne se perde, et
l'état de la version passée devient le numéro suivant : revenir à 1 depuis 2 laisse 1 et 2 figées, et l'enregistrement
à 3.

Revenir en arrière demande un droit qui lui est propre, distinct du droit de modifier : `VersionRestoreGuard::check()`
passe d'abord et lève quand il manque. Il n'y a pas de valeur par défaut : `Versions` prend une garde,
`RefuseVersionRestore` là où personne ne peut être consulté, `AllowVersionRestore` pour une commande que lance un
opérateur.

Revenir à une version qu'un effacement a caviardée est refusé par `VersionErased`, tout comme revenir à une version plus
ancienne qu'une version caviardée du même enregistrement : l'un comme l'autre remettraient sur l'enregistrement des
renseignements personnels effacés. Les versions figées après l'effacement se rétablissent comme avant.

## Champs personnels

Un instantané dure autant que sa ligne. Les champs que `PersonalFields` nomme pour la classe d'un enregistrement suivent
la politique donnée à `Versions` :

```php
$versions = new Versions($manager, $clock, $guard, new ListedPersonalFields([
    Member::class => ['name', 'email'],
]), PersonalFieldPolicy::Exclude);
```

| Politique | Ce qu'écrit `freeze()` | Ce que remet `restore()` |
|---|---|---|
| `Exclude`, la valeur par défaut | Les autres champs seulement | Les valeurs que l'enregistrement tient pour les champs personnels |
| `Encrypt` | Chaque champ personnel sous la forme `{"@sealed": "…", "@algorithm": "…"}`, scellé par le `VersionCipher` | Les valeurs qu'ouvre le chiffrement que nomme leur algorithme |
| `Keep` | Chaque champ tel que `versionedState()` le donne | Les valeurs de la version |

`Encrypt` demande un chiffrement : `Versions` lève `InvalidVersionedState` quand aucun n'est donné, tout comme
`restore()` d'une version qui contient un champ scellé quand aucun chiffrement n'est donné. Le chiffrement lie chaque
valeur à son algorithme, à son enregistrement, à son numéro de version et à son champ : le contexte passé à `seal()` et
à `open()` est `phil_record_version.v2|<algorithm>|<table>|<identifier>|<number>|<field>`, et une valeur déplacée
ailleurs, ou à qui l'on donne le nom d'un autre algorithme, ne s'ouvre pas.

Une version survit au chiffrement qui l'a scellée. `algorithm()` nomme l'algorithme du chiffrement à côté de chaque
valeur qu'il scelle ; quand l'application passe à un autre algorithme, le chiffrement en place scelle, et les anciens,
donnés en `formerCiphers`, ouvrent les versions qu'ils ont scellées :

```php
$versions = new Versions($manager, $clock, $guard, $personalFields, PersonalFieldPolicy::Encrypt,
    $hybridCipher, formerCiphers: [$xchachaCipher]);
```

Un nom qu'aucun chiffrement donné ne porte est refusé par `InvalidVersionedState`, tout comme un nom hors de 1 à 64
lettres minuscules, chiffres, `.`, `_` et `-`, ou un nom que partagent deux chiffrements. Une valeur scellée avant la
0.4, sans nom, s'ouvre sous son ancien contexte, `phil_record_version|<table>|<identifier>|<number>|<field>`, avec le
premier chiffrement, en place puis ancien, qui l'ouvre.

Sans
`PersonalFields`, `Versions` prend `NoPersonalFields`, et chaque champ est gardé : `versionedState()` devrait alors
laisser de côté tout ce qui est personnel et ne doit pas survivre à une demande d'effacement.

## Effacement

Le `created_by` d'une version, qui nomme celui qui l'a figée, est un auteur : `BlameEraser` l'atteint. `VersionEraser`
retire les champs personnels des instantanés eux-mêmes, dans la table, et date dans `redacted_at` chaque version qu'il
caviarde :

| Appel | Versions qu'il caviarde |
|---|---|
| `find($who)` | Aucune : combien de versions de la personne contiennent encore des champs personnels |
| `redact($who)` | Celles des enregistrements que la personne possède (`owner_id`) ou dont elle est l'auteur (`created_by`, `updated_by`), et celles qu'elle a figées, pour les classes qui ont des champs personnels |
| `redactRecord($record)` | Chaque version d'un enregistrement, quels que soient ses champs : un effacement de l'enregistrement lui-même |
| `redactVersion($record, $number, $fields)` | Une seule version d'un enregistrement, qui perd les champs nommés et ses champs personnels |
| `stripPersonalFields($dryRun)` | Aucune : les champs personnels gardés en clair quittent chaque version, une valeur scellée reste |
| `tables()` | Aucune : les tables qui contiennent des versions, pour un rapport d'effacement |

`redact()` trouve les versions d'une personne par le propriétaire et par l'auteur : exécutez-le avant que `OwnerEraser`
et `BlameEraser` remplacent le nom de la personne. Une version caviardée perd les clés des champs personnels des classes
de son enregistrement, scellées ou non ; le reste de son état demeure, et `restore()` la refuse. Une seconde exécution
ne trouve plus rien et ne caviarde rien.

```php
$versions = new VersionEraser($registry, $personalFields, $clock);
$versions->redact('ada');
$owners->replace(new OwnerId('ada'));
$blame->replace('ada');
```

### Effacer une seule version

Un modérateur retire une révision qui n'aurait pas dû être publiée, et les autres restent :

```php
$versions->redactVersion($page, 3, ['title', 'body']);
```

- Elle rend `false` quand un effacement antérieur n'a laissé aucun de ces champs, et `redacted_at` garde sa date.
- Un numéro inconnu lève `UnknownVersion`. Une liste vide, ou un champ que ni la version ni l'entité ne connaît, lève
  `InvalidVersionedState` : un nom mal écrit laisserait le texte en place.
- Elle s'exécute dans la transaction de l'appelant quand il y en a une : si la piste d'audit ne peut pas s'écrire,
  l'effacement est annulé avec elle.
- L'enregistrement lui-même n'est pas touché. S'il porte encore le texte, modifiez-le aussi.
- `restore()` refuse ensuite cette version et toutes les plus anciennes. Une application qui accepte de revenir à une
  version plus ancienne lit son `state()` avec `get()`, la refuse quand `isRedacted()` est vrai, et l'écrit avec
  `revise()`.

`stripPersonalFields()` est ce qu'une mise à niveau exécute une fois sur les versions écrites avant que les champs
personnels soient laissés de côté : il ne change aucun `redacted_at`, et l'enregistrement peut encore revenir à ces
versions, avec ses propres valeurs pour les champs retirés. Il lit les versions par lots de 500.

`VersionEraser` écrit directement dans la table, comme les autres outils d'effacement : avec un `ManagerRegistry`, il
joint la table une fois par connexion, dans une transaction de cette connexion, puis évince la région du cache de
second niveau de `RecordVersion` et détache les versions qu'il a changées. Voir [Écritures en bloc](bulk-writes.md)
pour ce que les écouteurs ne voient pas.
