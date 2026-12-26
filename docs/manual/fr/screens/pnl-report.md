---
title: Rapport Bénéfice et perte
route: pnl/pnl_report
permission: pnl.view
reviewed: 2026-12-13 01:15
summary: Chaque vente et chaque retour avec son coût et sa marge, et ce qui reste après les coûts.
---

# Rapport Bénéfice et perte

L'activité du mois, commande par commande : ce que chaque vente a rapporté, ce que les
marchandises avaient coûté, et la marge qui restait. Puis les coûts de fonctionnement,
et le bénéfice après eux.

## Les quatre chiffres

| Chiffre | Ce qu'il signifie |
|---|---|
| **Total des ventes** | Tout ce qui a été facturé dans la période, taxe comprise. La taxe collectée est affichée en dessous — ce n'est pas votre argent. |
| **Bénéfice brut** | Ventes − coût des marchandises − taxe. Le pourcentage est la marge sur ces ventes. |
| **Dépenses** | Loyer, carburant, salaires — chaque dépense saisie et approuvée (pas les brouillons). |
| **Bénéfice net** | Bénéfice brut − dépenses. **C'est le chiffre à comparer avec la banque.** |

## Le tableau

Une ligne par vente, la plus récente en premier, avec son coût, sa taxe et sa marge (et
le % de marge). Un **Retour** apparaît sur sa propre ligne avec tous les chiffres
négatifs : il reprend donc la vente et le bénéfice que cette vente avait comptabilisé.
Un Bénéfice et perte qui ignore les remboursements flatte le mois — celui-ci ne le fait
pas.

Les modes de paiement sont listés tels qu'ils ont été réellement enregistrés : une vente
payée moitié espèces moitié virement affiche les deux.

## Filtrer

- **Point de vente** — tous ou un seul. Un opérateur de branche ne voit jamais que le
  sien.
- **Date de début / Date de fin** — les deux journées entières. Les boutons rapides (Ce
  mois, Mois dernier, 30 derniers jours, Année en cours) remplissent les deux champs.

La période affichée est imprimée sous le titre.

## Exporter

**Exporter** télécharge le même tableau en tableur — nom du business, période, chaque
ligne, et une ligne de total. Les colonnes d'argent sont de vrais nombres, la colonne de
marge peut donc être vérifiée dans Excel contre les chiffres ci-dessus.

## À lire comme ceci

- Le bénéfice brut vous dit si **les prix et les coûts** sont bons.
- Le bénéfice net vous dit si **le business** est bon.
- Un mois avec un bénéfice brut solide et un bénéfice net négatif est un mois où le
  problème vient des frais généraux, pas de la vente.

## Dans un restaurant

Si le type de business est *Restaurant*, le rapport le dit en haut : dans une cuisine,
le « coût des marchandises » ne veut pas dire grand-chose (personne n'achète une
assiette à un prix d'achat). Utilisez le rapport **Coût de fonctionnement** pour la
marge propre à la cuisine. Les chiffres du Bénéfice et perte eux-mêmes ne changent pas.

## Erreurs fréquentes

- Prendre le total des ventes pour du bénéfice. La taxe et le coût des marchandises ne
  sont pas à vous.
- Oublier de saisir les dépenses. Une colonne de dépenses vide fait paraître chaque mois
  bon et le solde bancaire faux.
- Lire une mauvaise semaine comme un mauvais mois — un gros achat peut tomber sur une
  seule période.

## Voir aussi

- [Mouvement des produits](help/product-movement)
- [Graphique bénéfice et perte](help/pnl-graph)
- [Dépenses](help/expenses)
