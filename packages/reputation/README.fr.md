<!-- phil-dev source-sha256=19b5d2996ce5423b95806dda3859b45aaac652b9b94c1ff72fd61dbc1639dd65 -->
# phil/reputation

**Les membres gagnent de la réputation seulement de ce que leurs pairs reconnaissent : des points sous un plafond quotidien, un plancher sous lequel personne ne tombe, une reconnaissance retirée qui reprend exactement ce qu'elle a donné, le vote en série annulé pour la journée, aucun vote négatif, et un historique lisible ; les points alimentent les niveaux de confiance plutôt que d'ouvrir des droits à eux seuls.**

phil/reputation donne à une application — une communauté de questions et réponses, une plateforme de cours, un forum —
une mesure de l'**aide reconnue**. Les pairs **reconnaissent** une contribution — la trouvent utile, l'acceptent comme
réponse, approuvent une modification — et son auteur gagne les points de ce type de reconnaissance. Rien n'enlève de
points sur la parole d'un pair : il n'y a pas de vote négatif, un pair qui trouve une contribution **pas utile** envoie
à son auteur un signal privé qui ne vaut aucun point, et les signalements vont à la modération. Seule la **correction**
d'un modérateur, avec une raison montrée au membre, abaisse une réputation.

Les points ne sont jamais stockés : ils se lisent dans un **registre**, jour après jour. Chaque journée ajoute ses
points plafonnés jusqu'au **plafond quotidien**, puis ses autres points, comme une réponse acceptée ; le total ne
tombe jamais sous le **plancher**. Une reconnaissance retirée reprend donc exactement ce qu'elle a donné, et laisse
compter une reconnaissance que le plafond avait retenue. Quand un même pair reconnaît trop souvent le même membre dans
une journée, les reconnaissances de la journée entre eux sont **annulées** et la modération est avertie, pour
prévenir le votant : aucune sanction sans qu'une personne décide.

Chaque membre lit son **historique**, du plus récent au plus ancien : ce qui a rapporté ou coûté des points et combien
chaque ligne a compté, jamais qui l'a reconnu. La réputation rejoint l'activité de `phil/trust-levels` comme une
métrique de plus, de sorte qu'un niveau peut demander de l'aide reconnue à côté de décomptes d'actes : l'échelle
décide ce qu'elle ouvre.

C'est une bibliothèque PHP simple, fondée sur `psr/clock`, `psr/event-dispatcher`, `symfony/uid` et
`phil/trust-levels`. Le registre vit dans un magasin derrière une seule interface, en mémoire pour les tests et les
scripts. Elle ne garde aucun état entre les appels et tourne dans un *worker*. Les pages, les tables de base de
données et la modération des signalements appartiennent à l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Les règles : types de reconnaissance et leurs points, points de départ, plancher, plafond quotidien, seuil du vote en série, fuseau horaire ; lues depuis la configuration, avec des bornes et une cible de fuzzing | Implémenté et testé |
| Les reconnaissances données une fois par pair, type et sujet, retirées exactement ; le registre lu jour après jour sous le plafond et le plancher | Implémenté et testé |
| Le vote en série annulé pour la journée et diffusé à la modération | Implémenté et testé |
| Les corrections d'un modérateur avec une raison ; les signaux privés « pas utile » | Implémenté et testé |
| L'historique lisible sans les pairs ; la situation avec ce qui reste du plafond de la journée | Implémenté et testé |
| L'oubli d'un votant ou d'un membre quand son compte est effacé | Implémenté et testé |
| La réputation comme métrique de `phil/trust-levels` | Implémenté et testé |
| Le magasin en mémoire | Implémenté et testé |
| Un bundle Symfony : services issus de la configuration, magasin Doctrine, situations en cache, effacement d'un compte | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Règles](doc/fr/rules.md) | Les types de reconnaissance, les points de départ, le plancher, le plafond, le seuil, le fuseau horaire et le format de la configuration. |
| [Le registre](doc/fr/ledger.md) | Reconnaître et retirer, la lecture des points, le vote en série, les corrections, « pas utile », l'historique, l'oubli d'un compte. |
| [Niveaux de confiance](doc/fr/trust-levels.md) | Fournir la réputation à `phil/trust-levels`, et l'afficher. |
| [Points d'extension](doc/fr/extension-points.md) | Le port, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai du paquet, et comment tester le code qui donne de la réputation. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/reputation
```

```php
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use Symfony\Component\Clock\NativeClock;

$reputation = new Reputation(ReputationRules::default(), new InMemoryReputationStore(), new NativeClock());

$reputation->recognize('helpful', 'member-12', 'member-7', 'answer:42');  // member-7: 1 → 11
$reputation->recognize('accepted', 'member-3', 'member-7', 'answer:42');  // 11 → 26, outside the daily cap
$reputation->retract('helpful', 'member-12', 'member-7', 'answer:42');    // 26 → 16

$reputation->pointsOf('member-7');      // 16
$reputation->historyOf('member-7');     // newest first, without the peers
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
