---
title: Recevoir un paiement
route: debit/receive_payment
permission: debit.receive_payment
summary: Encaisser de l'argent contre le solde dû d'un client et imprimer le reçu.
---

# Recevoir un paiement

Un formulaire, un seul travail : un client vous remet de l'argent contre ce qu'il
doit.

> Ce n'est **pas** la caisse. Une vente normale passe par la Caisse. Cet écran ne
> règle qu'un solde existant.

## Étape par étape

1. **Cherchez** le client par nom ou téléphone et choisissez-le.
2. L'écran affiche le **solde dû** avant ce paiement.
3. Saisissez le **montant payé** — les paiements partiels sont permis.
4. Choisissez le **mode de paiement** — Espèces, Virement ou Carte. *Crédit
   client* est une vente à crédit, pas de l'argent : il n'est jamais proposé pour
   un encaissement.
5. Ajoutez une note si cela aide plus tard (« payé au comptoir, compté par
   Aisha »).
6. **Validez**.

Un reçu s'ouvre, montrant :

- le nom du client et le montant payé **maintenant**,
- le **solde restant dû** après ce paiement,
- le numéro du reçu (`RCP` et six chiffres), la date et l'heure, qui l'a reçu, et
  le mode.

Remettez le reçu au client. Il réimprime exactement les mêmes chiffres plus tard —
le solde imprimé est celui enregistré à ce moment-là, jamais celui d'aujourd'hui.

## Ce que signifie le solde

| Solde | Signification |
|---|---|
| Positif | Le client vous doit ce montant. |
| Zéro | Compte soldé. |
| Négatif | Vous détenez son argent — il paiera sa prochaine course. |

## Payer plus que dû

Payer plus que le solde est permis : le compte passe en avoir et la prochaine
course du client peut utiliser l'**avoir**. Le reçu intitule le solde « Avoir —
crédit en votre faveur » pour que la boutique le voie comme de l'argent qu'elle
détient pour le client, et non comme une dette.

## Erreurs fréquentes

- Enregistrer un paiement qui n'a jamais été reçu — cela cache une vente manquante
  et rend la caisse du jour fausse.
- Utiliser la Caisse pour enregistrer un règlement. Cela crée une vente de rien ;
  utilisez cet écran.
- Modifier un reçu pour corriger une faute dans la *note* — c'est sans risque.
  Modifier le **montant** change le solde du client ; ne le faites que si l'argent
  était réellement différent.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Recevoir un paiement | `debit.receive_payment` |
| Modifier un reçu | **Super administrateur seulement** |
| Annuler un reçu | **Super administrateur seulement** |
| Rétablir un reçu annulé | **Super administrateur seulement** |

Annuler ne supprime rien : l'écriture reste dans le grand livre marquée comme
annulée, elle cesse de compter dans le solde, et le papier porte `Annulé`.
La rétablir remet l'argent **et** écrit le rétablissement (date et auteur) à côté
de la note d'origine. Les deux mouvements sont visibles sur le reçu.

## Voir aussi

- [Liste des paiements reçus](help/repayment-list)
- [Relevé client](help/customer-statement)
- [Clients](help/customers)
