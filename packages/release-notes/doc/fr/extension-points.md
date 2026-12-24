<!-- phil-dev source-sha256=f11e89000bcfd01d39a6362f6b26ef5e3f0eaf3600a82a70a3ecea406c35570f -->
# Points d'extension

La librairie ne déclare aucun service : une application construit `RecordingPublisher` et `WhatsNew` avec son magasin
et ses marques de lecture — voir [Installation](installation.md).

## `Contract\ReleaseNotesStore`

Où les notes sont gardées. `InMemoryReleaseNotesStore` les garde pour les tests.

| Méthode | Contrat |
|---|---|
| `add(ReleaseNote $note): bool` | Garde la note ; false, et rien de gardé, quand une note du même identifiant y est déjà |
| `latest(string $locale, array $audiences, int $limit): array` | Les notes de la langue pour les publics donnés, les plus récentes d'abord, la dernière gardée d'abord parmi les notes d'un même moment, `$limit` au plus |
| `countSince(string $locale, array $audiences, ?DateTimeImmutable $since): int` | Combien de notes de la langue pour les publics donnés ont été annoncées strictement après `$since`, toutes quand il est null |

Un magasin en base garde une ligne par note : l'identifiant comme clé primaire, la langue, la catégorie, le public, le
texte, le moment et une séquence auto-incrémentée, avec un index sur la langue, le public, le moment et la séquence. Les
notes d'une même exécution ont le même moment : seule la séquence, triée après lui en ordre décroissant, donne la dernière
gardée d'abord.

Tout moment est donné en UTC et doit être relu en UTC, ici comme dans les marques de lecture plus bas. Une colonne qui ne
garde pas le fuseau, relue dans celui du serveur, déplace les notes et laisse la pastille allumée des heures : avec
Doctrine, gardez les deux moments dans une colonne `datetime_utc_immutable`, ou faites tourner PHP en UTC.

## `Contract\ReadMarkers`

Le moment où chaque membre a lu les notes pour la dernière fois. `InMemoryReadMarkers` le garde pour les tests.

| Méthode | Contrat |
|---|---|
| `lastRead(string $member): ?DateTimeImmutable` | Le moment de la dernière lecture du membre, null s'il n'a jamais lu |
| `markRead(string $member, DateTimeImmutable $at): void` | Garde le moment, à la place du précédent |

Une application le garde dans les réglages du membre, à côté de ses autres préférences, pour qu'il parte avec son
compte et sorte dans l'export de ses données.

## Choix

| Point | Comment |
|---|---|
| Les transports enregistrés et leurs langues | Le deuxième argument de `RecordingPublisher` |
| Où vont les autres transports | Le quatrième argument de `RecordingPublisher`, `ChatterPublisher` ou tout `Publisher` |
| Combien de notes tient une page | Le troisième argument de `WhatsNew::latest()`, 1 à 100 |
| Les titres du journal des modifications | Les deuxième et troisième arguments de `Changelog::section()` |
| Le nom, la langue et le canal d'un flux | Les arguments de `Feed\ReleaseNotesFeed` |

## Stabilité

Le paquet est en alpha : une version mineure peut changer tout type public, dont les deux contrats et la syntaxe d'une
note, et son CHANGELOG dit comment.
