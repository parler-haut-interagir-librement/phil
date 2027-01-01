<!-- phil-dev source-sha256=5e6a6fa5d369c701804ebd12c6f9e4b388811037c5f5f117ceb4b3509df9af31 -->
# Stockage

Le bundle conserve ses données dans des tables d'une connexion Doctrine DBAL, sur PostgreSQL, MySQL, MariaDB ou SQLite.
Les instants sont des horodatages Unix.

| Table | Contient |
|---|---|
| `phil_newsletter_list` | Les listes, par site et clé |
| `phil_newsletter_subscriber` | Les abonnés : adresse, identifiant externe, état, dates, rebonds souples, dernière action et message qui lui a demandé de rester |
| `phil_newsletter_membership` | La place de chaque abonné sur chaque liste |
| `phil_newsletter_campaign` | Les campagnes, avec leur auteur et leur approbation |
| `phil_newsletter_campaign_editor` | Qui a modifié chaque campagne : une ligne par campagne et identifiant d'utilisateur |
| `phil_newsletter_link` | Les liens que suit chaque campagne, par indice |
| `phil_newsletter_delivery` | Une ligne par message à un abonné, avec l'exécution d'envoi qui l'a mis en file |
| `phil_newsletter_template` | Les gabarits des administrateurs et des membres ; un gabarit partagé a un site vide |
| `phil_newsletter_click` | Les clics de chaque lien, dans un total |
| `phil_newsletter_recipient_click` | Les clics par destinataire, pour les campagnes qui l'ont choisi |
| `phil_newsletter_unsubscribe_reason` | Les raisons de partir, un total par site, liste, raison et jour |
| `phil_newsletter_suppression` | Les adresses supprimées, sous forme d'empreintes à clé |
| `phil_newsletter_send_run` | Une ligne par tentative d'envoi d'une campagne : son profil d'expéditeur, sa mise en page, son état, ses comptes et ses dates |
| `phil_newsletter_soft_bounce` | Les rebonds souples déjà comptés : l'abonné, et une empreinte du message dont chacun parle |
| `phil_newsletter_consent` | La preuve des consentements : une ligne par changement, l'adresse sous forme d'empreinte à clé |

```php
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;

$schema = NewsletterSchema::configure($schema);
```

`configure()` ajoute les tables qu'un schéma n'a pas, et les colonnes et les index que ses tables de l'infolettre n'ont
pas. Avec DoctrineBundle et l'ORM, `NewsletterSchemaListener` les ajoute au schéma que l'ORM génère pour la connexion du
bundle, et `doctrine:migrations:diff` écrit la migration. Sans l'ORM, une migration compare le schéma introspecté au même
schéma configuré :

```php
$manager = $connection->createSchemaManager();
$manager->migrateSchema(NewsletterSchema::configure($manager->introspectSchema(), $connection->getDatabasePlatform()));
```

Une colonne qu'une version ajoute à une table existante accepte un null, pour qu'elle soit ajoutée à une table qui
contient des lignes.

## Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare. Une adresse ne tient pas compte de la casse par sa clé
: `Subscriber::keyOf()` la rogne et la met en minuscules avant de la stocker ou de la chercher, pour que
`Ann@Example.com` et `ann@example.com` soient un seul abonné. Les accents sont une autre affaire : `muller@example.com`
et `müller@example.com` sont deux boîtes aux lettres, et une collation qui ignore les accents n'en ferait qu'une. Les
sites, les clés et les identifiants sont comparés tels qu'ils sont écrits : le site `Acme` n'est pas `acme`.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_newsletter_list` | `id`, `site`, `list_key` |
| `phil_newsletter_subscriber` | `id`, `site`, `email_key`, `external_id` |
| `phil_newsletter_membership` | `subscriber_id`, `list_id`, `pending_external_id` |
| `phil_newsletter_campaign` | `id`, `site`, `list_id` |
| `phil_newsletter_campaign_editor` | `campaign_id`, `editor` |
| `phil_newsletter_link` | `campaign_id`, `url_hash` |
| `phil_newsletter_delivery` | `id`, `subscriber_id`, `campaign_id`, `run_id` |
| `phil_newsletter_template` | `site`, `template_key` |
| `phil_newsletter_click` | `campaign_id` |
| `phil_newsletter_recipient_click` | `subscriber_id`, `campaign_id` |
| `phil_newsletter_unsubscribe_reason` | `site`, `list_id` |
| `phil_newsletter_suppression` | `site`, `email_hash` |
| `phil_newsletter_send_run` | `id`, `campaign_id` |
| `phil_newsletter_soft_bounce` | `subscriber_id`, `notice_hash` |
| `phil_newsletter_consent` | `id`, `site`, `email_hash`, `list_id` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la
plateforme de la connexion : la collation par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents.
Les collations par défaut de PostgreSQL sont déterministes, égales seulement quand les octets le sont, et SQLite compare
les octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.10

Les tables `phil_newsletter_membership`, `phil_newsletter_delivery` et `phil_newsletter_recipient_click` gagnent chacune
un index, par lequel se trouve ce qui expire. `phil_newsletter_delivery` gagne aussi la colonne `claimed_at`, le moment
où un *worker* a pris le message, et l'index `phil_newsletter_delivery_i4` (`status`, `claimed_at`).
`phil_newsletter_consent` gagne `list_name`, le nom de la liste au moment de chaque preuve, null pour les preuves déjà
là. `phil_newsletter_subscriber` gagne `acted_at`, le moment où la personne a fait quelque chose elle-même pour la
dernière fois, null pour celles déjà là, `stay_asked_at`, et l'index `phil_newsletter_subscriber_i1` (`stay_asked_at`).
`doctrine:migrations:diff` écrit la migration ; aucune ligne ne change. **Migrez avant que la nouvelle version tourne**,
sur les serveurs web comme dans les *workers* : les deux lisent et écrivent les nouvelles colonnes. Un envoi laissé à `sending` par un ancien *worker* est clos un
jour après sa création. Sur une grande table de PostgreSQL, `CREATE INDEX` retient les écritures : choisissez un moment
calme, ou écrivez-le avec `CONCURRENTLY`, hors transaction.

**La première purge supprime chaque inscription demandée il y a plus de 30 jours et jamais confirmée, et
les messages et les clics de chaque personne de plus de 13 mois.** Pour les garder, réglez
`confirmation.expire_after: null` et `retention.recipients: null` avant la mise à jour.

### Mise à niveau depuis 0.9

Avant la 0.10, les tables que `doctrine:migrations:diff` créait sur MySQL et MariaDB gardaient la collation par défaut
de la connexion, car l'écouteur de schéma ne donnait pas la plateforme : les clés ignoraient la casse et les accents.
`doctrine:migrations:diff` écrit maintenant la migration qui amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la
avec `doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. MySQL réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Les valeurs ne font que se
distinguer davantage : chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire pour la collation.

Sans l'ORM, amenez chaque table à ses nouvelles colonnes dans une migration de l'application :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;

$manager = $connection->createSchemaManager();
$tables = NewsletterSchema::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**Ce que la collation avait déjà confondu reste à réparer.** Une personne qui s'est abonnée avec `muller@example.com`
après `müller@example.com` a été prise pour cette dernière : rien n'a été écrit pour son adresse, aucune erreur n'a été
levée, et rien dans les tables ne le dit. Cherchez-la dans les formulaires ou les journaux de l'application, et
demandez-lui de s'abonner de nouveau. Un compte dont l'identifiant ne différait d'un autre que par la casse ou les
accents a pu être lié à l'abonnement de l'autre : vérifiez l'`external_id` de ces comptes. Avec `approval.four_eyes`, la
deuxième de deux telles personnes à modifier une campagne n'était pas gardée, et pouvait approuver la campagne qu'elle
avait modifiée : revoyez les campagnes approuvées avant la migration.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les identifiants externes avec leur longueur, et
compte pour une seule deux personnes qui ne diffèrent que par ces espaces parmi celles qui ont modifié une campagne. Si
une campagne contient les deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne de la table ;
trouvez-les avant, supprimez celle qui a les espaces, puis relancez-la :

