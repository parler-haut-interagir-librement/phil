<!-- phil-dev source-sha256=9c2ce8e57f19eaff934b607580e56111f14b123e416977e1dd523866b0e85d89 -->
# Les téléchargements

```php
use Phil\PodcastBundle\Application\Downloads;

$downloads->totals([$episode->id]);                                     // ['0197…' => 1204]
$downloads->daily($episode->id, new DateTimeImmutable('-30 days'), new DateTimeImmutable()); // ['2027-04-10' => 87, …]
```

Le compte se fait à la manière des lignes directrices de l'IAB sur la mesure des balados ; il n'est ni certifié ni
identique en tout point :

- Un auditeur — une adresse et un agent utilisateur — compte **une fois par épisode et par jour**. Un jour est un jour
  UTC, là où les lignes directrices prennent 24 heures quelconques : qui écoute avant et après minuit compte deux fois.
- Une demande de moins d'**une minute** d'audio ne compte pas. Plusieurs demandes courtes ne s'additionnent pas, et
  c'est ce qui est demandé qui compte, que tout ait été reçu ou non.
- Un robot qui dit en être un ne compte pas, ni une demande sans agent utilisateur.
- Les personnes derrière une même adresse avec la même application comptent pour une seule.

## Ce qu'un autre hébergeur a compté

Un balado qui vient d'un autre hébergeur apporte son compte, jour par jour ou en un seul total mis à un jour, comme celui
de la publication :

```php
$downloads->carryOver($episode, new DateTimeImmutable('2021-04-10'), 1204);
```

Le nombre est gardé à côté de ce qui est compté ici, et `totals()` et `daily()` additionnent les deux. Donné de nouveau
pour le même jour, un nombre remplace le précédent : une migration exécutée deux fois ne double rien ; `0` l'enlève. Deux
jours différents s'additionnent.

## Ce qui est gardé

Aucune adresse n'est gardée. Une empreinte de l'adresse et de l'agent utilisateur représente l'auditeur jusqu'à la fin
du jour, faite par `phil/ip-anonymizer` avec un sel aléatoire que le cache oublie quand le jour finit : ensuite,
personne ne peut dire à qui elle était, ni relier deux jours. `phil:podcast:purge` supprime alors les empreintes ; les
nombres restent.

- Le pool de `downloads.cache` est partagé par tous les serveurs, et n'est ni enregistré ni sauvegardé. Le `cache.app`
  par défaut est un répertoire du serveur, où le sel du dernier jour compté reste jusqu'à ce que le suivant le
  remplace : exécutez la purge chaque jour. Avec plusieurs serveurs, nommez un pool dans Redis ou Memcached ; deux
  serveurs qui commencent un jour au même instant peuvent en compter deux fois les premiers auditeurs.
- Un cache vidé en cours de journée tire un autre sel, et les auditeurs du jour peuvent compter de nouveau.
- Derrière un mandataire, réglez `framework.trusted_proxies` : sans cela, tout le monde a l'adresse du mandataire.

Un échec du compte est journalisé et n'arrête jamais une personne qui écoute. Mettez `downloads.enabled` à `false` pour
ne rien compter.
