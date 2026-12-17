<!-- phil-dev source-sha256=3313c34637c993399cb83d29d9e35682a6a578fa24d6b1e3d96fd0f7d5fa8c52 -->
# Sources automatiques

**État : implémenté et testé.** Quatre sources enregistrent des événements d'elles-mêmes, chacune derrière sa clé sous
`phil_audit.sources` et éteinte par défaut. Chacune écrit par l'`AuditTrail`, et demande donc `serializer` ; en allumer
une sans lui, ou sans le composant qu'elle écoute, fait échouer la construction du conteneur. Chaque ligne qu'elles
écrivent est chaînée, ancrée et vérifiée comme toute autre.

```yaml
phil_audit:
    serializer: App\Audit\CanonicalSerializerV1
    transaction_id: true
    sources:
        doctrine:
            segment: entities                       # the default
            ignore: [updatedAt]                     # fields left out of every entity
            personal_values: App\Audit\PersonalValues   # a PersonalValueKeeper; null, salts are dropped
        security: { segment: security }
        console: { segment: console, exclude: ['app:heartbeat'] }
        messenger: { segment: messages, exclude: ['App\Message\Ping'] }
```

Aucune n'écrit une valeur personnelle en clair. Un compte est nommé par son identifiant `AuditActor`, jamais par son
adresse courriel ; une commande par son nom, jamais ses arguments ; un message par sa classe, jamais son contenu.

## Doctrine

Les changements des entités qui implémentent `Auditable`, enregistrés une fois qu'un *flush* réussit, par l'acteur
courant :

| Action | Sujet | Charge |
|---|---|---|
| `entity.<type>.created` | Le sujet que l'entité nomme après le *flush*, son identifiant connu | `<champ>.new` pour chaque champ donné |
| `entity.<type>.updated` | Le sujet que l'entité nomme | `<champ>.old` et `<champ>.new` pour chaque champ changé |
| `entity.<type>.deleted` | Le sujet que l'entité nommait avant le *flush* | Aucune |

L'action est coupée à 64 caractères. Les changements sont recueillis dans `onFlush` (l'identifiant d'une entité
supprimée a disparu après le *flush*) et écrits dans `postFlush`, après la transaction du *flush* : un *flush* qui
échoue n'enregistre rien.

- **Champs ignorés.** Une propriété marquée `#[AuditIgnore]`, ou un champ nommé dans `ignore`, est laissé de côté. Une
  mise à jour qui ne change que des champs ignorés, comme un horodatage touché à chaque enregistrement, n'écrit aucune
  ligne.
- **Champs personnels.** Une propriété marquée `#[AuditPersonal]` est écrite en engagement salé hexadécimal de sa valeur
  ([commitments-and-erasure.md](commitments-and-erasure.md)), un sel par ligne et par côté. Le sel et la valeur vont au
  `PersonalValueKeeper` nommé par `personal_values`, avec la ligne et la clé de la charge, comme `email.new` ;
  l'application les garde là où elle peut les effacer. Sans gardien, le sel est jeté à l'écriture de la ligne : le
  champ est effacé dès le départ, et l'engagement montre seulement que la valeur a changé. Une valeur personnelle
  `null` reste `null`.
- **Objets intégrés.** Un champ d'un objet intégré (*embeddable*), comme `address.city`, prend la marque de la
  propriété qui le porte.
- **Valeurs.** Un instant à la microseconde avec son décalage ; une énumération par sa valeur, ou son nom ; une entité
  `Auditable` par `type:id` ; un `Stringable` en chaîne ; une liste ou un tableau associatif en JSON ; tout autre objet
  en `null`. Les collections « à plusieurs » ne sont pas suivies.
- **Marques le long de la hiérarchie.** Les propriétés privées d'une superclasse mappée sont lues ; la déclaration la
  plus proche l'emporte.

