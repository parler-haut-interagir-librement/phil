<!-- phil-dev source-sha256=4b2578f3bdb32aaf3dcf596486162f686a8efa2d993aeed8e84a8736913b96ad -->
# Supprimer un compte

`AccountDeletions` supprime un compte par étapes, sur `symfony/workflow` : une demande, un délai pendant lequel la
personne peut changer d'avis, un export, puis l'effacement de chaque module, par `SubjectExport` et `SubjectErasure`.

| Transition | De | Vers | Quand |
|---|---|---|---|
| `cancel` | `requested` | `cancelled` | Pendant le délai, par la personne. |
| `export` | `requested` | `exported` | Une fois le délai écoulé. |
| `erase` | `exported` | `erased` | Juste après l'export. |

Le workflow est le service `phil_privacy.account_deletion_workflow`, nommé `phil_privacy_account_deletion`. Ses
événements sont distribués comme d'habitude, et c'est ainsi qu'une application répond à une étape :

```php
#[AsEventListener('workflow.phil_privacy_account_deletion.completed.export')]
public function deliver(CompletedEvent $event): void
{
    $deletion = $event->getSubject();
    $document = $this->archive->get($deletion->exportReference());
    // Send it to the person: their account is erased when this listener returns.
}
```

`workflow.announce` est le seul événement laissé de côté, sauf si `account_deletion.workflow_announce` est vrai : après
chaque transition, elle demanderait à chaque garde des transitions alors permises.

## La personne

Une demande désigne une personne par l'identifiant opaque sur lequel chaque module indexe ses enregistrements
(`DataSubject`) : un UUID, un `sub` OIDC, un numéro de client. **Jamais une adresse courriel** : la demande survit au
compte, pour qu'un effacement puisse être rejoué après la restauration d'une sauvegarde. La classe de l'utilisateur de
l'application dit quel identifiant la désigne, en implémentant `DataSubjectUser`.

## Ce qui garantit quoi

- **Une seule exécution par personne.** Chaque étape s'exécute sous un verrou de `symfony/lock`, nommé d'après une
  empreinte de l'identifiant, et la demande est relue une fois le verrou obtenu. Une annulation qui gagne la course est
  vue.
