<!-- phil-dev source-sha256=86147077ee3335dfd42e651bcf3868c3c0ce251079533ccf6c454fd72eb29694 -->
# Référence

## Annoncer depuis une migration

| Type | Nature | Rôle |
|---|---|---|
| `AnnouncingMigration` | classe abstraite | Un `AbstractMigration` de Doctrine avec `note()` et `news()` |
| `Announcing` | interface | `announceWith(Announcements)` : ce qu'appelle la fabrique |
| `Announces` | trait | `announceWith()`, `note()` et `news()`, pour une classe de base propre à une application |
| `News` | `final readonly class` | Un titre, ses lignes et, éventuellement, une URL |
| `AnnouncementsMissing` | `LogicException` | Une migration a annoncé sans avoir reçu les annonces |

`note()` prend une ligne par locale (`['fr' => '* Nouveau calendrier.', 'en' => '* A new calendar.']`) et `news()` un
`News` par locale. Une locale est une langue, éventuellement suivie d'une région : `fr` ou `fr_CA`. Une note est une
ligne de texte ; une nouvelle a un titre, et son URL est une URL ou rien. Tout le reste est un `InvalidAnnouncement`.

Une application qui a sa propre migration de base utilise le trait :

```php
abstract class SiteMigration extends AbstractMigration implements Announcing
{
    use Announces;
}
```

## Ce qu'annonce une exécution

| Type | Nature | Rôle |
|---|---|---|
| `Announcements` | `final class` | Les notes et les nouvelles d'une exécution, conservées par la migration qui les a laissées |
| `Release` | `final readonly class` | Ce qu'annonce l'exécution, dans l'ordre des migrations ; `notesIn()` et `newsIn()` par locale |
| `AnnouncingMigrationFactory` | décore `MigrationFactory` | Donne les annonces à chaque migration `Announcing` |
| `AnnouncingMigrator` | décore `Migrator` | Annonce l'exécution une fois qu'elle a réussi |
| `Contract\PendingAnnouncements` | `interface` | Où attendent les annonces d'une exécution échouée |
| `Dbal\DbalPendingAnnouncements` | `final readonly class` | Les garde dans la base de données migrée |

Le migrateur vide les annonces au début d'une exécution, puis, une fois celle-ci terminée, prend les notes et les
nouvelles des migrations qui sont allées jusqu'au bout, ni sautées ni en échec :

| L'exécution | Ce qui est annoncé | Ce qui attend |
|---|---|---|
| vers le haut, réussie | ce qui attendait, puis chaque migration allée jusqu'au bout, dans l'ordre des versions | plus rien |
| vers le haut, échouée, pas en tout ou rien | rien | en plus, les migrations exécutées avant l'échec, qui restent |
| vers le haut ou vers le bas, échouée, en tout ou rien | rien : tout a été annulé | ce qui attendait |
| vers le bas, réussie | ce que les méthodes `down()` annoncent elles-mêmes | ce qui attendait, sans les migrations annulées |
| vers le bas, échouée, pas en tout ou rien | rien | ce qui attendait, sans les migrations annulées avant l'échec |
| `--dry-run` | rien | ce qui attendait |

## Ce qui attend après une exécution échouée

Un déploiement qui échoue à sa troisième migration n'annonce rien ; repris, il annonce toutes ses migrations ensemble.
Chaque migration est annoncée une seule fois : si elle a été exécutée de nouveau, ce qu'elle dit maintenant remplace ce
qu'elle avait laissé.

`DbalPendingAnnouncements` garde ce qui attend dans la table `phil_migration_pending`, en JSON, car chaque déploiement
peut avoir son propre dossier ou son propre conteneur. La table est créée par la première exécution échouée qui laisse
des annonces, et supprimée dès que rien n'attend : `doctrine:schema:validate` et `doctrine:migrations:diff` ne la voient
qu'entre les deux. Ne gardez pas le `DROP TABLE phil_migration_pending` que `diff` écrirait alors.

`beside()` ouvre une connexion à elle, avec les paramètres et les middlewares de celle des migrations, dont une migration
échouée peut laisser la transaction ouverte ou mal comptée. Une base SQLite en mémoire partage la connexion donnée. Un
fichier SQLite n'a qu'un écrivain à la fois : quand une migration échouée laisse sa transaction ouverte, rien ne peut être
gardé, et le journal le dit. Une `wrapperClass` n'est pas reprise ; une application dont l'enveloppe choisit la base de
données donne au constructeur une connexion vers la bonne.

