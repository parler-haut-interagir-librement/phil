<!-- phil-dev source-sha256=2e7e2cef03b63c6ada342f8fbe8374286cb9d02985229adf8b14e9e4b1a5d0e1 -->
# phil/suggested-edits

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/suggested-edits/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/suggested-edits)

**Laisser les membres proposer une modification d'un message ou d'une page, qu'une personne qui relit accepte en entier
ou changement par changement, même après que le contenu a changé.**

phil/suggested-edits laisse un membre qui ne peut pas modifier un contenu — une réponse, un message de forum, une page
de wiki — proposer quand même une modification. Comme sur Stack Exchange, la suggestion porte un **résumé obligatoire**
et attend dans une **file de relecture** ; comme dans Google Docs ou une revue GitHub, la personne qui relit la voit
comme une différence, découpée par `phil/text-diff` en mots, lignes, paragraphes ou HTML, et **l'accepte en entier ou
changement par changement**, ou **la refuse avec une raison**. Son auteur peut la **retirer** tant qu'elle attend.

Une suggestion vise un contenu entier ou **un bloc d'un document UJO** : l'application passe le texte du bloc. Le
contenu peut changer pendant que la suggestion attend. La relecture est une **fusion à trois**, jeton par jeton : le
texte que l'auteur a vu est comparé au texte proposé et au texte actuel, et chaque changement s'applique là où le
contenu a laissé sa place tranquille — aucun jeton changé des deux côtés, aucune insertion contre l'autre changement.
Un changement fait là où le contenu a bougé est **périmé**, comme GitHub marque une suggestion sur des lignes qui ont
changé ; les autres s'appliquent toujours, à leur place dans le texte actuel.

La librairie n'écrit jamais le contenu. Une acceptation donne le texte que devient le contenu et le **coauteur** à
créditer : l'application enregistre la révision, et peut accorder de la réputation par `phil/reputation`. Rien n'est
ouvert par erreur : la politique qui dit qui suggère et qui relit n'a pas de valeur par défaut, et un membre ne relit
jamais sa propre suggestion.

C'est une librairie PHP simple sur `phil/text-diff`, `psr/clock`, `psr/event-dispatcher` et `symfony/uid`.

## État

| Partie | État |
|---|---|
| Une suggestion sur un contenu ou un bloc UJO, avec un résumé obligatoire, identifiants ULID | Implémenté et testé |
| Relecture par fusion à trois contre le contenu actuel, jeton par jeton, avec les découpages de `phil/text-diff` | Implémenté et testé |
| Acceptation en entier ou changement par changement, avec le texte fusionné et le coauteur à créditer | Implémenté et testé |
| Refus avec raison, retrait par l'auteur, aucune relecture de sa propre suggestion | Implémenté et testé |
| Une file de relecture filtrée par la politique ; aucune politique par défaut | Implémenté et testé |
| Bornes sur les textes, les suggestions en attente, les modifications cherchées et les pages | Implémenté et testé |
| Effacement d'un membre ; événements PSR-14 aux identifiants seuls | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Un magasin Doctrine, une intégration Symfony, des écrans de relecture en Stimulus | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, construction du service. |
| [Suggérer et relire](doc/fr/suggesting.md) | Cibles, suggestions, fusion à trois, acceptation, refus, retrait, file, effacement. |
| [Intégrer](doc/fr/integrating.md) | Enregistrer la révision, le schéma conseillé, la réputation, les événements. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester du code qui suggère. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/suggested-edits
```

```php
use Phil\SuggestedEdits\InMemorySuggestionStore;
use Phil\SuggestedEdits\SuggestedEdits;
use Phil\SuggestedEdits\Target;
use Symfony\Component\Clock\NativeClock;

$edits = new SuggestedEdits(new InMemorySuggestionStore(), $policy, new NativeClock());

$suggestion = $edits->submit('member-7', Target::of('answer:42'), 'The quick brown fox.', 'The quick red fox.', 'Colour fixed');

// Later, the answer was edited meanwhile:
$review = $edits->review($suggestion->id, 'A quick brown fox.');
$review->isOutdated();          // true: the content changed since
$review->changes[0]->applicable; // true: "brown" was left alone

$acceptance = $edits->accept($suggestion->id, 'moderator-1', 'A quick brown fox.');
$acceptance->text;       // "A quick red fox."
$acceptance->coauthor(); // "member-7"
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring`, `phil/text-diff`, `psr/clock`, `psr/event-dispatcher` et `symfony/uid`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
