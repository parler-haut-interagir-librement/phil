<!-- phil-dev source-sha256=fa0f8fb026479ca959755ff8300421127b95ff2f378b0df3e903a0c004fa8089 -->
# Purger les vieux segments

Une piste gardée pour toujours garde pour toujours les faits de chaque compte, identifiants compris. La purge retire
les segments dont la dernière ligne est plus vieille qu'une durée de conservation, **en entier**, et garde ce qui
prouve qu'ils étaient là : leurs ancres, et une ligne qui consigne la purge.

```yaml
# config/packages/phil_audit.yaml
phil_audit:
    serializer: App\Audit\CanonicalSerializerV1
    anchor_reader: App\Audit\ObjectLockAnchors
    purge:
        older_than: P7Y              # an ISO 8601 duration above zero
        segment: audit.purges        # the service segment each purge is recorded in
        connection: audit_purge      # an account that may delete; the trail's connection when null
```

```bash
bin/console phil:audit:purge --dry-run          # what would be purged
bin/console phil:audit:purge                    # with the configured retention
bin/console phil:audit:purge --older-than=P10Y  # or another one
```

## Ce qui est purgé

- **Des segments entiers seulement.** Un segment dont la tête (sa dernière ligne) a été enregistrée avant maintenant
  moins la durée de conservation est retiré de sa première ligne à cette tête. Un segment qui a une ligne récente est
  gardé en entier : couper une chaîne au milieu laisserait des lignes dont aucune ancre ne fixe le lien. Choisissez des
  segments qui vieillissent ensemble, par exemple un par année (`orders.2026`) ou un par site ([sites.md](sites.md)).
- **Seulement ce qu'une ancre tient.** Un segment est purgé une fois qu'une ancre tient à la fois sa première ligne et
  sa tête : ce qui est retiré a d'abord été fixé hors de la base de données. Un segment assez vieux qu'aucune ancre ne
  tient est gardé et signalé, et la commande échoue ; lancez `phil:audit:anchor`, puis purgez de nouveau.
- **Jamais le segment de service.** Le segment où les purges sont consignées reste ; il compte quelques lignes par
  année.

## Ce qui reste

- **Les ancres.** Le bundle n'y touche jamais ; sur un stockage en ajout seul, personne ne le peut
  ([anchoring.md](anchoring.md)).
- **Une ligne de purge**, ajoutée au segment de service **avant** qu'une ligne soit retirée, pour qu'une purge
  interrompue soit aussi dans la piste. C'est une ligne comme les autres (chaînée, ancrée, vérifiée), de type `purge`,
  avec les faits `audit.purge` et le sujet `audit.segment` nommé d'après le segment purgé. Sa charge est dans
  l'encodage propre au bundle, `phil-audit-purge-1`, que la vérification lit sans votre `CanonicalSerializer` : le
  segment, sa première séquence et son hash, sa séquence de tête, son hash et son instant.

## Comment la vérification lit une purge

`phil:audit:verify` lit d'abord le segment de service, en garde les lignes de purge intactes et, pour chaque segment :

- les ancres écrites pour les lignes retirées (elles commencent à la première ligne retirée et ont été écrites au plus
  tard à la purge) sont retirées du contrôle, plutôt que lues comme une réécriture ;
- l'une d'elles doit avoir la tête que nomme la ligne de purge, sinon les lignes retirées n'ont jamais été fixées, ce
  qui est une alarme ;
- une première ligne qui se lie à cette tête, à la séquence qui la suit, reprend la chaîne : une ligne ajoutée pendant
  la purge n'est jamais retirée, et se vérifie là où elle est.

Une ligne de purge modifiée après son écriture n'est pas intacte et ne retire aucune ancre : les ancres des lignes
qu'elle prétend avoir retirées redeviennent des alarmes. Un segment purgé puis écrit de nouveau recommence à la
séquence 1, et ses nouvelles ancres se vérifient comme d'habitude.

## Le compte qui supprime

`phil_audit_row` est écrite par un compte qui peut seulement insérer et sélectionner. La purge a besoin de `DELETE` :
donnez-lui un compte à elle sur une connexion à elle (`purge.connection`), dont seule `phil:audit:purge` se sert. Des
lignes retirées à la main, sans ligne de purge, lèvent les alarmes de toute autre réécriture quand leur segment est
vérifié. La vérification liste toutefois les segments à partir de la table : un segment retiré en entier à la main
n'est pas listé, et se trouve en le vérifiant par son nom (`phil:audit:verify orders`), par rapport à ses ancres.

## Sans la table du bundle

Avec `connection: null`, enregistrez vous-même `Purging` sur votre dépôt, une implémentation de `SegmentPurger`, votre
`AnchorReader`, l'`AuditTrail`, une horloge et le segment de service, et passez ce segment à `TrailVerification` comme
troisième argument ([extension-points.md](extension-points.md)).
