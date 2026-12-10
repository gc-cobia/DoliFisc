# Préparer une CA3 (3310-CA3-SD)

## Avant de calculer

- Validez les factures clients et fournisseurs de la période (les brouillons ne sont pas comptés).
- Saisissez les règlements à leur date réelle (indispensable pour la TVA sur les encaissements).
- Approuvez et payez les notes de frais.
- Validez la déclaration précédente : son crédit (ligne 27) n'est reporté en ligne 22 que si elle est validée ou déposée.

## Créer

« Facturation et paiement > Déclarations de TVA > Nouvelle déclaration », ou le lien « Préparer » d'une échéance du tableau de bord. Choisissez la période (ou « Autre période » avec deux dates). La déclaration est créée en brouillon et calculée ; sa référence est de la forme `CA3-2026-03` (mois) ou `CA3-2026-T1` (trimestre), avec un suffixe si elle existe déjà.

Il n'y a qu'un brouillon par formulaire et par période : une seconde création (double clic compris) est refusée et le message nomme le brouillon existant. Une fois celui-ci validé, une déclaration rectificative peut être créée (suffixe `-2`).

Un avertissement s'affiche si la période ne correspond pas au millésime du formulaire (2026). Pour les autres formulaires, voir [Autres formulaires](autres-formulaires.md).

## Vérifier

1. **Anomalies** (onglet dédié) : « Erreur » signifie que le montant n'est **pas** dans la déclaration ; « À vérifier » qu'il y est selon une hypothèse. Corrigez les pièces ou la configuration, puis « Recalculer ». La fiche et l'onglet signalent aussi en rouge tout montant négatif qui n'a aucune ligne de régularisation : il n'est pas repris.
2. **Détail** : cliquez sur un montant calculé pour voir les pièces, le taux, la part retenue sur la période et les montants avant arrondi. Les noms des tiers ne sont affichés qu'avec le droit de consulter les tiers.
3. **Contrôle avec la comptabilité** (module comptabilité en partie double, écritures transférées) : comparaison indicative avec les comptes 4452, 4456 et 4457, affichée seulement avec le droit de consulter les mouvements comptables.

## Compléter

Sur un brouillon, chaque case est un champ : vide, il affiche le montant calculé ; un montant saisi le remplace (euros entiers positifs ; des centimes sont arrondis à l'euro et un message l'indique). Videz le champ pour revenir au calcul. Les montants saisis sont soulignés.

Les boutons « Enregistrer les saisies » et « Recalculer » restent visibles en bas de l'écran ; « Recalculer » enregistre d'abord les saisies en cours. Les totaux (16, 23, 25, TD, X4, Y4, Z4, 27, X5, 28, Z5, 32) sont recalculés à l'enregistrement, et les saisies conservées lors d'un recalcul.

Les lignes vides sont repliées : « + N lignes vides » déplie un cadre, « Afficher toutes les lignes » déplie le formulaire entier. Le résumé en haut de la page donne la TVA brute, la TVA déductible et le montant à payer ou le crédit.

Sont notamment à saisir à la main, le cas échéant :

- A5, B1, E4 à E6, F4, F5, F9 et les lignes P1, P2, T7 (opérations non reprises automatiquement) ;
- 5B, 2C, 2E, les « dont » 15 et 21 des produits pétroliers et importés, le coefficient 22A ;
- les accises sur les énergies ;
- 26 (remboursement demandé, formulaire 3519 à déposer à part), AA, Y5, Y6, AB ;
- 29 (taxes assimilées) : reprise de l'annexe 3310-A validée de la même période, sinon à saisir ;
- les cases de la page 1 (représentant d'assujetti unique, groupe).

Erreurs bloquant la validation : remboursement inférieur à 760 € (150 € pour une période finissant en décembre) ou supérieur au crédit, transfert supérieur au crédit, accise imputée supérieure à la TVA due, Y5 et Y6 remplies ensemble, ligne AB trop élevée, case « néant » avec des montants, report de crédit devenu obsolète (recalculer).

## Valider et déposer

- « Valider » : la déclaration est figée (ni recalcul ni saisie) et l'échéance indicative est mémorisée.
- « Dévalider » (droit de validation) : retour en brouillon ; refusé tant que l'écriture comptable est dans le grand livre.
- Déposez ensuite la déclaration et payez sur impots.gouv.fr (EFI) ou par un partenaire EDI, en recopiant les montants case par case. **DoliFisc ne transmet rien.**
- « Marquer comme déposée » avec la date, après confirmation : la déclaration ne peut plus être dévalidée ni supprimée.

Seul un brouillon peut être supprimé. Si une déclaration a changé d'état dans une autre fenêtre ou par un autre utilisateur, l'action est refusée : rechargez la page.

## Enregistrer l'écriture comptable

Dès que la CA3 est validée, « Générer les écritures comptables » ouvre l'onglet « Écritures comptables » : il montre l'écriture proposée et ce qui empêcherait de l'enregistrer. « Enregistrer l'écriture » la passe dans le grand livre, au journal des opérations diverses, à la date de fin de la période. Il faut le module « Comptabilité (partie double) », le droit « Valider » de DoliFisc et le droit de créer des mouvements comptables. Les comptes se règlent dans la [configuration](configuration.md).

- **Montants** : ceux de la déclaration, en euros entiers. L'écriture solde les comptes de TVA à l'euro près ; les centimes y restent.
- **TVA autoliquidée** : l'écriture suppose qu'elle a été comptabilisée au crédit du compte d'autoliquidation (`4452`) lors du transfert des factures. Vérifiez-le avant d'enregistrer.
- **Paiement ou remboursement** : il se comptabilise ensuite avec le journal de banque.
- **À saisir à la main** : l'écriture est refusée si l'une des lignes 5B, 2C, AA, AB, X5, Z5, 29, Y5 ou Y6 a un montant (accises, taxes assimilées, groupe...), car DoliFisc ne connaît pas les comptes concernés ; ou si un total saisi à la main la déséquilibre.
- **Corriger** : « Supprimer l'écriture » retire toute la pièce du grand livre, sauf si une ligne est validée ou lettrée, ou si sa période comptable est fermée.

Les autres formulaires ne donnent pas lieu à une écriture.