Quand toutes les migrations ont déjà été exécutées, Doctrine Migrations s'arrête avant le migrateur, avec ou sans
`--allow-no-migration`, et un plan vide donné au migrateur ne change rien non plus : ce qui attend reste, et part avec la
prochaine exécution vers le haut qui exécute une migration.

Une panne en gardant ou en prenant ce qui attend est journalisée comme une erreur et ne change rien à l'exécution :
l'erreur de la migration demeure, et une exécution réussie reste une réussite. Ce qui n'a pas pu être pris n'est pas
envoyé et attend la prochaine exécution. Un processus tué pendant une exécution ne garde rien de celle-ci.

Une note qu'apportent plusieurs migrations de l'exécution n'est annoncée qu'une fois dans chaque locale, à sa première
place ; les autres notes gardent leur ordre. Deux notes sont les mêmes quand elles ne diffèrent que par les espaces qui
les entourent : `'* Libraries updated. '` et `'* Libraries updated.'` ne sont annoncées qu'une fois. Une note écrite en
français et en anglais par une migration, et seulement en français par une autre, est annoncée une fois en français et
une fois en anglais. Une nouvelle n'est annoncée qu'une fois de la même façon, quand son titre, ses lignes, chacune
sans les espaces qui l'entourent, et son adresse sont les mêmes.

Une région lit ce qui est écrit dans sa langue : une note en `fr` seulement est annoncée en `fr_CA`, et une note écrite
dans les deux y est annoncée avec ses mots de `fr_CA`. Rien d'autre n'est lu à la place : ni `fr_CA` pour `fr`, ni
`fr_FR` pour `fr_CA`, ni l'anglais. Deux canaux d'un même transport, l'un en `fr` et l'autre en `fr_CA`, annoncent donc
la même note deux fois : n'en gardez qu'un.

L'annonce vient après que Doctrine a validé, de sorte qu'une migration annoncée est une migration conservée. Ce qui
attendait est oublié juste avant l'envoi, pour ne jamais partir deux fois.

## Canaux

| Type | Nature | Rôle |
|---|---|---|
| `Channel` | `final readonly class` | Où et comment une version est annoncée |
| `Content` | enum | `Notes` ou `News` |
| `Announcer` | `final readonly class` | Annonce une version sur chaque canal |
| `Publisher` | interface | Envoie un message sur un transport |
| `ChatterPublisher` | `final readonly class` | Publie par le chatter de `symfony/notifier` |

| Argument de `Channel` | Valeur par défaut | Rôle |
|---|---|---|
| `transport` | | Le transport de chatter, tel que le nomme `symfony/notifier` |
| `locale` | | La locale dans laquelle l'annonce est lue ; une note ou une nouvelle qui n'y est pas écrite est lue dans sa langue, `fr` pour `fr_CA`, et omise si elle n'est dans aucune des deux |
| `content` | `Content::Notes` | Les notes de version, ou les nouvelles |
| `title` | `''` | Le titre du premier message ; aucun s'il est vide |
| `continued` | `''` | Le titre des messages qui suivent ; aucun s'il est vide |
| `heading` | `'{title}'` | La ligne d'une nouvelle qui contient son titre |
| `link` | `'{url}'` | La ligne qui contient son URL ; aucune si elle est vide ou si la nouvelle n'a pas d'URL |
| `maxLength` | `2000` | Le message le plus long, en caractères : 2000 sur Discord ; au moins 100 |

Un titre occupe au plus la moitié d'un message. `{counter}` dans `title` ou `continued` devient ` (2/3)` quand la
version prend plus d'un message, et rien quand elle en prend un seul.

Un message qui ne peut pas être envoyé ne retient pas les suivants : le reste du canal et les autres canaux sont quand
même informés, et les migrations, déjà exécutées, restent. Le journal reçoit une erreur par canal, qui dit combien de
messages manquent, sur combien, et pourquoi.

## Comment les messages sont coupés

Les lignes d'un canal sont réunies, une par ligne, tant que le message, titre et ligne vide compris, tient dans
`maxLength` ; la ligne suivante commence le message suivant. Une ligne trop longue à elle seule est coupée à sa dernière
espace qui tient, ou au milieu d'un mot quand il n'y en a aucune. La place qu'occupe un titre est comptée avec son
compteur, de sorte qu'une version de dix messages fait de la place pour ` (10/10)`. Les longueurs se comptent en
caractères, jamais en octets.
