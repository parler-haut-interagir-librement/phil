<!-- phil-dev source-sha256=61cac35802f6faaa9ae90ce33f72abc7021cc562155e447046b7be840b316812 -->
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
    consent_connection: default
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
| `consent_store` | `null` | Le service de `ConsentStoreInterface`, le magasin propre à l'application. |
| `consent_connection` | `null` | La connexion Doctrine dont la table `phil_sms_consent` garde les changements, comme `default` ; pas avec `consent_store`. |
| `replies.stop`, `replies.start`, `replies.help` | `null` | La réponse à chaque mot-clé reçu ; `null` ou un texte vide n'en envoie aucune. |
| `remote_event_consumers` | `[]` | Les noms des webhooks de `symfony/webhook` dont le bundle lit les rapports SMS. |

Un fournisseur comme Twilio répond déjà lui-même à STOP sur la plupart des numéros : laissez alors `replies.stop` vide,
sinon le destinataire reçoit deux réponses.

La preuve du consentement doit survivre au processus. Sans `consent_store` ni `consent_connection`, les changements
vivent en mémoire et se perdent à la fin de chaque processus : le bundle l'accepte hors production seulement, et refuse
de démarrer dans l'environnement `prod`.

## La table des consentements

Avec `consent_connection`, `DbalConsentStore` garde une ligne par changement dans `phil_sms_consent`, toujours ajoutée
seulement : le numéro en E.164, le statut, l'instant en UTC à la seconde, la source et la preuve, et pour un texto reçu
le SHA-256 de son identifiant et l'heure de son envoi. Avec `doctrine/orm`,
un écouteur de schéma ajoute la table au schéma de cette connexion, pour que `doctrine:migrations:diff` écrive la
migration qui la crée. Sans l'ORM, `ConsentTable::configure()` donne la table à une migration à vous :

```php
public function up(Schema $schema): void
{
    ConsentTable::configure($schema);
}
```

### Mise à niveau depuis 0.2

La table gagne deux colonnes qui peuvent être nulles, `message_digest` et `message_at` ; chaque ligne est gardée, et les
textos lus avant n'en ont pas. Exécutez la migration **avant** que le nouveau code réponde : d'ici là, aucun consentement
n'est enregistré ni lu. Avec `doctrine/orm`, `doctrine:migrations:diff` l'écrit. Sans lui, dans une migration à vous :

```sql
ALTER TABLE phil_sms_consent ADD message_digest VARCHAR(64) DEFAULT NULL;
ALTER TABLE phil_sms_consent ADD message_at DATETIME DEFAULT NULL; -- TIMESTAMP(0) WITHOUT TIME ZONE on PostgreSQL
```

Une ligne qui ne se lit plus comme un changement de consentement lève `UnreadableConsentRecord` au lieu d'être
sautée : un retrait laissé de côté laisserait passer le texto suivant.
