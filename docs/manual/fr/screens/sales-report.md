---
title: Rapport des ventes
route: reports/sales_report
permission: reports.view
summary: Ce qui s'est vendu dans une période, comment cela a été payé, et si les chiffres concordent.
---

# Rapport des ventes

Le rapport que l'on lit à la fin d'une journée, d'une semaine ou d'un mois.

## Les quatre cartes

| Carte | Signification |
|---|---|
| **Total général** | La valeur des ventes de la période, avant déduction des retours. Le nombre de factures se trouve en dessous. |
| **Payé** | La part déjà encaissée : espèces, virement, carte ou avoir utilisé. La remise accordée se trouve en dessous. |
| **Impayé** | La part vendue à crédit. Elle ne change pas quand le client paie plus tard — un paiement est un remboursement, pas une modification de ce qui a été vendu. |
| **Retours** | La valeur des marchandises retournées dans la période, et le nombre de reçus de retour correspondant. |

**Payé + Impayé = Total général**, toujours. Si cela ne tient pas, c'est un bogue, pas
une erreur de lecture.

## Le bandeau de répartition des paiements

Une puce par mode de paiement utilisé dans la période — Espèces ₦4 500,00, Virement
₦2 000,00, etc. — directement issue des paiements réellement enregistrés. C'est la
façon dont l'argent est arrivé, pas la valeur des commandes : une vente à crédit n'a
aucune puce, car rien n'est arrivé.

> Sur un ancien import, une vente peut afficher un montant payé sans ligne de paiement
> derrière. La répartition est alors inférieure à **Payé** exactement de ce montant —
> c'est l'historique de l'import, pas une erreur de comptage.

> **Acompte utilisé** est un client qui paie avec de l'argent qu'il avait déjà chez
> vous. Aucune espèce nouvelle n'entre — elle passe de son solde à cette vente. Ne la
> comptez pas comme une recette.

## Ce qui n'est PAS dans ce rapport

Les **remboursements** des clients sur d'anciens soldes. C'est de l'argent qui entre,
mais ce ne sont pas des ventes : ils se trouvent sur la
[Liste des paiements reçus](help/repayment-list). La note sous la répartition le dit
à l'écran.

## Filtres

Point de vente, vendeur, mode de paiement et une plage de dates avec raccourcis
(aujourd'hui, 7 derniers jours, 30 derniers, ce mois, mois dernier). La plage choisie
est mémorisée dans ce navigateur.

**Exporter** télécharge exactement ce que les filtres montrent, avec une ligne de total
que la boutique peut confronter aux cartes.

## Utiliser le tableau

Chaque ligne est une vente **ou un retour**. Numéro de commande, client (et qui l'a
servi), mode de paiement, remise, total, ce qui a été payé et ce qui reste dû.

Un retour porte un badge **Retour**, pour que le total des Retours ait toujours une
ligne derrière lui.

Une vente à crédit affiche son mode (**Crédit**) même si aucun argent n'a été reçu —
c'est ce que le client doit, pas une ligne de paiement manquante.

## Erreurs fréquentes

- Comparer le total de ce rapport avec le tiroir. Le tiroir ne contient que les
  **espèces** ; les virements et tickets de carte sont à part, et l'acompte utilisé
  n'apporte aucun argent.
- Oublier le filtre de point de vente et lire une branche comme tout le business.
- Lire **Total général** comme du bénéfice. Le coût des marchandises est dans le
  [Bénéfice et perte](help/pnl-report).

## Voir aussi

- [Liste des paiements reçus](help/repayment-list)
- [Ventes par produit](help/sold-by-products)
- [Ventes au détail](help/retail-sales)
- [Rapports](help/reports)
- [Lire les chiffres](help/read-the-numbers)
