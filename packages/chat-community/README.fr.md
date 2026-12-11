<!-- phil-dev source-sha256=5a55b41033d1623e62ba2aefb85d1d79687f3d21a873912b3da870d5e5f383eb -->
# phil/chat-community

**Relie une communauté à un service de clavardage, Discord d'abord : rôles liés, rôles du serveur par correspondance, événements reflétés dans un seul sens, annonces qui ne notifient personne par défaut.**

phil/chat-community est une bibliothèque PHP.

Un site communautaire et son serveur de clavardage restent accordés sans robot à l'écoute toute la journée. Le site est
la source de vérité : il dit qui sont ses membres et ce qu'ils ont obtenu, il publie ses événements et ses annonces, et
le service de clavardage les montre. Rien de ce qui s'écrit sur le service ne revient au site.

Les rôles liés permettent à l'administration du serveur de faire des rôles sur ce que le site sait : membre depuis un
an, un niveau de confiance, une adhésion active, un nombre de badges, l'organisation. Le site déclare ces critères, cinq
au plus, et pousse les valeurs de chaque membre quand il relie son compte et chaque fois que l'une change ; les valeurs
viennent de l'application, jamais d'une dépendance de ce paquet vers ses niveaux de confiance ou ses adhésions.

Les rôles du site correspondent à des rôles du serveur par une table que le site déclare. Le site donne les rôles du
serveur qu'un membre a obtenus et reprend ceux qu'il n'a plus, parmi les seuls rôles que la table nomme : un rôle donné
à la main sur le serveur n'est jamais touché. Chaque changement est consigné avec son membre, son rôle et son motif, et
peut être défait.

Un événement du site devient un événement du service, dans un lieu extérieur, avec le début et la fin du site. Quand le
site le déplace, le service suit ; quand le site l'annule, le service l'annule, toujours par un geste explicite du
site. Le nombre de membres intéressés revient comme indication, jamais comme inscription.

Les annonces passent par symfony/notifier. Les mentions ne sont jamais tirées du texte : une annonce qui cite
« @everyone » ne notifie personne, et seuls les rôles ou les membres que l'organisation a choisis, ou tout le monde
quand c'est choisi explicitement, sont notifiés. Une annonce peut aussi être silencieuse : visible dans le salon, sans
notification poussée.

Un membre rejoint le serveur depuis le site seulement après y avoir consenti, avec les rôles que ses rôles du site
donnent. Le tableau de modération montre les sanctions en vigueur sur un membre : une exclusion temporaire dont
l'échéance est passée est expirée même quand le service la signale encore, et son échéance va au journal pour les
personnes habilitées. Le widget du serveur — son nom, les présents, son invitation — est lu pour que le site le rende
lui-même, sans script du service.

Tout passe par HTTP : aucun processus ne reste branché à la passerelle du service.

## État

| Partie | État |
|---|---|
| Rôles liés : cinq critères au plus, valeurs de l'application, connexion du membre | Implémenté et testé |
| Rôles du site vers rôles du serveur, dans un seul sens, journalisés et réversibles | Implémenté et testé |
| Événements du site reflétés dans un seul sens, annulation explicite, nombre d'intéressés comme indication | Implémenté et testé |
| Annonces par symfony/notifier, aucune mention tirée par défaut, annonces silencieuses | Implémenté et testé |
| Rejoindre le serveur après consentement ; le tableau de modération ; le widget du serveur | Implémenté et testé |
| L'adaptateur Discord, par la seule API HTTP | Implémenté et testé |
| Un autre adaptateur, comme Slack ou Matrix | Pas commencé |
| Pages, connexion OAuth2 et stockage des jetons et des événements reflétés | À l'application |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, et ce dont l'application Discord a besoin. |
| [Utilisation](doc/fr/usage.md) | Rôles liés, rôles du serveur, événements, annonces, arrivée, tableau de modération. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports que l'application implémente, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son seuil de mutation. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/chat-community symfony/http-client
```

```php
use Phil\ChatCommunity\Application\EventMirror;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAdapter;

$discord = new DiscordAdapter($httpClient, $applicationId, $guildId, $botToken);
$mirror = new EventMirror($discord, $mirroredEvents);

$mirror->mirror(new CommunityEvent('42', 'Game night', 'Public library', $startsAt, $endsAt));
```

## Prérequis

PHP 8.5 ou une version plus récente, avec mbstring ; symfony/notifier 8.2 et son pont Discord ; une implémentation de
symfony/http-client-contracts.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
