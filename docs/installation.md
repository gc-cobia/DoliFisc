# Installation

## Prérequis

- Dolibarr 24 ou 25, PHP 8.2 ou plus, MariaDB/MySQL.
- Société dont le pays est la France métropolitaine ou un DOM (Guadeloupe, Martinique, Guyane, La Réunion, Mayotte), tenue en euros. L'activation est refusée pour un autre pays.
- Modules Dolibarr « Tiers » et « Factures » (activés automatiquement). Les factures fournisseurs et les notes de frais sont prises en compte lorsque leurs modules sont activés.
- Module « Comptabilité (partie double) » pour enregistrer l'écriture de la CA3 (facultatif).

## Installation

1. Décompresser l'archive du module dans `htdocs/custom/` (dossier `htdocs/custom/dolifisc`), ou l'envoyer par « Accueil > Configuration > Modules > Déployer un module externe ».
2. « Accueil > Configuration > Modules », famille « Gestion financière » : activer **DoliFisc**. Les tables `llx_dolifisc_declaration` et `llx_dolifisc_declaration_line` sont créées.
3. Donner les droits aux utilisateurs (fiche utilisateur ou groupe, onglet « Permissions ») :

| Droit | Permet |
|---|---|
| Consulter | tableau de bord, fiches, détail, anomalies |
| Créer, calculer, corriger | créer, recalculer, saisir des montants |
| Valider | valider, dévalider, marquer comme déposée ; enregistrer et supprimer l'écriture comptable, avec les droits correspondants du module de comptabilité |
| Supprimer | supprimer un brouillon |

Le droit « Consulter » est nécessaire pour tous les autres. Les utilisateurs externes (rattachés à un tiers) n'ont jamais accès au module.

4. Compléter la [configuration](configuration.md).

Les entrées « Déclarations de TVA » et « Nouvelle déclaration » apparaissent dans le menu de gauche de « Facturation et paiement ».

## Multi-sociétés

Les déclarations et leurs réglages sont propres à chaque entité. Chaque déclaration reprend les pièces visibles par son entité, partages du module multi-sociétés compris.

## Désactivation et mise à jour

La désactivation conserve les tables et les réglages. Pour mettre à jour : remplacer le dossier `htdocs/custom/dolifisc`, puis désactiver et réactiver le module.
