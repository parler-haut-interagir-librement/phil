<!-- phil-dev source-sha256=ad50360f3cb5e3a9944461d0e712a5a8fc406f024993cdc9849b1d792a51daf5 -->
# Fichiers par locataire

Un stockage Flysystem que `storage.filesystems` énumère est limité au locataire actif : chaque locataire lit et écrit
dans son propre répertoire du stockage, et une liste ne montre que ce répertoire. Le même chemin dans deux locataires
désigne deux fichiers. Sans locataire actif, chaque appel échoue fermé. Les stockages que la liste laisse de côté
restent tels quels : rangez-y les fichiers que tous les locataires partagent.

```yaml
# config/packages/phil_tenancy.yaml
phil_tenancy:
    storage:
        filesystems: [default.storage]
```

Les identifiants sont ceux de services `FilesystemOperator`, comme les stockages de `league/flysystem-bundle`. Chacun
est décoré par `TenantScopedFilesystem`, sous `phil_tenancy.storage.<id>`, et chaque service qui le reçoit reçoit le
stockage limité. Énumérer un identifiant exige `league/flysystem`; sans lui, le conteneur ne se compile pas.

```php
use League\Flysystem\FilesystemOperator;

final readonly class InvoiceArchive
{
    public function __construct(
        private FilesystemOperator $defaultStorage,
    ) {
    }

    /**
     * Written in the directory of the active tenant: the path is the same in every tenant.
     */
    public function keep(string $number, string $pdf): void
    {
        $this->defaultStorage->write('invoices/'.$number.'.pdf', $pdf);
    }
}
```

Typez l'argument avec `FilesystemOperator`, `FilesystemReader` ou `FilesystemWriter` : le décorateur n'est pas un
`League\Flysystem\Filesystem`, et n'a ni `publicUrl()`, ni `temporaryUrl()`, ni `checksum()`. Une adresse publique ou
temporaire est construite par l'application, à partir du chemin dans le stockage décoré, une fois qu'elle a vérifié qui
la demande.

## Le répertoire d'un locataire

| Référence | Répertoire |
|---|---|
| Au plus 64 lettres minuscules, chiffres, traits d'union et soulignés | `tenant.<référence>`, comme `tenant.acme` |
| Toute autre | `tenant-` suivi du SHA-256 hexadécimal de la référence |

Les références se comparent octet par octet, alors que les systèmes de fichiers de macOS et de Windows confondent la
casse : `Acme` et `acme` sont deux locataires, qui y partageraient un répertoire lisible. Une référence qui contient une
majuscule est donc hachée, tout comme une référence qui contient un point, un séparateur, une espace ou tout autre
caractère qu'un système de fichiers ou un stockage d'objets peut refuser. Les deux formes ne se rencontrent jamais,
l'une après un point et l'autre après un trait d'union.

`TenantDirectory::of()` donne le répertoire d'un locataire, pour une migration ou un script qui travaille directement
sur le stockage décoré.

## Ce que fait un appel

| Appel | Dans un locataire | Sans locataire |
|---|---|---|
| Lecture, écriture, suppression, métadonnées, visibilité | Sur le chemin dans le répertoire du locataire | `NoActiveTenant` |
| `listContents()` | Le répertoire du locataire, chemins relatifs à lui | `NoActiveTenant` |
| `move()`, `copy()` | Les deux chemins dans le répertoire du locataire | `NoActiveTenant` |
| `deleteDirectory('')` | Le répertoire du locataire, rien d'autre | `NoActiveTenant` |

Un chemin est normalisé avant que le répertoire du locataire soit placé devant : `reports/../a.txt` est `a.txt` du
locataire, et un chemin qui remonte au-dessus du répertoire du locataire, comme `../tenant.other/a.txt`, est refusé
avec `PathTraversalDetected` de Flysystem, avant d'atteindre le stockage décoré. Un chemin qui contient un caractère de
contrôle est refusé avec `CorruptedPathDetected`.

Le locataire est lu dans `TenantContext` à chaque appel, jamais gardé d'un appel à l'autre : un *worker* qui traite un
message d'un locataire, puis un message d'un autre, écrit les fichiers de chaque message dans le répertoire de son
propre locataire ([integrations.md](integrations.md#messenger)), et une commande lancée avec `--tenant` écrit dans
celui de ce locataire.

## Limites

- Le stockage décoré lui-même n'est pas limité : un service qui le reçoit sous un autre identifiant, ou l'adaptateur,
  atteint le répertoire de chaque locataire. Donnez aux services de l'application l'identifiant que la liste nomme.
- Le répertoire est un préfixe des chemins, pas une permission du stockage : un compartiment partagé par tous les
  locataires reste un seul compartiment. Un locataire dont les fichiers doivent être dans un compartiment ou un disque
  à lui reçoit un stockage à lui.
- Un locataire qui part laisse son répertoire derrière lui : supprimez-le avec `deleteDirectory('')` dans ce
  locataire, ou avec le répertoire que `TenantDirectory::of()` donne, sur le stockage décoré.
