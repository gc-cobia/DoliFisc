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

La colonne « Saisie » remplace la valeur calculée, case par case, en euros entiers positifs ; un montant saisi avec des centimes est arrondi à l'euro et un message l'indique. Une saisie vide rétablit le calcul. Les totaux (16, 23, 25, TD, X4, Y4, Z4, 27, X5, 28, Z5, 32) sont recalculés. Les saisies sont conservées lors d'un recalcul.

Sont notamment à saisir à la main, le cas échéant :

- A5, B1, E4 à E6, F4, F5, F9 et les lignes P1, P2, T7 (opérations non reprises automatiquement) ;
- 5B, 2C, 2E, les « dont » 15 et 21 des produits pétroliers et importés, le coefficient 22A ;
- les accises sur les énergies ;
- 26 (remboursement demandé, formulaire 3519 à déposer à part), AA, Y5, Y6, AB ;
- 29 (taxes assimilées) : reprise de l'annexe 3310-A validée de la même période, sinon à saisir ;
- les cases de la page 1 (représentant d'assujetti unique, groupe ; CM, OPT, code service et régime, tels qu'imprimés sur votre déclaration préidentifiée), le cadre correspondance, le nombre de virements.

Erreurs bloquant la validation : remboursement inférieur à 760 € (150 € pour une période finissant en décembre) ou supérieur au crédit, transfert supérieur au crédit, accise imputée supérieure à la TVA due, Y5 et Y6 remplies ensemble, ligne AB trop élevée, case « néant » avec des montants, report de crédit devenu obsolète (recalculer).

## PDF, validation, dépôt

- « Générer le PDF brouillon » (brouillons seulement) : formulaire officiel rempli, avec la mention « BROUILLON ». Un texte trop long pour sa case est mis sur deux lignes puis coupé par « … » : relisez le PDF.
- « Valider » : la déclaration est figée (ni recalcul ni saisie), l'identification de la société et l'échéance indicative sont mémorisées et le PDF définitif, sans mention, est généré. Il n'est plus réécrit ensuite.
- « Dévalider » (droit de validation) : retour en brouillon ; le PDF définitif est supprimé.
- Déposez ensuite la déclaration et payez sur impots.gouv.fr (EFI) ou par un partenaire EDI. **DoliFisc ne transmet rien.** Recopiez les montants case par case ; la signature manuscrite n'est pas ajoutée au PDF.
- « Marquer comme déposée » avec la date, après confirmation : la déclaration ne peut plus être dévalidée ni supprimée.

Seul un brouillon peut être supprimé. Si une déclaration a changé d'état dans une autre fenêtre ou par un autre utilisateur, l'action est refusée : rechargez la page. Le formulaire ne comporte ni RUM ni IBAN : le mandat de prélèvement se gère sur l'espace professionnel.
