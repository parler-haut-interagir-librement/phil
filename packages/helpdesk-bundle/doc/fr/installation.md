<!-- phil-dev source-sha256=fb943f4502bb873518d646d051916c4bfa392f09f178b3d66868f3aca143fbff -->
# Installation

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente avec son composant Workflow, Doctrine
DBAL 4 avec DoctrineBundle, et phil/conversation-bundle, installé et configuré avec son service de gestion de clés
et les blocages entre membres de phil/user-blocks-bundle — voyez son guide d'installation. Pour les pages : Twig, Symfony UX Twig Component, Routing, la protection CSRF de Symfony
Security, et les recettes `Button`, `Badge`, `Input`, `Select` et `Textarea` du kit. Facultatifs : Symfony
Security, pour les agents nommés par rôle ; l'ORM Doctrine, pour la table ajoutée au schéma qu'il génère ;
EasyAdminBundle avec `twig/extra-bundle` ; `phil/notifications-bundle` et `phil/privacy-bundle`.

## Activer le bundle

```sh
composer require phil/helpdesk-bundle
```

```php
// config/bundles.php
return [
    // …
    Phil\ConversationBundle\PhilConversationBundle::class => ['all' => true],
    Phil\HelpdeskBundle\PhilHelpdeskBundle::class => ['all' => true],
];
```

## La recette

La recette Flex du bundle l'enregistre dans `config/bundles.php`, écrit `config/packages/phil_helpdesk.yaml`, avec une
file, `general`, dont les agents détiennent `ROLE_SUPPORT`, et importe les pages des demandeurs sous `/help` et le
bureau des agents sous `/support-desk` dans `config/routes/phil_helpdesk.yaml`. La recette se trouve dans le dépôt de
recettes de PHIL, lu une fois que l'application inscrit ce dépôt dans `extra.symfony.endpoint` ; sans cela,
enregistrez le bundle et écrivez la configuration à la main.

## Les tables

Le bundle garde trois tables par DBAL, `phil_helpdesk_ticket`, `phil_helpdesk_mail` et `phil_helpdesk_agent`, sur la
connexion que nomme `phil_helpdesk.connection`. Avec l'ORM Doctrine, elles sont ajoutées au schéma qu'il génère pour
cette connexion, de sorte que les migrations de l'application les créent, à côté des tables des conversations :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, `HelpdeskTables::configure()` les ajoute à un `Schema`, chacune qui lui manque, comme
`ConversationTables::configure()` le fait pour les conversations. Donnez-lui la plateforme en second argument : sous
MySQL et MariaDB, les demandeurs, les responsables et les agents se comparent alors octet par octet, comme les
participants des conversations ; sans elle, leur collation par défaut prend `alice`, `Alice` et `álice` pour une seule
personne.

Gardez les tables sur la connexion des conversations, `phil_conversation.connection`. Sur deux connexions, un courriel
et sa réponse, ou un déplacement et le départ des agents, ne sont plus gardés ensemble : un échec entre les deux laisse
l'un sans l'autre.

| Colonne | Contenu |
|---|---|
| `conversation_id` | La conversation que la demande est, sa clé primaire |
| `queue` | Le nom de sa file |
| `status` | Sa place dans le workflow : `new`, `open`, `waiting`, `resolved` ou `closed` |
| `requester` | L'identifiant de son demandeur, nul une fois ses données effacées |
| `assignee` | L'identifiant de son agent, ou nul |
| `opened_at`, `updated_at`, `closed_at` | Quand elle a été ouverte, changée en dernier et fermée, en UTC |

`phil_helpdesk_mail`, la demande à laquelle appartient chaque courriel :

| Colonne | Contenu |
|---|---|
| `message_id` | Le `Message-ID` du courriel, sans chevrons et en minuscules, sa clé primaire |
| `conversation_id` | La demande à laquelle il appartient |
| `noted_at` | Quand il a été noté, en UTC |

`phil_helpdesk_agent`, les agents que le service d'assistance a fait entrer dans la conversation de chaque demande, et
qu'il en fait sortir :

| Colonne | Contenu |
|---|---|
| `conversation_id` | La demande ; avec `agent`, la clé primaire |
| `agent` | L'identifiant de l'agent |

