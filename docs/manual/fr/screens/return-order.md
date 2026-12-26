---
title: Bon de retour
route: returnorder/create_return, returnorder, returnorder/confirmation, returnorder/return_report
permission: return_order.view
summary: Les marchandises qui reviennent — remboursement, échange, et ce qui arrive au stock.
---

# Bon de retour

Un client rapporte quelque chose. Un retour est son propre document ; il ne modifie ni ne
supprime jamais la vente d'origine.

## Créer un retour

1. **Créer un retour** → trouvez la vente d'origine (numéro de facture, client ou code à
   barres).
2. Choisissez les articles et la **quantité** qui revient — les retours partiels sont
   normaux.
3. Marquez chaque article **Bon** (retourne en stock) ou **Défectueux** (abîmé, non
   revendable).
4. Choisissez comment le client est remboursé :

| Rembourser à | Effet |
|---|---|
| **Espèces / mode** | L'argent quitte le tiroir ; le compte du client n'est pas touché. |
| **Compte du client** | Le solde baisse (ou passe en crédit). Aucun argent ne sort. |

5. Confirmez, puis imprimez le reçu de retour.

La **Remarque** que vous tapez est enregistrée sur le retour et imprimée sur le reçu —
servez-vous-en pour « mauvaise taille », « abîmé au transport », ou le nom du client
s'il était de passage.

## Ce que le retour fait aux comptes

- Les ventes **baissent** de la valeur du retour.
- Le stock **monte** pour les marchandises marquées *Bon* ; pas pour *Défectueux*.
- Le solde du client suit le remboursement que vous avez choisi.

## Reçu de retour ou reçu de paiement

Le reçu de retour dit **Retour**. Ne remettez pas à un client un reçu de paiement pour un
retour — les chiffres se ressemblent, et c'est ainsi que les doubles remboursements
arrivent.

## Règles à connaître

- Vous ne pouvez pas retourner plus que ce qui a été vendu sur cette facture.
- Un retour a besoin d'une vraie vente derrière lui. Les marchandises achetées avant
  l'existence du logiciel se traitent par un ajustement de stock, pas par un retour.
- Les retours sont rapportés à part dans [Rapports](help/reports) — ils ne réduisent pas
  en silence les ventes d'une journée à la caisse, ils apparaissent sur leurs propres
  lignes.

## Erreurs fréquentes

- Supprimer ou modifier la vente d'origine au lieu de faire un retour. Cela efface la
  preuve et le mouvement de stock.
- Marquer des marchandises abîmées comme *Bon* : elles retournent en rayon et sont
  revendues.
- Rembourser en espèces quelque chose qui a été acheté à crédit. Remboursez sur le
  compte, sinon le client reçoit de l'argent qu'il n'a jamais donné.

## Voir aussi

- [Liste des ventes](help/sales-list)
- [Inventaire](help/inventory)
- [Caisse](help/pos)
