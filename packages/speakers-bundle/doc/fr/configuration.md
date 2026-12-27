<!-- phil-dev source-sha256=dbe47678bc105fb13128e4a840504ddc1efdb547bbcc7095f65ccbfbfc7c57fd -->
# Configuration

La configuration du bundle se trouve sous `phil_speakers` :

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    links:
        keys: ['%env(SPEAKERS_LINK_KEY)%']
        page: 'https://example.org/speakers/space'
        lifetime: 'P90D'
    slides:
        max_bytes: 20971520
        per_talk: 5
    feedback:
        key: '%env(SPEAKERS_FEEDBACK_KEY)%'
    mailer:
        from: 'Spring Days <hello@example.org>'
    attendees: App\Speakers\Attendees
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `connection` | `default` | La connexion DBAL des tables des liens ; celle du gestionnaire d'entités. |
| `layout` | `@PhilSpeakers/layout.html.twig` | Le gabarit que les pages étendent, avec les blocs `title` et `content`. |
| `links.keys` | `[]` | Les clés qui hachent les liens, 32 octets ou plus : la première hache, toutes retrouvent, huit au plus. Sans clé, il n'y a pas d'espace. |
| `links.page` | `null` | L'adresse absolue de la route `phil_speakers_space` ; exigée avec une clé. |
| `links.parameter` | `token` | Le paramètre de l'adresse qui porte le jeton. |
| `links.lifetime` | `P90D` | Combien de temps un lien ouvre après la fin de l'événement, ou après son envoi si l'événement est fini. |
| `slides.directory` | `%kernel.project_dir%/var/speakers/slides` | Où les fichiers sont gardés, hors du dossier public. |
| `slides.max_bytes` | `52428800` | Le plus gros fichier. `upload_max_filesize` et `post_max_size` de PHP s'appliquent aussi. |
| `slides.per_talk` | `10` | Le plus de diapositives par conférence. |
| `slides.inspector` | `null` | Un `SlideInspector` qui accepte un fichier avant qu'il soit gardé. |
| `feedback.key` | `null` | La clé qui cache qui a donné chaque avis, 32 octets ou plus. Sans elle, il n'y a pas de rétroaction. |
| `feedback.window` | `P30D` | Combien de temps après une conférence les avis sont pris. |
| `messages.per_talk` | `5` | Le plus de messages aux inscrits d'une conférence ; `0` pour aucun. |
| `mailer.from` | `null` | L'expéditeur des courriels, `Nom <adresse>` ; les en-têtes du Mailer si nul. |
| `attendees` | `null` | Un `AttendeeDirectory` : qui est inscrit à une conférence. Sans lui, ni liste ni message. |
| `attendee_identity` | `null` | Un `AttendeeIdentity` : qui donne son avis ; l'utilisateur connecté si nul. |
| `member_profiles` | `null` | Un `MemberProfiles` : le profil public d'un compte ; celui de `phil/profiles-bundle` si nul. |
| `privacy.account_kind` | `user` | Le genre des références des comptes, pour `phil/privacy-bundle` et `phil/profiles-bundle`. |

`links.lifetime` et `feedback.window` sont des durées ISO 8601 plus longues que rien, comme `P90D` ou `PT12H`.

Tirez chaque clé au hasard et gardez-la avec les secrets de l'application, par exemple avec `openssl rand -base64 32`.
Pour changer celle des liens, mettez la nouvelle en premier et gardez l'ancienne jusqu'à l'expiration des liens.
Changer `feedback.key` empêche les participants de retrouver leur avis et l'effacement de l'atteindre : gardez-la.