- **Une étape s'arrête quand son verrou est perdu.** Le verrou dure 900 secondes et est renouvelé avant chaque module de
  l'export et de l'effacement, avant l'écriture de l'archive et avant chaque enregistrement d'une place. Une étape dont
  le verrou a expiré et a été pris par un autre *worker* s'arrête là et laisse la demande à sa dernière place enregistrée
  ([Verrous et longs travaux](export-and-erasure.md#verrous-et-longs-travaux)).
- **Un échec est repris, pas recommencé.** La place est enregistrée après chaque étape. Un export est écrit une fois. Un
  effacement qui échoue par `ErasureIncomplete` laisse la demande à `exported`, pour être relancé ; les effaceurs sont
  idempotents.
- **Les messages portent des identifiants.** `AdvanceAccountDeletion` porte l'identifiant de la demande,
  `ProcessDueAccountDeletions` et `RunRetention` rien du tout. L'export ne voyage jamais dans un message : c'est le
  dossier entier de la personne, écrit dans une `ExportArchive`, et ce qui circule est sa référence. L'archive est le
  bon de dépôt : aucun message n'a besoin du `ClaimCheckSerializer` de Messenger.
- **Les journaux portent des identifiants.** Une ligne nomme la demande et, en cas d'échec, les modules. Jamais la
  personne, et jamais le texte d'une exception, qu'un module aurait pu remplir de renseignements personnels.
- **Les transports portent des identifiants.** Un effacement échoué parvient à Messenger sous la forme
  d'`AccountErasureIncomplete`, qui nomme la demande et les modules et n'enchaîne aucune exception précédente. Messenger
  copie le message de ce qu'un gestionnaire lance, et de chaque exception précédente, dans l'`ErrorDetailsStamp` de
  l'enveloppe qu'il envoie aux transports de reprise et d'échec : l'exception d'un effaceur, comme une erreur de clé en
  double qui cite une adresse, ne les atteint jamais.

## L'exécuter

Le délai est vérifié par un balayage. Avec `symfony/scheduler` installé, le calendrier `phil_privacy` le lance :

```bash
bin/console messenger:consume scheduler_phil_privacy
```

`ProcessDueAccountDeletions` envoie un `AdvanceAccountDeletion` par demande échue, toutes, lues 100 à la fois, après avoir
retiré les exports expirés. Acheminez ces messages vers un transport comme tout autre : un effacement qui échoue lève, si bien
que Messenger le relance, et le balayage suivant y revient de toute façon. Sans transport, le balayage les exécute
lui-même ; il continue après une demande qui échoue, puis se termine par une `AccountDeletionSweepFailed`, qui nomme les
demandes et les classes des échecs. Ni une suppression qui échoue ni un transport en panne ne garde un export expiré.

Sans planificateur, lancez `phil:privacy:deletions` depuis cron. La commande continue après une suppression qui échoue,
quelle que soit l'erreur, et se termine en échec une fois les autres faites. Elle nomme les demandes par leur
identifiant et une erreur inattendue par sa classe, jamais par son message, qui pourrait citer la personne.

### Un transport d'échec à part

Donnez aux messages de confidentialité un transport et un transport d'échec à eux, pour que leurs échecs soient gardés
à part de ceux de l'application, peu de temps, et retirés une fois la demande close :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            privacy:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { queue_name: privacy }
                failure_transport: privacy_failed
                retry_strategy: { max_retries: 3, delay: 60000, multiplier: 4 }
            privacy_failed:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { queue_name: privacy_failed }
        routing:
            Phil\PrivacyBundle\Application\Message\AdvanceAccountDeletion: privacy
```

Un message de `privacy_failed` contient l'identifiant d'une demande et les noms des modules qui ont échoué, et ses
estampilles. Retirez-le une fois la demande close, que ce soit un balayage ou une reprise qui ait effacé la personne
depuis :

```bash
bin/console messenger:failed:remove --transport=privacy_failed 42 --force
```

et retirez le reste selon une courte rétention, depuis cron :

```bash
bin/console messenger:failed:remove --transport=privacy_failed --failed-before='-7 days' --force
```

Le balayage revient quand même à une demande dont le message a été retiré : le transport d'échec est un registre des
échecs, pas l'endroit où le travail attend.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.phil_privacy`.
La planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker*
qui redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le
verrou `scheduler_phil_privacy`, dans un seul *worker* à la fois. Après un arrêt, chaque message manqué entre-temps
tourne une fois : une exécution prend chaque suppression due et chaque purge du calendrier de conservation quand elle
tourne.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_privacy:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## Comme un workflow

Avec [`erasure_workflow`](erasure-workflow.md#suppressions-de-compte) activé, l'étape d'effacement ouvre une demande
d'effacement sous l'identifiant de la suppression, une seule fois, au lieu d'exécuter chaque module dans le balayage. La
suppression reste à `exported` pendant que les modules s'exécutent, chacun réessayé séparément, et le balayage suivant
la ferme une fois la demande terminée. Une demande qu'un exploitant a fermée comme échouée laisse la suppression à
`exported`, pour que l'exploitant décide.

## L'export

L'export est l'archive ZIP d'une réponse d'accès, un fichier JSON par module et un `README.txt`
([export-and-erasure.md](export-and-erasure.md#larchive-dune-réponse-daccès)). `EncryptedExportArchive` la garde comme
fichier `0600` d'un répertoire `0700` (`account_deletion.export_directory`), scellée par libsodium sous une clé dérivée
du secret de l'application par HKDF, pendant `account_deletion.export_retention`. À partir de son expiration, lue sur l'horloge de
`pages.clock`, un export se lit comme absent avant d'être ouvert, même si le fichier attend le balayage ; chaque balayage
retire ceux qui ont expiré, et les fichiers temporaires qu'un processus tué a laissés il y a plus d'un jour.

L'archive est écrite à mesure que les modules répondent : chacun est interrogé, son fichier compressé et scellé, puis
oublié avant le suivant. La mémoire que prend un export est celle de son plus gros module, puisqu'un
`PersonalDataExporter` donne un tableau. Votre propre archive est écrite de la même façon quand elle implémente
[`StreamingExportArchive`](extension-points.md#streamingexportarchive). Un module qui échoue, ou un verrou perdu avant la
fin, ne publie rien.

## Les tables

`phil_privacy_account_deletion` contient les demandes. `PrivacySchemaListener` l'ajoute, avec les tables des autres
fonctionnalités utilisées, au schéma que génère l'ORM : `doctrine:migrations:diff` écrit donc la migration. Une
application sans Doctrine les crée à partir de `PrivacyTables::configure()`, dont le troisième argument donne les
tables, ou nomme son propre `account_deletion.store`, et ne reçoit alors aucune table.

Les suppressions de compte sont actives quand `symfony/security-bundle` est parmi les bundles du noyau : l'application a
alors des comptes. `account_deletion.enabled` les force à actives ou éteintes ; actives sans le verrou, l'horloge ou un
stockage, la construction échoue. Éteintes, rien d'elles n'est enregistré et la table n'est pas ajoutée ; voir
[Installation](installation.md#les-tables).

Les identifiants, les personnes, les références d'export et les empreintes de jeton se comparent octet par octet. Sur
MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, ces colonnes prennent `utf8mb4_bin` :
`PrivacySchemaListener` donne à `PrivacyTables::configure()` la plateforme de sa connexion, et une application qui
l'appelle elle-même passe la plateforme comme second argument. Sans elle, les personnes `Alice` et `alice` partageraient
une demande de suppression.

Une demande fermée est gardée jusqu'à ce qu'une règle de conservation sur le stockage `phil_privacy_account_deletion` la
retire : son identifiant est ce à partir de quoi un effacement est rejoué après une restauration.
