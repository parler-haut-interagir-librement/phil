<!-- phil-dev source-sha256=90f9ea6d9a751b0a79e5621d500a4d077633437364521e3a98bd67d569fcc7e7 -->
# Configuration

La configuration du bundle se trouve sous `phil_sms` :

```yaml
# config/packages/phil_sms.yaml
phil_sms:
    enabled: true
    from: '+15145550100'
    require_mobile: true
    max_segments: 10
    default_region: CA
    consent_store: App\Sms\DoctrineConsentStore
    replies:
        stop: 'You will receive no more texts. Reply START to resume.'
        start: 'Welcome back. Reply STOP to stop the texts.'
        help: 'Texts of the club. Reply STOP to stop them.'
    remote_event_consumers: [twilio]
```

| Option | Défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `from` | `null` | Le numéro ou le nom de l'expéditeur, pour les textos envoyés et les réponses ; `null` le laisse au transport. |
| `require_mobile` | `true` | Refuse un numéro que son plan de numérotation ne donne pas comme mobile (ou comme fixe ou mobile, comme en Amérique du Nord). |
| `max_segments` | `10` | Le plus de segments qu'un texto envoyé peut prendre, de 1 à 255. |
| `default_region` | `null` | Le pays ISO 3166-1 alpha-2, en majuscules, des numéros qu'un fournisseur rapporte sans leur indicatif. |
| `consent_store` | `null` | Le service de `ConsentStoreInterface` ; `null` garde les changements en mémoire, perdus à la fin du processus. |
| `replies.stop`, `replies.start`, `replies.help` | `null` | La réponse à chaque mot-clé reçu ; `null` ou un texte vide n'en envoie aucune. |
| `remote_event_consumers` | `[]` | Les noms des webhooks de `symfony/webhook` dont le bundle lit les rapports SMS. |

Un fournisseur comme Twilio répond déjà lui-même à STOP sur la plupart des numéros : laissez alors `replies.stop` vide,
sinon le destinataire reçoit deux réponses.

La preuve du consentement doit survivre au processus : donnez un magasin de l'application à `consent_store` en
production. Le bundle n'en fournit pas encore qui s'appuie sur une base de données.
