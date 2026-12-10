# DoliFisc

Module Dolibarr (24 et 25, PHP 8.2 ou plus) pour les entreprises françaises : préparation des déclarations de TVA à partir des factures clients, des factures fournisseurs et des notes de frais : montants de chaque case du formulaire à recopier sur impots.gouv.fr, et écriture comptable de la CA3.

Formulaires pris en charge : **3310-CA3-SD** (CA3), **3310-A-SD**, **3517-S-SD** (CA12), **3517-AGR-SD** (CA12A), **3514-SD** et **3519-SD**.

**DoliFisc prépare les déclarations, il ne les télétransmet pas** (ni EDI ni EFI). Les montants proposés sont à vérifier avant tout dépôt.

## Documentation

- [Installation](docs/installation.md)
- [Configuration](docs/configuration.md)
- [Préparer une CA3](docs/utilisation-ca3.md)
- [Autres formulaires et reports](docs/autres-formulaires.md)
- [Règles de calcul et limites](docs/calcul-et-limites.md)
- [Dépannage](docs/depannage.md)
- [Développement](docs/developpement.md)

## Licence

GPL v3 ou ultérieure, voir [LICENSE](LICENSE). Les formulaires CERFA vierges du dossier `dev/cerfa/` sont des documents de l'administration fiscale française.
