<!-- phil-dev source-sha256=83e5cb5ef590f2533a6eb9324228cdd306d789fa861a9c4749dbfbcc9d90ae7d -->
# phil/matchmaking-bundle

**Trouver des partenaires, comme usage des annonces : critères, lieu approximatif ou en ligne, mises en relation avec consentement mutuel, âge minimum avec consentement parental, expiration des annonces et affichage facultatif du délai de réponse.**

phil/matchmaking-bundle est un bundle Symfony qui fait d'une recherche de partenaires une sorte d'annonce de
`phil/listings` : un membre publie ce qu'il cherche, d'autres la trouvent par critères et par lieu, et les deux ne sont
mis en contact qu'une fois d'accord tous les deux.

- **Critères.** Une recherche porte des critères typés — choix, intervalles, oui ou non que l'application définit — et
  chaque critère voulu par celui qui cherche doit rejoindre celui de l'annonce.
- **Un lieu approximatif, ou en ligne.** Une annonce est en ligne, ou dans un secteur que tous voient, avec un lieu
  exact montré aux seuls partenaires que son auteur a acceptés. On cherche en ligne, près d'un secteur, ou près d'un
  secteur ou en ligne ; les secteurs se rejoignent quelle que soit leur casse.
- **Mises en contact par consentement mutuel.** Répondre est le consentement du partenaire, accepter celui de
  l'auteur ; alors seulement `PartnersIntroduced` dit à l'application qu'elle peut ouvrir une conversation. Retirer une
  réponse acceptée met fin à la mise en contact par `IntroductionEnded`.
- **Tout de suite, ou sur candidature.** Chaque recherche prend ses réponses tout de suite — une réponse que les
  règles admettent met les membres en contact sur-le-champ — ou comme des candidatures auxquelles l'auteur répond
  dans les 7 jours ; passé le délai, le balayage laisse la candidature échoir. Seul le candidat refusé lit le motif,
  choisi dans une liste fermée.
- **La présence, pour le seul organisateur.** L'auteur note si un partenaire mis en contact est venu, s'est excusé ou
  était absent ; personne d'autre ne le lit, et aucun score n'est jamais montré.
- **Le temps de réponse, sur activation.** Quand le site l'active et qu'un auteur le choisit, une recherche montre le
  temps que son auteur prend d'habitude pour répondre : la médiane de ses dernières décisions.
- **Une recherche qui s'élargit.** Une recherche élargie lance ses étapes à mesure que l'on attend — le même secteur
  d'abord, puis la région, puis en ligne — et ajoute les partenaires que trouve chaque étape plus large.
- **Des contacts échangés par code QR.** Un membre montre un code signé et de courte durée ; un autre le lit et
  confirme. Chacun peut alors voir le contact de l'autre et garder une note privée ; l'un ou l'autre peut oublier
  l'échange.
- **Un mineur seulement avec un tuteur.** Chaque étape demande d'abord si le membre peut participer : par
  `phil/guardian-consent`, un mineur sous l'âge du consentement seulement une fois qu'un tuteur a consenti à la
  fonction, vérifié de nouveau à la mise en contact ; ou, sur un site réservé aux adultes, un membre d'âge connu au
  moins égal à l'âge adulte. L'âge minimal d'une annonce, et celui de la sorte, s'appliquent toujours, et un âge
  inconnu n'en atteint aucun.
- **Expiration.** Une recherche vit 30 jours par défaut ; le balayage l'expire, et rappelle une fois son auteur avant,
  tant qu'elle peut être prolongée.
- **Borné.** Une recherche lit au plus 1 000 annonces visibles et en montre au plus 100 ; un balayage lit au plus
  1 000 annonces et 1 000 candidatures.

Il ne garde aucun état entre deux appels et convient à un worker de longue durée. L'application donne sa liste de
blocages et l'âge de ses membres ; le bundle garde les annonces, les réponses, leurs traces et les échanges de contacts
dans quatre tables Doctrine DBAL, ou dans les magasins de l'application, ou en mémoire pour les tests.

## État

| Partie | État |
|---|---|
| `Matchmaking` : créer, soumettre, modifier, prolonger et fermer une recherche de partenaires | Implémenté et testé |
| `Matchmaking::search()` : critères, lieu, annonce à soi, blocages, âge minimal, limite, lecture bornée | Implémenté et testé |
| `PlacePreference` : en ligne, près d'un secteur, près d'un secteur ou en ligne, secteurs comparés sans casse | Implémenté et testé |
| Réponses et mises en contact par consentement mutuel, `PartnersIntroduced` et `IntroductionEnded` | Implémenté et testé |
| `Participation` par `phil/guardian-consent`, ou réservée aux adultes | Implémenté et testé |
| `Matchmaking::sweep()` et `phil:matchmaking:sweep` : expiration, un rappel avant, candidatures échues | Implémenté et testé |
| Acceptation tout de suite ou sur candidature, délai, motif de refus lu du seul candidat | Implémenté et testé |
| Présence lue du seul organisateur, temps de réponse sur activation | Implémenté et testé |
| `Matchmaking::searchWidening()` : étapes lancées à mesure que l'on attend | Implémenté et testé |
| `ContactCards` : contacts échangés par code QR signé par l'`UriSigner` de Symfony, notes privées, oubli | Implémenté et testé |
| Magasins par Doctrine DBAL, leurs tables ajoutées au schéma des migrations de l'ORM | Implémenté et testé |
| Magasins en mémoire | Implémenté et testé |
| Le bundle : configuration `phil_matchmaking`, services, commande | Implémenté et testé |
| Des cibles de fuzz sur ce qu'un formulaire de recherche et un code lu remettent au bundle, et un banc | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les services que l'application donne. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Mises en relation](doc/fr/matchmaking.md) | Publier, chercher, répondre, candidatures, présence, temps de réponse, recherches élargies, contacts par code QR et expiration. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, ses cibles de fuzz et son banc. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\MatchmakingBundle\PhilMatchmakingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_matchmaking.yaml
phil_matchmaking:
    kind: partners
    participation: guardian_consent
```

```php
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;

$found = $matchmaking->search($member, new PartnerQuery(
    Criteria::of([Criterion::choice('language', ['fr'])]),
    PlacePreference::nearOrOnline('Montréal'),
));
```

## Prérequis

PHP 8.5 ou plus récent et Symfony 8.2.2 ou plus récent.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
