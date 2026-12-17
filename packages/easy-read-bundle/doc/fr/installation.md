<!-- phil-dev source-sha256=3b97dec4b415e6a0e429be5218929142445a18b187cb2b349a758203b0e1c098 -->
# Installation

```sh
composer require phil/easy-read-bundle
```

Avec Symfony Flex, la recette enregistre le bundle et copie `config/packages/phil_easy_read.yaml` : le français et
l'anglais dans le formulaire du brouillon, et les approbations de lecteurs qu'exige une version en facile à lire,
laissées à une. Sans Flex,
enregistrez le bundle dans `config/bundles.php` :

```php
Phil\EasyReadBundle\PhilEasyReadBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente et Doctrine DBAL 4.6 ou
une version plus récente. Il installe `phil/easy-read`, `doctrine/dbal`, `symfony/clock`, `symfony/config` et
`symfony/dependency-injection`.

## Les tables

Les versions vivent dans deux tables de la connexion DBAL `default`, sous le préfixe `phil_easy_read_` :

| Table | Ce qu'elle garde |
|---|---|
| `phil_easy_read_version` | Une ligne par version : son contenu, son niveau, sa langue, son public, son texte, l'empreinte de sa source, son auteur, son réviseur et sa déclaration, son statut et ses instants, ses justifications et son retrait. |
| `phil_easy_read_review` | Les relectures de la ronde en cours de chaque version, dans l'ordre où elles ont été données. |

La colonne `validated_slot` garde, pour une version validée seulement, le SHA-256 de son contenu, de son niveau et de
sa langue, sous un index unique : la base refuse une deuxième version validée de la même place, enregistrée par une
relecture concurrente, et le magasin lève `ValidationConflict`. Sur MySQL et MariaDB, les identifiants prennent la
collation `utf8mb4_bin`, pour que `Page-7` et `page-7` restent distincts, et le texte un MEDIUMTEXT.

Avec `doctrine/orm`, le bundle ajoute les deux tables au schéma que génère l'ORM, pour qu'une migration les crée :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-les à partir de `EasyReadTables::configure()`, qui les ajoute à un schéma DBAL pour la plateforme de
la connexion. Le rôle de l'application a besoin de `SELECT`, `INSERT`, `UPDATE` et `DELETE` sur les deux.

## Paquets facultatifs

Chaque partie est branchée quand son paquet est installé, et laissée de côté sinon :

| Paquet | Ce qu'il apporte |
|---|---|
| `doctrine/orm` | Les tables dans le schéma que génère l'ORM. |
| `symfony/form` | `DraftType`, `ReviseType`, `JustificationsType` et `ReviewType`. |
| `symfony/translation` | Les libellés et les erreurs des formulaires, et le titre de la version, en anglais et en français. |
| `twig/twig` | `phil_easy_read_current()`, `phil_easy_read_logo()` et `@PhilEasyRead/version.html.twig`. |
| `phil/privacy-bundle` | Les versions qu'un membre a écrites ou relues dans son export, et son nom retiré par l'effacement. |
