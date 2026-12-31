# Installation

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later with its Workflow component, Doctrine DBAL 4 with DoctrineBundle, and
phil/conversation-bundle, installed and configured with its key management service and
the blocks between members of phil/user-blocks-bundle — see its installation guide. For
the pages: Twig, Symfony UX Twig Component, Routing, Symfony Security's CSRF protection, and the recipes `Button`,
`Badge`, `Input`, `Select` and `Textarea` of the kit. Optional: Symfony Security, for the agents named by role;
the Doctrine ORM, for the table added to the schema it generates; EasyAdminBundle with `twig/extra-bundle`;
`phil/notifications-bundle` and `phil/privacy-bundle`.

## Enabling the bundle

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

## The recipe

The Flex recipe of the bundle registers it in `config/bundles.php`, writes `config/packages/phil_helpdesk.yaml`, with
one queue, `general`, whose agents hold `ROLE_SUPPORT`, and imports the pages of the requesters under `/help` and the
desk of the agents under `/support-desk` in `config/routes/phil_helpdesk.yaml`. The recipe lives in the recipes
repository of PHIL, read once the application lists that repository in `extra.symfony.endpoint`; without it, register
the bundle and write the configuration by hand.

## The tables

The bundle keeps three tables through DBAL, `phil_helpdesk_ticket`, `phil_helpdesk_mail` and `phil_helpdesk_agent`, on
the connection `phil_helpdesk.connection` names. With the Doctrine ORM, they are added to the schema it generates for
that connection, so that the application's migrations create them, beside the tables of the conversations:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, `HelpdeskTables::configure()` adds them to a `Schema`, each one it lacks, as
`ConversationTables::configure()` does for the conversations. Give it the platform as its second argument: on MySQL and
MariaDB, the requesters, the assignees and the agents then compare byte by byte, as the participants of the conversations
do; without it, their default collation takes `alice`, `Alice` and `álice` for one person.

Keep the tables on the connection of the conversations, `phil_conversation.connection`. On two connections, a mail
and its answer, or a move and the departure of the agents, are no longer kept together: a failure between the two leaves
one without the other.

| Column | Holds |
|---|---|
| `conversation_id` | The conversation the request is, its primary key |
| `queue` | The name of its queue |
| `status` | Its place in the workflow: `new`, `open`, `waiting`, `resolved` or `closed` |
| `requester` | The identifier of its requester, null once their data is erased |
| `assignee` | The identifier of its agent, or null |
| `opened_at`, `updated_at`, `closed_at` | When it was opened, last changed and closed, in UTC |

`phil_helpdesk_mail`, the request each email belongs to:

| Column | Holds |
|---|---|
| `message_id` | The `Message-ID` of the mail, without angle brackets and in lowercase, its primary key |
| `conversation_id` | The request it belongs to |
| `noted_at` | When it was noted, in UTC |

`phil_helpdesk_agent`, the agents the help desk brought into the conversation of each request, whom it takes out again:

| Column | Holds |
|---|---|
| `conversation_id` | The request; with `agent`, the primary key |
| `agent` | The identifier of the agent |

## Upgrading from 0.5.0

A canned reply is read before it is sent, on a page of its own, `phil_helpdesk_canned_reply`. An application that imports
`config/routes_agents.php` has nothing to do; one that declares the agents' routes by hand adds it. A form or a script
that posts `canned_reply` alone is sent to that page, and sends nothing until `canned_reply_read` gives the fingerprint
of the text.

## Upgrading from 0.4

On MySQL and MariaDB, `requester` and `assignee` take the `utf8mb4_bin` collation. `doctrine:migrations:diff` writes the
migration; without the ORM, run it by hand:

```sql
ALTER TABLE phil_helpdesk_ticket
    MODIFY requester VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    MODIFY assignee VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
```

The statement rewrites the table, which takes no writes meanwhile. No row changes, but an erasure made before it may have
taken the requests of someone whose identifier differs only by case or accents: their `requester` or `assignee` is null,
and only a backup says who it was. On PostgreSQL and SQLite, there is nothing to run.

## Upgrading from 0.3

The migration creates `phil_helpdesk_agent`, empty. Fill it in the same migration with the agents of the requests
answered already, or they stay in the conversations when their request moves:

```sql
INSERT INTO phil_helpdesk_agent (conversation_id, agent)
SELECT t.conversation_id, p.participant
FROM phil_helpdesk_ticket t
INNER JOIN phil_conversation_participant p ON p.conversation_id = t.conversation_id
WHERE p.left_at IS NULL AND (t.requester IS NULL OR p.participant <> t.requester);
```

Every participant but the requester is taken for an agent. When conversations started elsewhere were adopted as
requests, a group or a live chat, review the rows of their other participants, who would leave with the agents.

The query takes no one out: a request moved before the upgrade keeps the agents of its former queue until it moves
again. Call `releaseAgent()` once for each of them, and for each agent who lost a role — see
[Requests](requests.md#the-agents).

## The routes

```yaml
# config/routes/phil_helpdesk.yaml
phil_helpdesk:
    resource: '@PhilHelpdeskBundle/config/routes.php'
    prefix: /help

phil_helpdesk_agents:
    resource: '@PhilHelpdeskBundle/config/routes_agents.php'
    prefix: /support-desk
```

Put both prefixes behind the application's firewall: without a signed-in participant, the pages are denied, and the desk
is denied to someone who works no queue.

## EasyAdmin

With EasyAdminBundle registered, the desk is also grafted on every dashboard, through `#[AdminRoute]`, under routes
EasyAdmin names after the dashboard's — `admin_helpdesk_desk` under a dashboard whose route is `admin` — and rendered in
its layout. The pages call the same services as outside the back office. The dashboard's menu links to it:

```php
use Phil\HelpdeskBundle\Infrastructure\EasyAdmin\HelpdeskAdmin;

public function configureMenuItems(): iterable
{
    yield HelpdeskAdmin::menuItem('admin');
}
```

The application imports `routes_agents.php` only if it wants the desk outside the back office too.

## The recipes of the kit

The pages draw their buttons, statuses, fields and text areas with the recipes of the kit, installed by the Symfony UX
Toolkit and used as they are:

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in button badge input select textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

The bundle reads the components subdirectory of the Toolkit's configuration; `phil_helpdesk.kit_subdirectory` names
another.
