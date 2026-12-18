<!-- phil-dev source-sha256=14c0305489380a061895dbc261dfb05d964bb33940a602114b40a069b714d536 -->
# phil/guardian-consent-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/guardian-consent-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/guardian-consent-bundle)

**phil/guardian-consent dans Symfony : mineurs, demandes et preuves datées gardés par Doctrine, confirmation envoyée
par Mailer, pages où le membre demande et où le titulaire de l'autorité parentale répond, effacés avec le compte.**

[phil/guardian-consent](https://github.com/parler-haut-interagir-librement/guardian-consent) garde le consentement du
titulaire de l'autorité parentale pour un membre sous l'âge du consentement — 14 ans au Québec selon la Loi 25, de 13 à
16 ans selon l'article 8 du règlement européen (GDPR) —, fonctionnalité par fonctionnalité, refusé par défaut, donné par
un lien signé et à usage unique envoyé par courriel. La bibliothèque ne connaît ni base de données, ni service de
courriel, ni page. Ce bundle lui donne les trois dans une application Symfony :

- les mineurs, les demandes et les preuves datées gardés par Doctrine ORM, dans trois tables mappées sur les modèles
  de la couche Domain du bundle, les réponses de la bibliothèque écrites dans une seule transaction ;
- la confirmation envoyée par Mailer, par ses transports, tout de suite, jamais par une file qui garderait le jeton ;
- la page où le membre demande, la page où le parent répond — atteinte sans compte, tenue hors des caches, de
  l'adresse que transmet un lien suivi et des moteurs de recherche — et la page où le membre confirme ses propres choix
  une fois l'âge du consentement atteint ;
- le balayage quotidien en commande de console, et le module de phil/privacy-bundle qui exporte et efface ce qui est
  gardé sur un membre ou un parent, le parent sans compte étant retrouvé par son adresse.

Il sert les sites de PHIL qui laissent des mineurs utiliser des fonctionnalités qu'un parent doit permettre : messages,
profil public, annonces. L'application lit la date de naissance une fois et ne la garde jamais : seul le jour où l'âge
du consentement est atteint l'est.

## État

| Partie | État |
|---|---|
| `PhilGuardianConsentBundle` et sa configuration `phil_guardian_consent` | Implémenté et testé |
| Les magasins Doctrine des mineurs, des demandes et des preuves, et leurs transactions | Implémenté et testé |
| La confirmation et l'avis de passation par Mailer | Implémenté et testé |
| Les pages du membre et du parent, en anglais et en français | Implémenté et testé |
| Le balayage quotidien, `phil:guardian-consent:sweep` | Implémenté et testé |
| Le module de phil/privacy-bundle, export et effacement | Implémenté et testé |
| Une page où le parent retire un consentement | Non commencé : l'application appelle `GuardianConsent::revoke()` |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, le bundle, les routes, le pare-feu, les tables et les clés. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut et un exemple. |
| [Pages et messages](doc/fr/pages.md) | Les routes, ce que fait et répond chaque page, les courriels et les gabarits à remplacer. |
| [Vie privée](doc/fr/privacy.md) | Le module de phil/privacy-bundle, les identifiants des parents et ce qui est gardé. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les gabarits et les événements, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment une application teste ses consentements. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\GuardianConsentBundle\PhilGuardianConsentBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_guardian_consent.yaml
phil_guardian_consent:
    token_keys: ['%env(GUARDIAN_CONSENT_TOKEN_KEY)%']
    guardian_key: '%env(GUARDIAN_CONSENT_GUARDIAN_KEY)%'
    features:
        messages: Private messages
        public-profile: Public profile
    notice: { version: '2026-01', url: 'https://example.org/privacy' }
    mailer: { from: 'no-reply@example.org' }
```

```yaml
# config/routes/phil_guardian_consent.yaml
phil_guardian_consent:
    resource: '@PhilGuardianConsentBundle/config/routes.php'
    prefix: /guardian-consent
```

L'application inscrit chaque membre sous l'âge du consentement à partir de sa date de naissance, avec
`GuardianConsent::register()`, et demande `GuardianConsent::allows()` avant d'ouvrir une fonctionnalité.

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente, avec Doctrine ORM 3.8,
DoctrineBundle, Mailer, Twig et la protection CSRF de Symfony Security.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
