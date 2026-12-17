<!-- phil-dev source-sha256=ec8435a9ad29fbeb629e93fec2de5eb9bf2bbb36217c4683060927e4fed56549 -->
# phil/fraud-signals

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/fraud-signals/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/fraud-signals)

**Signaux de fraude pour une commande ou une inscription : pays qui diffèrent, essais de carte, vélocité par condensé à
clé, adresses IP et domaines de courriel listés, une décision expliquée — accepter, revoir ou retenir — et une option
d'observation.**

phil/fraud-signals lit les faits que l'application connaît quand une commande ou une inscription est soumise —
l'adresse courriel, l'adresse IP, les pays déclaré, de facturation, de livraison, de la carte et de l'IP, l'adresse de
livraison, l'empreinte du moyen de paiement, les essais de carte — et fait tourner des **signaux** dessus. Chaque signal
qui trouve quelque chose dit pourquoi, par un code de raison stable et une phrase en anglais, et ajoute son **poids** à
un score. Une **politique** change le score en décision : **accepter**, **revoir** après coup, ou **retenir** jusqu'à ce
qu'une personne regarde. Il n'y a pas de refus : une commande retenue attend quelqu'un qui lit ses raisons.

- **Des signaux lisibles** : deux pays qui diffèrent, beaucoup d'essais de carte sur une commande, trop de commandes vers
  une même adresse de livraison ou d'inscriptions depuis un même réseau dans une fenêtre, une adresse IP sur une liste de
  nœuds de sortie Tor ou d'hébergeurs, un domaine de courriel sur une liste de services jetables. Chacun est nommé,
  pesé et expliqué.
- **Aucun identifiant gardé** : les signaux de vélocité comptent par condensé à clé — un HMAC sous une clé dérivée du
  secret de l'application —, jamais par l'adresse courriel, l'adresse postale ou l'IP. Une raison ne les nomme jamais
  non plus. Ni empreinte d'appareil, ni réseau de données partagé, ni tiers.
- **Une option d'observation** : avec `observe`, chaque signal tourne, compte et rapporte, mais rien n'est retenu, et un
  avertissement est journalisé quand la décision aurait été plus dure. `observing` fait de même pour certains signaux
  seulement, pour essayer une nouvelle liste ou un nouveau poids pendant que les autres décident. Le même mot que
  l'option `observe` de `rate-limit-bundle`.
- **Des listes que l'application télécharge** : le paquet ne distribue aucune liste. L'application va chercher chacune
  sous sa licence et la lit avec `IpRangeList` (IPv4 et IPv6, CIDR, fusionnées et cherchées par dichotomie) ou
  `DomainList`.
- **Borné et rapide** : chaque fait et chaque liste a une borne, et une exception typée au-delà ; une évaluation ne garde
  rien d'un appel à l'autre que les compteurs de son magasin, de sorte qu'un service sert toutes les requêtes d'un worker.

C'est une bibliothèque PHP sur `psr/clock` et `psr/log`. La file de revue, son écran et les compteurs partagés entre
serveurs appartiennent à l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| La soumission d'une commande ou d'une inscription, ses faits vérifiés et bornés | Implémenté et testé |
| Les signaux : pays qui diffèrent, essais de carte, vélocité, IP listée, domaine de courriel listé | Implémenté et testé |
| Le score, la politique et sa décision, avec les raisons de chaque constat | Implémenté et testé |
| L'option `observe`, pour tous les signaux ou certains, et son avertissement | Implémenté et testé |
| Les condensés à clé et le magasin de compteurs en mémoire | Implémenté et testé |
| Les listes de plages IP et de domaines de courriel | Implémenté, testé et soumis au fuzzing |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, une première évaluation. |
| [Signaux](doc/fr/signals.md) | Chaque signal, le score et la politique, l'observation, les listes, la confidentialité des faits. |
| [Points d'extension](doc/fr/extension-points.md) | Écrire un signal, partager les compteurs, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, les cibles de fuzz, tester du code qui évalue. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/fraud-signals
```

```php
use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Signal\CardAttempts;
use Phil\FraudSignals\Signal\CountryMismatch;
use Phil\FraudSignals\Signal\Velocity;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;

$assessor = new FraudAssessor([
    new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, weight: 30),
    new CardAttempts(threshold: 4, weight: 40),
    new Velocity(VelocityKey::ShippingAddress, new Digester($secret), new InMemoryCounterStore($clock), limit: 3, windowSeconds: 86_400, weight: 30),
], Policy::of(review: 30, hold: 70, observe: true), $logger);

$assessment = $assessor->assess(Submission::order(
    email: $order->email,
    ip: $request->getClientIp(),
    billingCountry: $order->billingCountry,
    shippingCountry: $order->shippingCountry,
    shippingAddress: $order->shippingAddress,
    cardAttempts: $payment->attempts,
));

$assessment->decision;  // Decision::Accept while the policy observes
$assessment->wouldBe;   // what enforcement would decide
$assessment->reasons(); // the reasons, in English sentences
```

## Prérequis

PHP 8.5 ou une version plus récente avec les extensions `filter` et `mbstring`, `psr/clock` et `psr/log`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
