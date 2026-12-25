<!-- phil-dev source-sha256=11b7ba65019f6a74ebc05c83835ec2a494166940951f879730235f02a45b6a95 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qu'une application fait quand elle passe d'une version mineure de `phil/open-badges-bundle` à la suivante. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.1 à la 0.2

Un badge émis par le bundle se vérifie comme avant, et les services, les options et les gabarits de la 0.1 restent.

Les URL des listes d'état nomment maintenant l'origine d'`issuer.id`, quel que soit l'hôte de la requête. Quand des
attestations ont été signées à une autre adresse du site, nommez-la :

```yaml
phil_open_badges:
    public_origin: 'https://www.example.org'
```

Un document sécurisé par une preuve Data Integrity est refusé quand un contexte y est écrit, ou quand il écrit une
propriété ou un type connu sous son IRI complet. Une application qui signe ou accepte ses propres termes nomme leur
contexte par URL, et donne son document par l'option `contexts` :

```yaml
phil_open_badges:
    contexts:
        'https://example.org/contexts/v1': '%kernel.project_dir%/config/jsonld/example-v1.json'
```