## Mettre à niveau depuis la 0.5.0

Une réponse type est lue avant d'être envoyée, sur sa propre page, `phil_helpdesk_canned_reply`. Une application qui
importe `config/routes_agents.php` n'a rien à faire ; celle qui déclare les routes des agents à la main l'ajoute. Un
formulaire ou un script qui soumet `canned_reply` seul est renvoyé vers cette page, et n'envoie rien tant que
`canned_reply_read` ne donne pas l'empreinte du texte.

## Mettre à niveau depuis la 0.4

Sous MySQL et MariaDB, `requester` et `assignee` prennent la collation `utf8mb4_bin`. `doctrine:migrations:diff` écrit la
migration ; sans l'ORM, exécutez-la à la main :

```sql
ALTER TABLE phil_helpdesk_ticket
    MODIFY requester VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    MODIFY assignee VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
```

L'instruction réécrit la table, qui ne prend aucune écriture pendant ce temps. Aucune ligne ne change, mais un effacement
fait avant elle a pu toucher les demandes d'une personne dont l'identifiant ne diffère que par la casse ou les accents :
leur `requester` ou leur `assignee` est nul, et seule une sauvegarde dit qui c'était. Sous PostgreSQL et SQLite, il
n'y a rien à exécuter.

## Mettre à niveau depuis la 0.3

La migration crée `phil_helpdesk_agent`, vide. Remplissez-la dans la même migration avec les agents des demandes déjà
répondues, sinon ils restent dans les conversations quand leur demande est déplacée :

```sql
INSERT INTO phil_helpdesk_agent (conversation_id, agent)
SELECT t.conversation_id, p.participant
FROM phil_helpdesk_ticket t
INNER JOIN phil_conversation_participant p ON p.conversation_id = t.conversation_id
WHERE p.left_at IS NULL AND (t.requester IS NULL OR p.participant <> t.requester);
```

Chaque participant autre que le demandeur est pris pour un agent. Quand des conversations commencées ailleurs ont été
adoptées comme demandes, un groupe ou un clavardage, relisez les lignes de leurs autres participants, qui partiraient
avec les agents.

La requête ne fait sortir personne : une demande déplacée avant la mise à niveau garde les agents de son ancienne file
jusqu'à son prochain déplacement. Appelez `releaseAgent()` une fois pour chacun d'eux, et pour chaque agent qui a perdu
un rôle — voyez [Demandes](requests.md#les-agents).

## Les routes

```yaml
# config/routes/phil_helpdesk.yaml
phil_helpdesk:
    resource: '@PhilHelpdeskBundle/config/routes.php'
    prefix: /help

phil_helpdesk_agents:
    resource: '@PhilHelpdeskBundle/config/routes_agents.php'
    prefix: /support-desk
```

Placez les deux préfixes derrière le pare-feu de l'application : sans participant connecté, les pages sont refusées, et
le bureau est refusé à une personne qui ne travaille aucune file.

## EasyAdmin

Avec EasyAdminBundle enregistré, le bureau est aussi greffé sur chaque tableau de bord, par `#[AdminRoute]`, sous des
routes qu'EasyAdmin nomme d'après celles du tableau de bord — `admin_helpdesk_desk` sous un tableau de bord dont la
route est `admin` — et son rendu est produit dans sa mise en page. Les pages appellent les mêmes services qu'hors de
l'interface d'administration. Le menu du tableau de bord y renvoie :

```php
use Phil\HelpdeskBundle\Infrastructure\EasyAdmin\HelpdeskAdmin;

public function configureMenuItems(): iterable
{
    yield HelpdeskAdmin::menuItem('admin');
}
```

L'application n'importe `routes_agents.php` que si elle veut aussi le bureau hors de l'interface d'administration.

## Les recettes du kit

Les pages dessinent leurs boutons, leurs statuts, leurs champs et leurs zones de texte avec les recettes du kit,
installées par le Symfony UX Toolkit et employées telles quelles :

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in button badge input select textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

Le bundle lit le sous-répertoire des composants dans la configuration du Toolkit ; `phil_helpdesk.kit_subdirectory` en
nomme un autre.
