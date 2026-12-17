<!-- phil-dev source-sha256=6c96cc9aa4e74e0b4e0625b0754b6257d7f21f8a991f7563ce476f7f3e4ee15f -->
# phil/assessment-bundle

**Questionnaires et examens dans Symfony : écrans de questionnaire, tentatives stockées et administration de la banque
de questions, par-dessus phil/assessment.**

phil/assessment-bundle intègre phil/assessment à une application Symfony. Il stocke la **banque versionnée**, les
**évaluations** avec les **adaptations** de leurs personnes, et les **tentatives** par Doctrine DBAL, ses tables étant
ajoutées au schéma que génère l'ORM, de sorte que `doctrine:migrations:diff` en écrit la migration. L'écriture d'une
tentative se fait sur la révision lue : deux requêtes qui modifient la même tentative en même temps ne s'écrasent
jamais.

Les **écrans de tentative** sont de simples formulaires Twig qui fonctionnent sans JavaScript, d'abord au clavier, avec
les classes du kit PHIL UX. L'**échéance est celle du serveur** : chaque réponse est vérifiée selon elle, une tentative
lue après elle est fermée à l'échéance, et la minuterie Stimulus la décompte là où elle est montrée, annoncée à voix
haute seulement à 10, 5 et 1 minutes et à la fin, par une région d'état qui lui est propre. Les **réponses attendues
n'atteignent jamais le navigateur** avant que la réponse soit définitive : les écrans reçoivent ce qu'une question
montre, et sa solution seulement une fois la tentative terminée ou ses essais épuisés. Chaque formulaire porte un jeton
CSRF.

Des **voters** décident qui passe une évaluation, qui répond à une tentative — sa personne seulement —, qui voit ses
résultats — sa personne une fois terminée, ou un correcteur —, qui note et qui gère la banque. Les **pages des
correcteurs** listent les tentatives terminées avec la facilité et la discrimination de chaque question, et notent les
dissertations à la main. L'**administration** liste les versions des questions, importe un document du format
d'échange, simule puis importe un fichier CSV de questions par phil/import-wizard avec les lignes refusées à corriger,
et donne à une personne du temps supplémentaire ou des essais supplémentaires.

Les tentatives et les adaptations d'une personne sont **exportées et effacées** par les contrats de
phil/privacy-bundle. Une recette Flex enregistre le bundle, sa configuration et ses routes.

## État

| Partie | État |
|---|---|
| Les tables, l'écouteur de schéma, les dépôts avec leurs révisions | Implémenté et testé |
| Les écrans de tentative, l'échéance du serveur et la minuterie Stimulus | Implémenté et testé |
| Les voters, les jetons CSRF, les réponses attendues gardées hors du navigateur | Implémenté et testé |
| Les pages des correcteurs, les statistiques, les dissertations notées à la main | Implémenté et testé |
| L'administration : versions, import de document, simulation et import CSV, adaptations | Implémenté et testé |
| L'export et l'effacement de phil/privacy-bundle, la commande `phil:assessment:import` | Implémenté et testé |
| La recette Flex | Préparée dans `recipe/0.1` |
| Un test de navigateur des écrans à 375 pixels, avec axe-core | Écrit ; sauté là où aucune séance de Chrome ne démarre |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, la recette, Security, la migration et une première évaluation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, et les rôles. |
| [Écrans de tentative](doc/fr/attempt-screens.md) | Les pages d'une tentative, le gabarit, l'échéance, la minuterie, l'accessibilité et ce qui atteint le navigateur. |
| [Notation et administration](doc/fr/marking-and-administration.md) | Les pages des correcteurs, la banque, les imports et les adaptations. |
| [Stockage et vie privée](doc/fr/storage-and-privacy.md) | Les tables, les révisions, la migration, et l'export et l'effacement des données d'une personne. |
| [Points d'extension](doc/fr/extension-points.md) | Les services qu'une application remplace, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, l'application où ils s'exécutent, les tests JavaScript et le test de navigateur. |
| [Référence](doc/fr/reference.md) | Chaque type public et chaque route, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/assessment-bundle
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
php bin/console phil:assessment:import questions.json
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 avec FrameworkBundle, SecurityBundle et TwigBundle, Doctrine DBAL
4.6, et la protection CSRF de Symfony activée.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