```php
use Phil\AuditBundle\Application\Attribute\AuditIgnore;
use Phil\AuditBundle\Application\Attribute\AuditPersonal;

#[ORM\Entity]
class Customer implements Auditable
{
    #[ORM\Column] #[AuditPersonal] public string $email;
    #[ORM\Column] #[AuditIgnore] public int $loginCount = 0;
    // …
}
```

## Security

| Action | Acteur | Sujet | Charge |
|---|---|---|---|
| `security.login` | Le compte connecté | — | `firewall`, `authenticator` |
| `security.login_failure` | Personne : l'identifiant tapé est souvent une adresse courriel | — | `firewall`, `authenticator`, `reason` (la clé de message générique, comme `Invalid credentials.`) |
| `security.logout` | Le compte déconnecté | — | — |
| `security.switch_user` | Le compte qui en emprunte un autre | Le compte emprunté (`account`) | — |
| `security.switch_user_exit` | Le compte rendu | Le même | — |

Un utilisateur qui n'implémente pas `AuditActor` n'est nommé par personne.

### Sous un compte emprunté

Chaque événement enregistré pendant qu'un `SwitchUserToken` est dans le stockage de jetons (par une source ou par
l'application, le `security.switch_user_exit` compris) porte dans sa charge `impersonator_identifier`, l'identifiant
`AuditActor` du compte qui a emprunté, à côté de l'acteur, qui est le compte emprunté. Une charge qui a déjà un
`impersonator_identifier` garde le sien. Un emprunteur qui n'implémente pas `AuditActor` n'est pas nommé. Le champ est
dans l'empreinte de la ligne comme tout champ. Une autre façon d'emprunter un compte nomme son emprunteur en faisant de
`ImpersonatorResolver` un alias du service de l'application ([integrations.md](integrations.md)).

## Console

`console.command` à la fin de chaque commande, par l'acteur courant : `command`, `exit_code` et `signal`, le signal qui
l'a interrompue ou `null`. Les noms de `exclude` ne sont pas enregistrés, ni une commande sans nom.

## Messenger

| Action | Charge |
|---|---|
| `messenger.sent` | `message`, `transports` (leurs noms, séparés par des virgules) |
| `messenger.handled` | `message`, `receiver` |
| `messenger.failed` | `message`, `receiver`, `error` (la classe de l'exception du *handler* lui-même), `will_retry` |

`message` est la classe. Les classes de `exclude`, et leurs sous-classes, ne sont pas enregistrées, ni l'`AuditRecorded`
du bundle : chaque ligne en enverrait une autre.

## Une unité de travail

Avec `transaction_id: true`, la charge de chaque événement que l'`AuditTrail` enregistre (par une source ou par
l'application) porte `transaction_id` : 128 bits aléatoires en hexadécimal, les mêmes pour tous les événements d'une
requête principale (de `kernel.request` à `kernel.terminate`), d'une commande console, ou d'un message qu'un worker
traite. Les unités s'emboîtent : les messages de `messenger:consume` ont chacun la leur, et celle de la commande revient
après chacun. Une charge qui a déjà un `transaction_id` garde le sien. Le champ est dans la charge, donc dans
l'empreinte de la ligne : on ne peut pas le changer sans briser la chaîne.

Un message envoyé à un transport porte l'unité de travail qui l'a envoyé dans un `TransactionStamp`, et le worker qui
le traite ouvre cette même unité : les événements du traitement, et les messages qu'il envoie à son tour, portent le
`transaction_id` de la requête, de la commande ou du message à l'origine de tout. Un message déjà estampillé garde son
tampon quand il est renvoyé pour une nouvelle tentative. Un tampon qui n'est pas un identifiant de 1 à 64 lettres,
chiffres, `.`, `_`, `:` ou `-` (un transport n'est pas de confiance) ouvre une unité à lui. `AuditQuery::inTransaction()`
lit toutes les lignes d'une unité ([reading.md](reading.md#une-unité-de-travail)).
