<!-- phil-dev source-sha256=a98c08d9c3836ae1dd55e4f8e4a1f5504dd9edbc3f48f359b9794033b89845a3 -->
# phil/content-templates

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-templates/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-templates)

**Partir d'un gabarit pour un nouveau contenu, ou répondre par une réponse type : champs avec consigne, variables sûres
de date et d'auteur, paragraphes facultatifs, lignes répétées, jamais de code.**

phil/content-templates donne un point de départ aux personnes qui écrivent : le plan d'un compte rendu de réunion, la
page d'où part chaque nouvelle page d'un livre, la réponse qu'une personne du soutien envoie pour un remboursement, le
message qu'une modératrice laisse quand une publication est retirée. Un **gabarit** a un usage — nouveau contenu,
réponse du soutien ou réponse de modération —, une portée — globale, ou un conteneur que nomme l'application, comme un
livre, un espace ou une file —, un corps dans une ou plusieurs langues, et les **champs** que la personne remplit,
chacun avec une **consigne** qui dit quoi écrire. Des questions guides peuvent aider pendant l'écriture ; elles ne sont
jamais écrites dans le contenu.

Un corps suit une syntaxe fermée : `{{ champ }}`, les variables que déclare le gabarit — `{{ today }}`, `{{ now }}`,
`{{ author.name }}`, `{{ parent.title }}` par défaut —, `{{#if champ}}` pour un paragraphe facultatif, qui emporte sa
ligne pour ne laisser aucune puce vide, et `{{#each lignes}}` pour une ligne de tableau répétée pour chaque décision
d'une réunion. Rien d'autre : ni expression, ni filtre, ni code. Chaque valeur est **échappée** selon le format du
gabarit — Markdown, HTML, texte brut ou document UJO de blocs, dont les blocs peuvent être gardés sous condition ou
répétés pour chaque ligne —, pour qu'un nom ne devienne jamais un lien ni un script ; le corps, écrit par les personnes
qui gèrent les gabarits, ne l'est pas.

Un gabarit est vérifié en entier quand il est construit : ses corps suivent la syntaxe et ne nomment que ses champs et
ses variables déclarées, de sorte que ce qui est gardé est toujours utilisable. L'employer donne une **copie** du texte
rempli, qui ne garde aucun lien avec le gabarit. La copie va avant, après ou à la place du contenu existant, ou remplace
une section d'un document Markdown après un aperçu qui nomme les sous-sections touchées.

C'est une bibliothèque PHP sur `psr/clock`. Les adaptateurs qui proposent ses réponses dans `phil/helpdesk-bundle` et
`phil/moderation-bundle` appartiennent à `phil/content-templates-bundle`.

## État

| Partie | État |
|---|---|
| Gabarits par usage et par portée, corps par langue avec repli, champs avec consigne, questions guides | Implémenté et testé |
| La syntaxe fermée : valeurs, `if`, `unless`, `each`, `else`, texte entre guillemets ; lignes des blocs retirées avec leur balise | Implémenté et testé |
| Un jeu fermé de variables, `today` et `now` tirés de l'horloge dans le fuseau du contexte | Implémenté et testé |
| Valeurs échappées pour Markdown, adresses nues comprises, HTML ou texte brut ; champs obligatoires vides nommés ensemble | Implémenté et testé |
| Gabarits UJO : textes des blocs remplis, un bloc gardé sous condition ou répété pour chaque ligne | Implémenté et testé |
| L'aperçu d'un gabarit, champs écrits comme leurs libellés | Implémenté et testé |
| La bibliothèque : les gabarits du conteneur puis les globaux, gabarits par défaut par conteneur, réponses types par file | Implémenté et testé |
| Insertion avant, après ou à la place ; remplacement d'une section Markdown avec son aperçu | Implémenté et testé |
| Magasin en mémoire ; un magasin Doctrine et la page qui choisit un gabarit dans `phil/content-templates-bundle` | Implémenté et testé |
| Un éditeur de gabarits, une structure verrouillée sur ses textes, des gabarits répétés par `phil/recurrence` | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction des services. |
| [Écrire et employer des gabarits](doc/fr/templates.md) | Déclarer un gabarit, la syntaxe, les variables, l'échappement, la bibliothèque, l'insertion, les sections. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests et les cibles de fuzz du paquet, et comment tester du code qui emploie des gabarits. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/content-templates
```

```php
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Symfony\Component\Clock\NativeClock;

$billing = Scope::container('queue', 'billing');
$library = new TemplateLibrary(new InMemoryTemplateStore(
    Template::of(
        id: 'refund-sent',
        label: 'Refund sent',
        purpose: Purpose::SupportReply,
        body: ['en' => 'Hello {{ author.name }}, the refund of {{ amount }} is on its way.', 'fr' => 'Bonjour {{ author.name }}, le remboursement de {{ amount }} est en route.'],
        fields: [Field::text('amount', 'Amount', 'With its currency', required: true)],
        scope: $billing,
    ),
), new TemplateRenderer(new NativeClock()));

$library->offered(Purpose::SupportReply, $billing);  // [refund-sent, then the global replies]
$reply = $library->use('refund-sent', Purpose::SupportReply, $billing, ['amount' => '12 $'], Context::of(['author.name' => 'Ana']), 'fr_CA');
$reply->text; // "Bonjour Ana, le remboursement de 12 $ est en route."
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, et `psr/clock`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
