<!-- phil-dev source-sha256=4916e0903731d6d9bff85a89fc80f2e51f107d141f9fe3e66ee7d33b0827dae1 -->
# phil/live-chat

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/live-chat/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/live-chat)

**Clavardage en direct entre les visiteurs d'un site et son équipe, sur phil/conversation-bundle : une file, des agents
qui prennent et se passent les clavardages, des heures d'ouverture, et des transcriptions sur demande.**

phil/live-chat permet à un visiteur d'écrire à l'équipe d'un site sans compte. Le visiteur ouvre un **clavardage** avec
un premier message et, s'il le veut, un nom ; la bibliothèque le nomme par un participant qui lui est propre,
`visitor-` suivi d'un ULID, et lui remet un **jeton** qui le laisse revenir, gardé seulement en empreinte. Le
clavardage attend dans la **file** jusqu'à ce qu'un **agent** le prenne ; cet agent seul y écrit, le **transfère** à un
autre agent ou le **ferme**. Les messages sont ceux d'une conversation de `phil/conversation-bundle`, scellés au repos ;
les notifications et les mises à jour Mercure du bundle les suivent.

- Hors des heures que donne une **disponibilité** — les heures d'ouverture de `phil/opening-hours`, un interrupteur sur
  la page de l'équipe —, un clavardage passe au **relais hors ligne**, le service d'assistance de l'application, et
  reste dans la file.
- La file, les clavardages qu'un agent mène à la fois et les transcriptions envoyées par clavardage sont bornés.
- Un clavardage ouvert où personne n'écrit pendant trente minutes se ferme ; un clavardage fermé est retiré après
  trente jours, et rendu pour que l'application efface son visiteur des conversations.
- Le visiteur peut demander la **transcription** par courriel, trois fois par clavardage au plus ; l'adresse sert à ce
  message et n'est jamais gardée. La transcription ne nomme aucun agent.
- Chaque changement d'un clavardage est gardé sur la version d'où il part : deux agents ne prennent jamais le même
  clavardage.

C'est une bibliothèque PHP sur `phil/conversation-bundle`, `psr/clock`, `psr/event-dispatcher` et `symfony/uid`. Les
clavardages vivent dans un magasin derrière une interface, en mémoire pour les tests et les scripts. Elle ne garde
aucun état entre deux appels et tourne dans un worker. Le widget, les pages de l'équipe, la table de la base de données
et l'envoi des courriels appartiennent à l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Un visiteur ouvre un clavardage sans compte, son nom facultatif, et revient avec un jeton gardé en empreinte | Implémenté et testé |
| La file, la plus ancienne demande en tête et bornée ; un agent prend un clavardage et rejoint sa conversation | Implémenté et testé |
| L'agent qui tient un clavardage y écrit, le transfère ou le ferme ; un nombre borné de clavardages par agent | Implémenté et testé |
| Des changements gardés sur la version d'où ils partent, repris trois fois | Implémenté et testé |
| La disponibilité et le relais hors ligne, derrière deux ports | Implémenté et testé |
| Le relais hors ligne vers `phil/helpdesk-bundle` : la conversation du clavardage adoptée comme demande, sans rien recopier | Implémenté et testé |
| Les clavardages inactifs fermés, les clavardages fermés retirés après leur rétention | Implémenté et testé |
| Les transcriptions, en texte brut, envoyées par courriel un nombre borné de fois, l'adresse jamais gardée ; avec une cible de fuzz | Implémenté et testé |
| Le nom du visiteur nettoyé et borné, avec une cible de fuzz | Implémenté et testé |
| Des événements par identifiants seulement ; un magasin en mémoire | Implémenté et testé |
| Un bundle Symfony : magasin Doctrine, widget chargé à la demande du visiteur, pages de l'équipe, sujets Mercure | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Clavardages](doc/fr/chats.md) | Ce que contient un clavardage, ses statuts, le visiteur et le jeton, les agents, les limites et la transcription. |
| [Intégrer une fonctionnalité](doc/fr/integrating.md) | Le widget, la page de l'équipe, les heures d'ouverture, le service d'assistance, le courriel de transcription, les tâches planifiées et la vie privée. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests et les cibles de fuzz du paquet, et comment tester du code qui se sert du clavardage. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/live-chat
```

```php
use Phil\LiveChat\InMemoryLiveChatStore;
use Phil\LiveChat\LiveChat;
use Symfony\Component\Clock\NativeClock;

$chat = new LiveChat($conversations, new InMemoryLiveChatStore(), new NativeClock());

$pass = $chat->start('Is the shop open on Sunday?', 'Ada');   // kept in the visitor's session
$chat->take($pass->chat, 'agent-4');
$chat->agentSay($pass->chat, 'agent-4', 'Yes, from noon to five.');
$chat->visitorThread($pass->chat, $pass->token);              // both messages
$chat->close($pass->chat, 'agent-4');
```

`$conversations` est le service `Conversations` de `phil/conversation-bundle`.

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-filter`, `ext-mbstring` et `ext-sodium`, et `phil/conversation-bundle` ;
`phil/helpdesk-bundle` pour le relais au service d'assistance.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