```sql
SELECT campaign_id, RTRIM(editor) FROM phil_newsletter_campaign_editor
GROUP BY campaign_id, BINARY RTRIM(editor), RTRIM(editor) HAVING COUNT(*) > 1;
```

### Mise à niveau depuis 0.8

La version 0.9 ajoute les tables `phil_newsletter_consent`, `phil_newsletter_soft_bounce` et
`phil_newsletter_campaign_editor`, vides, et les colonnes `sender_profile`, `layout` et `asked_at` de
`phil_newsletter_send_run`, `approved_layout` de `phil_newsletter_campaign` et `pending_external_id` de
`phil_newsletter_membership`, qui acceptent un null. Avec l'ORM, `doctrine:migrations:diff` écrit la
migration ; sans lui, `migrateSchema()` ci-dessus le fait.

Les exécutions déjà là ne gardent aucun profil : elles comptent sous celui que nomme aujourd'hui leur campagne ou leur
liste, comme avant. Pour leur donner le leur, exécutez ceci après la migration et **avant qu'une liste ou une campagne
change de profil** :

```sql
UPDATE phil_newsletter_send_run SET sender_profile = (
    SELECT COALESCE(c.sender_profile, l.sender_profile)
    FROM phil_newsletter_campaign c LEFT JOIN phil_newsletter_list l ON l.id = c.list_id
    WHERE c.id = phil_newsletter_send_run.campaign_id
) WHERE sender_profile IS NULL;
```

### Mise à niveau depuis 0.2

La version 0.3 ajoute la table `phil_newsletter_send_run`, les colonnes `author`, `approved_by` et `approved_at` de
`phil_newsletter_campaign`, et la colonne `run_id` de `phil_newsletter_delivery` avec l'index
`phil_newsletter_delivery_i2` (`run_id`, `status`, `id`). Chaque nouvelle colonne accepte un null : les lignes déjà là
gardent la leur, comme des campagnes sans auteur ni approbation et des envois sans exécution d'envoi. Avec l'ORM,
`doctrine:migrations:diff` écrit la migration ; sans lui, `migrateSchema()` ci-dessus le fait, sur MySQL, MariaDB,
PostgreSQL et SQLite. Les deux sont testés sur MySQL 8.4 et PostgreSQL 17 à partir des tables de 0.2 qui contiennent des
lignes.

Une campagne de 0.2 qui est un brouillon ou qui est planifiée attend son approbation sous `approval.required`, activé
par défaut : approuvez-la, ou mettez `approval.required: false` pour envoyer sans elle. Voir
[Mise à niveau vers 0.3](campaigns.md#mise-à-niveau-vers-03).

### Mise à niveau depuis 0.1

Les tables d'une installation 0.1 sur MySQL ou MariaDB gardaient la collation de la connexion, et aucune version avant
la 0.10 n'écrivait la migration qui la change : voir [Mise à niveau depuis 0.9](#mise-à-niveau-depuis-09).

Un envoi et une exécution d'envoi sont chacun créés par une insertion qui laisse en paix une ligne du même identifiant —
`ON CONFLICT DO NOTHING` sur PostgreSQL, `INSERT IGNORE` sur MySQL et MariaDB, `INSERT OR IGNORE` sur SQLite —, de sorte
qu'une campagne met en file un message par abonné et garde une exécution de chaque numéro. Un compte d'une exécution
d'envoi est un seul `UPDATE` qui ajoute à sa colonne, et son état change par un `UPDATE` qui nomme l'état dont il part.
Un compte de clics ou de raisons est l'insertion d'une ligne à zéro si elle n'y est pas, puis un
seul `UPDATE` qui en ajoute un, pour qu'aucun clic ne soit perdu au profit d'un autre au même instant.

Les tables ne contiennent ni adresse IP ni agent utilisateur ; les raisons de partir et les clics dans un total ne
nomment personne. L'auteur, les personnes qui ont modifié une campagne et son approbateur sont des identifiants
d'utilisateur de l'équipe, non d'abonnés.
