<!-- phil-dev source-sha256=8196b746292650d4b0c3abd700f54435950be73e6713dd17005768c9cbfb865f -->
# phil/user-blocks

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/user-blocks/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/user-blocks)

**Les membres gardent hors de leur chemin les personnes et les sujets indésirables : mettre en sourdine, ignorer ou
bloquer un membre, mettre en sourdine ou ignorer un groupe ou un domaine, et filtrer des mots-clés pour un temps ; le
forum, les messages, les commentaires, les mentions, les réactions et les abonnements lisent les mêmes mesures par un
seul service.**

phil/user-blocks donne à chaque fonctionnalité d'une application une seule réponse à « ce membre veut-il entendre
parler de celui-là ? ». Un membre prend une de trois **mesures** contre un autre membre, chacune contenant la
précédente :

- **sourdine** : plus de notifications de sa part ; son contenu reste visible ;
- **ignorer** : en sourdine, son contenu masqué, ses messages directs refusés ;
- **bloquer** : ignoré, et toute interaction entre les deux refusée, dans les deux sens — réponses, mentions,
  réactions, messages, abonnements, invitations.

Un membre met aussi en sourdine ou ignore un **groupe** — une section de forum, un groupe, un espace, un canal — ou un
**domaine**, qui vaut pour tous les hôtes en dessous : ignorer `example.com` masque les liens vers `news.example.com`.
Et il enregistre des **filtres de mots-clés** : jusqu'à 30 mots ou expressions, comparés sans égard à la casse, comme
mots entiers ou n'importe où, dans les contextes qu'il choisit — fils, discussions, notifications, messages,
profils —, qui montrent le contenu derrière un avertissement nommant le filtre, ou le masquent. Chaque mesure et chaque
filtre dure pour de bon ou jusqu'à un moment que le membre choisit.

La cible n'est jamais avertie. Rien dans la bibliothèque ne rend une mesure publique, et une interaction refusée doit
s'afficher en des mots qui ne disent pas qu'une mesure existe. Le blocage est privé : aucune liste de blocage
partagée.

Les fonctionnalités posent trois questions : **ce membre peut-il faire cela envers celui-là** (`canInteract()`),
**lesquels de ces destinataires avertir** (`recipientsToNotify()`, trois lectures du magasin pour jusqu'à mille
destinataires), et **comment ce membre voit-il chaque élément de cette page** (`viewerFilter()`, compilé une fois par
requête, puis un verdict par élément : montré, derrière un avertissement ou masqué, avec la raison).

C'est une bibliothèque PHP pure, bâtie sur `psr/clock`, `psr/event-dispatcher`, `symfony/uid` et `phil/url`. Les mesures
et les filtres vivent dans un magasin derrière une seule interface, en mémoire pour les tests et les scripts. Elle ne
garde aucun état entre les appels et s'exécute dans un worker. Les pages de réglages, les tables de base de données et
l'intégration dans chaque fonctionnalité reviennent à l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Mettre en sourdine, ignorer et bloquer un membre ; mettre en sourdine ou ignorer un groupe ou un domaine, un domaine valant pour tous les hôtes en dessous ; pour de bon ou jusqu'à un moment | Implémenté et testé |
| Interactions refusées par un blocage dans les deux sens, messages directs refusés par un ignorement | Implémenté et testé |
| Destinataires d'une notification filtrés en trois lectures du magasin, blocages de l'auteur compris | Implémenté et testé |
| Filtres de mots-clés : 1 à 30 mots-clés, mots entiers ou n'importe où, cinq contextes, avertir ou masquer, expirants ; lus strictement depuis un tableau, avec une cible de fuzzing | Implémenté et testé |
| Les mesures d'un spectateur compilées une fois par requête, un verdict par élément de contenu | Implémenté et testé |
| Événements avec identifiants seulement ; oubli d'un membre ; purge de ce qui a pris fin | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Un bundle Symfony : magasin Doctrine, pages de réglages, vérifications Twig, effacement d'un compte, purge planifiée | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Mesures](doc/fr/measures.md) | Mettre en sourdine, ignorer et bloquer ; groupes et domaines ; la durée d'une mesure ; ce que chacune refuse. |
| [Filtres de mots-clés](doc/fr/keyword-filters.md) | Mots-clés, contextes, actions, expiration, et le format que donne un formulaire ou une API. |
| [Intégrer une fonctionnalité](doc/fr/integrating.md) | Vérifier une interaction, avertir, juger une page, oublier un compte, purger. |
| [Points d'extension](doc/fr/extension-points.md) | Le port, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai du paquet, et comment tester du code qui lit des mesures. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/user-blocks
```

```php
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;
use Symfony\Component\Clock\NativeClock;

$blocks = new UserBlocks(new InMemoryUserBlocksStore(), new NativeClock());

$blocks->block('member-7', 'member-12');
$blocks->addFilter('member-7', FilterDefinition::fromArray([
    'title' => 'Spoilers',
    'keywords' => ['season finale', ['keyword' => 'spoil', 'whole_word' => false]],
    'contexts' => ['feed', 'notifications'],
]));

$blocks->canInteract('member-12', 'member-7', Interaction::Reply);        // false

$page = $blocks->viewerFilter('member-7');
$page->decide(new Content('member-3', 'No spoilers, please'), Context::Feed);   // a warning naming "Spoilers"
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
