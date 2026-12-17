<!-- phil-dev source-sha256=9c42a655e954968c15642342874b817b19c7516aef47053fc0bebb9029a6758c -->
# Configuration

Chaque option de `phil_verification_marks`, avec sa valeur par défaut :

```yaml
# config/packages/phil_verification_marks.yaml
phil_verification_marks:
    store: doctrine                 # or "memory" for tests
    connection: default
    subject_type: member
    policy: ~                       # a VerifierPolicyInterface; the two options below when null
    verifiers: []
    spokespeople: {}                # 'organization:o1': ['member-1']
    proof_name: verification-mark
    profile:
        service: ~                  # a ProfileAddressesInterface
        route: ~
        parameter: id
    http:
        timeout: 5.0
        max_duration: 10.0
        max_bytes: 1048576
        max_redirects: 3
        user_agent: PhilVerificationMarks/0.1
    dns:
        resolver: ~                 # a TxtRecordsInterface; dns_get_record() when null
    members: ~                      # a MemberDirectoryInterface; the Symfony user when null
    pages: true
    layout: '@PhilVerificationMarks/layout.html.twig'
    recheck:
        after: P30D
        grace: P14D
        batch: 100
        schedule:
            enabled: false
            every: 1 hour
            time: '03:00'
    organizations:
        names: ~                    # an OrganizationNamesInterface; phil/organizations-bundle when null and registered
        type: organization
    well_known:
        enabled: false
        name: ~                     # proof_name when null
        tokens: []                  # ['0123456789abcdef0123456789abcdef']
        hosts: {}                   # 'example.org': ['0123456789abcdef0123456789abcdef']
    privacy:
        enabled: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `store` | `doctrine` | Où sont gardées les marques : les tables Doctrine DBAL, ou `memory` pour les tests d'une application. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `subject_type` | `member` | Le type du sujet à qui les pages et les demandes de vie privée donnent les marques d'un membre, 1 à 32 lettres minuscules, chiffres, `_` ou `-`. |
| `policy` | `null` | Le service qui dit qui peut accorder des marques et parler au nom d'une organisation. Si null, `NamedVerifiers` sur les deux options ci-dessous. |
| `verifiers` | `[]` | Les membres qui accordent des marques, par leur identifiant. Personne si vide. |
| `spokespeople` | `{}` | Les membres qui reconnaissent les membres d'une organisation, sous la clé de l'organisation, `type:id`. |
| `proof_name` | `verification-mark` | Le nom d'une preuve de domaine : l'enregistrement TXT `_<name>.<domain>` et le fichier `/.well-known/<name>.txt`. |
| `profile.service` | `null` | Le service qui donne l'adresse du profil d'un sujet. Il passe avant `route`. |
| `profile.route` | `null` | La route de la page de profil ; aucun site ne peut être confirmé sans l'un ni l'autre. |
| `profile.parameter` | `id` | Le paramètre de la route qui prend l'identifiant. |
| `http.timeout` | `5.0` | Les secondes qu'un hôte peut rester muet. |
| `http.max_duration` | `10.0` | Les secondes que peut prendre une lecture entière, ses redirections comprises. |
| `http.max_bytes` | `1048576` | Les octets gardés d'une page ; la bibliothèque lit le premier mébioctet d'une page et 64 Kio d'un fichier. |
| `http.max_redirects` | `3` | Les redirections suivies, chacune vérifiée comme la première adresse. |
| `http.user_agent` | `PhilVerificationMarks/0.1` | Le User-Agent des lectures. |
| `dns.resolver` | `null` | Le service qui lit les enregistrements TXT. |
| `members` | `null` | Le service qui nomme le membre connecté et le membre que tape un vérificateur. Si null, l'identifiant de l'utilisateur Symfony, et le membre tel que tapé. |
| `pages` | `true` | Inscrit les pages, quand TwigBundle est installé. Les fonctions Twig sont inscrites avec Twig dans tous les cas. |
| `layout` | `@PhilVerificationMarks/layout.html.twig` | Le gabarit qu'étendent les pages ; il définit les blocs `title` et `content`. |
| `recheck.after` | `P30D` | Combien de temps après sa dernière vérification un lien ou un domaine est vérifié de nouveau, une durée ISO 8601 de `PT1H` à `P366D`. |
| `recheck.grace` | `P14D` | Combien de temps au-delà une preuve illisible garde sa marque, une durée ISO 8601 d'au plus `P90D`. |
| `recheck.batch` | `100` | Combien de marques vérifie un tour, de 1 à 1000. |
| `recheck.schedule.enabled` | `false` | Vérifie les liens et les domaines selon un horaire de Symfony Scheduler. La recette Flex l'active. |
| `recheck.schedule.every` | `1 hour` | La période des tours, un temps relatif positif. |
| `recheck.schedule.time` | `03:00` | L'heure UTC du jour, `HH:MM`, où part le premier tour. |
| `organizations.names` | `null` | Le service qui nomme l'organisation d'une marque d'appartenance. Si null, les organisations de phil/organizations-bundle quand il est inscrit, sinon aucun : la marque montre la clé. |
| `organizations.type` | `organization` | Le type de sujet des organisations de phil/organizations-bundle. |
| `well_known.enabled` | `false` | Sert `/.well-known/<name>.txt` par phil/well-known-bundle, qui doit être inscrit, ses routes importées. |
| `well_known.name` | `null` | Le nom de la preuve qu'emploie l'autre site ; `proof_name` si null. |
| `well_known.tokens` | `[]` | Les jetons que d'autres sites ont donnés à ce site, 32 caractères hexadécimaux minuscules chacun, servis sur tout hôte que `hosts` ne nomme pas. |
| `well_known.hosts` | `{}` | Les jetons de chaque hôte, sous l'hôte dans sa forme ASCII en minuscules. |
| `privacy.enabled` | `true` | Répond à l'export et à l'effacement de phil/privacy-bundle, quand il est installé. |

Une valeur que le bundle ne prend pas arrête la construction du conteneur avec un message qui la nomme : un vérificateur
donné par adresse courriel, une organisation sans son type, des limites que refuse phil/safe-http, une période de trente
minutes, un jeton en majuscules. De même `well_known` sans phil/well-known-bundle.

Une application dont les utilisateurs se connectent par adresse courriel donne son propre service `members` : la
bibliothèque refuse une adresse courriel comme membre, et l'annuaire par défaut nommerait le membre par elle.
