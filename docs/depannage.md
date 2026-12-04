# Dépannage

| Symptôme | Cause probable et solution |
|---|---|
| Activation refusée | Le pays de la société n'est pas la France ou un DOM : « Configuration > Société/Organisation ». |
| Pas de menu | Droit « Consulter » absent, ou menu « Facturation et paiement » non affiché pour l'utilisateur. |
| « Accès refusé » | Droit manquant, ou utilisateur externe (rattaché à un tiers). |
| Une facture n'apparaît pas | Brouillon ; hors période ; sur les encaissements sans règlement dans la période ; ligne écartée (voir les anomalies) ; règle « Ne pas reprendre ». |
| Montant plus faible que la facture | Règlement partiel ou acompte : voir la « part retenue » dans le détail. |
| Anomalie « Taux sans ligne » | Taux étranger ou erroné : corrigez la ligne ou saisissez le montant à la main. |
| Achat à l'étranger non autoliquidé | Pays du fournisseur manquant, ou TVA saisie sur la facture. |
| Achat en ligne 20 au lieu de 19 | Le produit ou la ventilation n'a pas de compte commençant par un préfixe d'immobilisation. |
| Ligne 22, 24, 29 ou acompte vide | La déclaration d'origine est en brouillon ou absente : validez-la, puis recalculez. |
| Anomalie « Importation » sur une CA12 | La CA12 n'a pas de ligne d'importation : voir [Autres formulaires](autres-formulaires.md). |
| Montant négatif « NON REPRIS » | Aucune ligne de régularisation : à régulariser à la main. |
| Validation impossible | Erreurs bloquantes affichées sur la fiche ; « Recalculer » si la précédente a changé. |
| SIRET ou numéro de TVA absent du PDF | Longueur incorrecte (14 chiffres ; `FR` + 11 caractères) : un numéro incomplet n'est pas imprimé. |
| Erreur « TCPDI is disabled » | La constante `MAIN_DISABLE_TCPDI` est définie : la retirer. |
| « Le PDF n'a pas pu être généré » | Le détail est dans le journal Dolibarr. Un PDF vierge de `assets/cerfa/<millésime>/` manque (réinstallez le module), TCPDI est désactivé ou le dossier des documents n'est pas accessible en écriture. |
| « Un brouillon existe déjà » | Ouvrez le brouillon nommé dans le message depuis le tableau de bord, ou supprimez-le. |
| « Modifiée ou supprimée entre-temps » | Une autre fenêtre ou un autre utilisateur a changé la déclaration : rechargez la page. |
| « Erreur de base de données » | Consultez le journal Dolibarr. |
| « Jeton de sécurité absent ou expiré » | Rechargez la page et recommencez. |
| Texte terminé par « … » sur le PDF | Il ne tient pas dans la case : raccourcissez-le. |
| Liste du tableau de bord tronquée | 200 déclarations au plus sont affichées : filtrez par année, formulaire ou état. |
| Écart avec la comptabilité | Écritures non transférées, TVA sur les encaissements, opérations diverses, arrondis. |

Les PDF sont rangés dans le dossier de documents de Dolibarr, sous `dolifisc/<référence>/`. Pour une autre erreur, consultez le journal PHP du serveur et le journal Dolibarr (module « Syslog »).
