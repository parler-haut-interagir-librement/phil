<!-- phil-dev source-sha256=13e1b533f1ca829b5367221928f8919de9c9478e06d75edb886f4bd43fe4474a -->
# phil/verification-marks

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/verification-marks/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/verification-marks)

**Des marques qui disent aux lecteurs ce que l'on sait d'un compte : un site qui renvoie au profil, un domaine prouvé,
la déclaration d'un vérificateur de confiance, le membre d'un organisme, ou un robot.**

phil/verification-marks donne à un auteur, un éditeur, un organisme ou tout compte de l'application des **marques**.
Chacune a sa propre preuve, et chacune dit ce qui est prouvé plutôt que « vérifié » tout court :

- **Lien** : un site que nomme le compte renvoie à son profil par `rel="me"`, comme sur Mastodon. La bibliothèque lit
  la page que l'application a récupérée et y trouve le lien ; personne ne l'accorde.
- **Domaine** : le compte détient un domaine, prouvé par un enregistrement TXT du DNS ou par un fichier que sert le
  domaine, comme GitHub prouve le domaine d'une organisation. La bibliothèque donne le défi et le vérifie.
- **Accordée** : un vérificateur en qui l'application a confiance a confirmé une déclaration, comme « auteur du livre »
  ou « attaché de presse de la ville », et la marque montre son nom, comme Bluesky montre qui a vérifié un compte.
- **Appartenance** : un organisme a reconnu le compte comme l'un de ses membres, par un membre qui parle en son nom.
- **Automatisé** : le compte est un robot, signalé à côté de son nom et filtrable, comme sur Lemmy et Mbin.

Chaque marque montre qui l'a donnée et quand. Une marque est **révoquée, jamais effacée** : l'historique d'un compte
garde qui l'a révoquée, quand et pourquoi. Les liens et les domaines sont **vérifiés de nouveau** avec le temps, et une
preuve qui n'est plus trouvée révoque sa marque. Aucune marque ne se vend.

C'est une bibliothèque PHP sur `psr/clock`, `psr/event-dispatcher` et `symfony/uid`, avec les extensions DOM et URI de
PHP pour lire une page. Les marques vivent dans un magasin derrière une seule interface, en mémoire pour les tests et
les scripts. Elle ne garde aucun état entre deux appels et tourne dans un *worker*. Récupérer une page, résoudre un
enregistrement TXT, les pages et les tables de la base de données relèvent de l'application ou d'un bundle.

## État

| Partie | État |
|---|---|
| Marques de lien : un lien `rel="me"` de retour trouvé dans une page, liens relatifs résolus, lecture bornée, avec une cible de fuzz | Implémenté et testé |
| Marques de domaine : un défi de sept jours, un enregistrement TXT ou un fichier *well-known*, domaines internationaux, avec une cible de fuzz | Implémenté et testé |
| Marques accordées sous le nom du vérificateur, déclarations qui disent ce qui a été vérifié | Implémenté et testé |
| Appartenances reconnues par ceux qui parlent au nom d'un organisme | Implémenté et testé |
| Comptes automatisés, déclarés par l'application ou un vérificateur, et leur liste | Implémenté et testé |
| Révocation et sa trace ; l'historique d'un compte ; cinquante marques en vigueur par compte | Implémenté et testé |
| Liens et domaines vérifiés de nouveau, une preuve perdue révoquant sa marque | Implémenté et testé |
| La règle des vérificateurs et son défaut, vérificateurs et porte-parole nommés | Implémenté et testé |
| Événements aux seuls identifiants ; l'export des données d'un membre ; l'oubli d'un compte ou d'un membre | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Un bundle Symfony : magasin Doctrine, client HTTP et résolveur, vérifications planifiées, marques dans Twig | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Marques](doc/fr/marks.md) | Chaque sorte de marque, sa preuve, qui la donne et la révoque, et ses bornes. |
| [Intégrer une fonctionnalité](doc/fr/integrating.md) | Confirmer un site ou un domaine, accorder, les robots, les nouvelles vérifications, montrer une marque, et les données d'un membre. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, ses cibles de fuzz et son banc, et comment tester du code qui lit des marques. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/verification-marks
```

```php
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Symfony\Component\Clock\NativeClock;

$marks = new VerificationMarks(new InMemoryVerificationMarksStore(), new NativeClock(), null, new NamedVerifiers(['editor-1']));
$author = new SubjectRef('author', '42');

// $html: the page the application fetched at the site the author names.
$marks->confirmLink($author, 'https://example.com/authors/42', 'https://ana.example/', $html);
$marks->grant('editor-1', $author, 'Author of the book');

$marks->marksOf($author);       // the link and the statement, each with who gave it and when
$marks->isAutomated($author);   // false
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-filter`, `ext-libxml`, `ext-mbstring`, `ext-sodium` et
`ext-uri`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
