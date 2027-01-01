<!-- phil-dev source-sha256=0efd76039aa89c5e469db07350cbe83ee4be171dc689ce7a72f66e5ac411055d -->
# Configuration

La configuration du bundle se trouve sous `phil_guardian_consent` :

```yaml
# config/packages/phil_guardian_consent.yaml
phil_guardian_consent:
    token_keys: ['%env(GUARDIAN_CONSENT_TOKEN_KEY)%', '%env(GUARDIAN_CONSENT_TOKEN_KEY_FORMER)%']
    guardian_key: '%env(GUARDIAN_CONSENT_GUARDIAN_KEY)%'
    features:
        messages: Private messages
        public-profile: Public profile
        classifieds: Classifieds
    notice:
        version: '2026-01'
        url: 'https://example.org/privacy/{version}#minors'
    request_lifetime_days: 7
    retention_days: 30
    default_jurisdiction: CA-QC
    jurisdictions:
        CA-QC: { consent_age: 14, majority_age: 18, time_zone: America/Toronto }
        FR: { consent_age: 15, majority_age: 18, time_zone: Europe/Paris, leap_day: march-1 }
    layout: 'base.html.twig'
    mailer:
        from: 'no-reply@example.org'
        public_origin: 'https://example.org'
    notifier: ~
    guardian_link: ~
    member_directory: App\Consent\Members
    current_member: ~
```

| Option | Défaut | Rôle |
|---|---|---|
| `token_keys` | requise | Les clés qui hachent les jetons de confirmation, d'au moins 32 octets : l'active d'abord, puis jusqu'à sept qu'elle a remplacées. |
| `guardian_key` | requise | La clé qui nomme un parent à partir de son adresse, d'au moins 32 octets ; ne change jamais. |
| `features` | requise | Les fonctionnalités auxquelles un parent consent une à une, de 1 à 64, par nom, chacune avec le libellé que montrent les pages et les courriels. |
| `notice.version` | requise | La version du texte sur lequel le consentement est donné, gardée dans chaque preuve : lettres, chiffres, `.`, `_`, `+`, `-`. |
| `notice.url` | `null` | Où les pages mènent vers ce texte ; aucun lien quand null. `{version}` y tient la place de la version affichée. |
| `request_lifetime_days` | `7` | Les jours pendant lesquels une demande peut recevoir une réponse, de 1 à 30. |
| `retention_days` | `30` | Les jours pendant lesquels une demande sans réponse est gardée après son expiration, de 0 à 365, avant que le balayage l'efface. |
| `default_jurisdiction` | `CA-QC` | La juridiction d'un membre inscrit sans juridiction ; elle doit faire partie de `jurisdictions`. |
| `jurisdictions` | Le Québec seul | Les juridictions servies, par code ISO 3166 : l'âge du consentement, l'âge de la majorité, le fuseau horaire où se comptent les jours, et `leap_day`, `march-1` ou `february-28`, l'anniversaire d'une personne née le 29 février. |
| `layout` | `@PhilGuardianConsent/layout.html.twig` | Le gabarit que les pages étendent ; il définit les blocs `title` et `content`. |
| `mailer.from` | aucune | L'adresse d'où partent les courriels. Retirez `mailer` quand `notifier` nomme celui de l'application. |
| `mailer.public_origin` | `null` | L'adresse canonique du site, comme `https://example.org`, où mènent les liens des courriels, quel que soit l'hôte que la requête a nommé. Nulle, elle prend l'hôte de la requête, que `framework.trusted_hosts` doit alors borner : dans l'environnement `prod`, le bundle refuse de démarrer quand ni l'une ni l'autre n'est réglée. `localhost` en mode débogage seulement. |
| `notifier` | `null` | L'identifiant de service d'un `Notifier` de l'application, à la place de celui de Mailer. |
| `guardian_link` | `null` | L'identifiant de service d'un `GuardianLink`, qui nomme les adultes qui gèrent le compte d'un membre et peuvent retirer un consentement. |
| `member_directory` | `null` | L'identifiant de service d'un `MemberDirectory`, qui donne le nom d'un membre au parent et son adresse pour l'avis de passation. |
| `current_member` | `null` | L'identifiant de service d'un `CurrentMember` ; par défaut, l'identifiant de l'utilisateur Symfony connecté. |

Gardez chaque version en ligne et mettez `{version}` dans l'adresse : le parent lit alors le texte sur lequel on le
consulte. Sans ce repère, une demande envoyée sur une ancienne version montre cette version sans lien et dit que le
texte a changé ; elle peut encore recevoir une réponse.

Le nom d'une fonctionnalité compte de 1 à 64 lettres minuscules, chiffres, `.`, `_` ou `-`, commence par une lettre ou
un chiffre, et reste tel qu'écrit : `public-profile` reste `public-profile`. Un libellé passe par le traducteur, dans le
domaine `phil_guardian_consent` : donnez un libellé simple, ou une clé que tiennent les traductions de l'application.

Le conteneur ne se construit pas quand une fonctionnalité, la version du texte ou une juridiction est refusée par la
bibliothèque, ou quand ni `mailer` ni `notifier` n'envoie la confirmation. Les clés viennent de l'environnement : elles
sont vérifiées à la construction des services, à la première requête qui en a besoin.
