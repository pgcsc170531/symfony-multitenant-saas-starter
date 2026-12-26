---
title: Bons de commande
route: purchase_order/po_view, purchase_order, purchase_order/create_purchase_order, purchase_order/editpo, purchase_order/viewpo, purchase_order/receivepo
permission: purchase_order.view
summary: Commander du stock chez un fournisseur, le réceptionner, et solder ce que vous devez.
---

# Bons de commande

Acheter du stock correctement : la commande, la livraison et le paiement au fournisseur
sont trois faits distincts, et le logiciel les tient séparés.

## La vie d'un bon de commande

| Étape | Ce qui se passe | Le stock bouge ? |
|---|---|---|
| **Créé** | Vous listez ce que vous commandez et à qui. | Non |
| **Reçu** | La marchandise est arrivée ; vous confirmez les quantités réellement reçues. | **Oui** — le stock monte |
| **Soldé** | Vous avez payé le fournisseur. | Non |

Une commande peut être reçue et soldée le même jour, ou reçue maintenant et soldée la
semaine prochaine — le grand livre fournisseur garde ce que vous devez.

## En créer un

1. **Créer un bon de commande** → choisissez le fournisseur (ajoutez-le d'abord dans
   [Fournisseurs](help/suppliers)).
2. Ajoutez les produits, les quantités et le **prix d'achat** convenu.
3. Enregistrez. Rien n'a encore bougé.

## Réceptionner

1. Ouvrez la commande → **Recevoir**.
2. Saisissez la quantité réellement arrivée — elle peut être inférieure à celle
   commandée.
3. Confirmez.

Le stock augmente au point de vente où vous réceptionnez, et le grand livre fournisseur
montre la facture que vous devez maintenant.

> Réceptionnez ce qui est arrivé, pas ce que vous espériez. Une livraison courte est
> normale ; la saisir comme complète crée tranquillement du stock fantôme.

## Solder (payer le fournisseur)

Depuis la commande ou depuis [Fournisseurs](help/suppliers) : saisissez le montant payé,
la date à laquelle l'argent a quitté la boutique et le mode. Les paiements partiels
conviennent — le grand livre garde le solde.

## Approvisionnement depuis une entreprise liée

Quand une entreprise à laquelle vous êtes lié vous vend depuis sa Caisse, la vente
arrive ici automatiquement comme un bon de commande marqué **Fourni par** le nom de
l'entreprise liée. Réceptionnez-le comme toute autre commande : le stock monte et le
grand livre fournisseur enregistre la dette. Sur l'écran de réception, vous choisissez
**Payé intégralement** si vous avez soldé le fournisseur maintenant, ou **Non payé —
solder plus tard** pour le garder au grand livre fournisseur — la vente d'origine du
fournisseur n'impose ni l'un ni l'autre.

## Retourner à un fournisseur

**Créer un bon de retour fournisseur** fait l'inverse : la marchandise repart, le stock
baisse et ce que vous devez au fournisseur diminue. Il faut l'autorisation de retour.

## Modifier et supprimer

- Modifiez seulement avant l'arrivée de la marchandise.
- Supprimer retire une commande créée par erreur.
- Une commande **reçue** ne peut pas être simplement supprimée — retournez la
  marchandise, sinon le chiffre du stock mentira.

## Erreurs fréquentes

- Marquer une commande reçue avant l'arrivée de la marchandise, pour « s'en
  débarrasser ».
- Solder un fournisseur sans date — le paiement tombe le mauvais jour et les chiffres de
  caisse dérivent.
- Commander la même livraison deux fois parce que la première n'a pas été enregistrée.

## Voir aussi

- [Fournisseurs](help/suppliers)
- [Inventaire](help/inventory)
- [Rapports](help/reports)
