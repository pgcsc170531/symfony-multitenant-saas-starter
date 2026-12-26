---
title: Clients
route: customers/view, customers
permission: customers.view
reviewed: 2026-12-13 00:40
summary: Le registre des clients — ajouter un client, en trouver un, voir ce qu'il doit.
---

# Clients

Chaque personne ou entreprise à qui vous vendez à crédit, plus le client de
passage utilisé pour les ventes au comptant.

## La liste

- Cherchez par nom, téléphone ou e-mail.
- Le **solde** est ce que le client vous doit. Un solde négatif signifie que vous
  détenez son argent.
- **Ajouter**, **Modifier** et **Supprimer** sont des permissions distinctes — un
  caissier peut chercher des clients sans pouvoir les modifier.
- **Exporter** télécharge un tableur des clients que la liste affiche : tous quand
  le champ de recherche est vide, ou seulement les correspondances quand il ne
  l'est pas. Le fichier contient toujours toutes les correspondances, pas
  seulement la page que vous voyez. Chaque ligne porte le nom du client, son
  e-mail, son téléphone, son nombre de ventes et le total dépensé, et le fichier
  s'ouvre avec le nom de votre propre entreprise en haut.
- L'ajout et la modification se font dans un panneau sur cette page : il n'y a
  jamais un second formulaire à moitié rempli à perdre. Les anciens liens
  *Ajouter un client* et *Modifier le client* ouvrent aussi ce panneau.

## Ajouter un client

1. **Ajouter un client** → nom complet (obligatoire), e-mail et téléphone.
2. Enregistrez. Le client est créé à **solde zéro** et peut acheter à crédit tout
   de suite.

> Supprimer un client qui a des ventes, des factures ou des écritures au compte
> est refusé — l'historique doit rester. Désactivez-le ou renommez-le plutôt.

## À quoi sert chaque écran client

| Écran | Usage |
|---|---|
| **Clients** (cette page) | Le registre : ajouter, trouver, modifier, exporter. |
| **Historique / Relevé client** | Tout ce qui s'est passé sur le compte : ventes, paiements, solde courant. C'est l'écran que vous imprimez quand un client conteste ce qu'il doit. |
| **Recevoir un paiement** | L'argent remis au comptoir, depuis le menu. |

## Limites de crédit et clients de passage

- Le **CLIENT DE PASSAGE** ne peut pas acheter à crédit. La caisse le bloque ;
  c'est voulu, parce que personne ne peut réclamer une dette anonyme.
- Le crédit n'est pas plafonné par le logiciel. Si un client doit avoir une
  limite, c'est une règle de la boutique — surveillez le relevé.

### Le compte de passage

La ligne du client de passage en haut de la liste, marquée **Compte de passage**,
est un vrai compte client avec un vrai historique — pas un espace réservé :

- Chaque vente anonyme au comptoir y est enregistrée, donc **Historique** les
  montre toutes, avec les mêmes onglets Ventes, Grand livre et Paiements que
  n'importe quel client.
- Le reçu d'une telle vente porte le nom **Client de passage**.
- **Il ne porte jamais de solde.** C'est un nom de comptoir, pas une personne :
  personne n'est relancé pour lui et personne ne le solde. Une vente à son nom
  est donc payée en entier au comptoir (moins que le total est refusé, et le
  débit aussi), et **Recevoir un paiement** n'est ni proposé sur son historique
  ni accepté par le serveur — il n'a rien à devoir et il n'y a rien à recevoir.
  Son relevé affiche toujours **₦0.00 · Compte à jour**.
- Il ne peut pas être supprimé (la caisse en a besoin comme point de départ).
- La boutique choisit ce compte dans **Paramètres → Profil de l'entreprise →
  client de passage**. Renommez-le si vous préférez « Vente comptoir » ; la
  caisse l'appelle *Client de passage* à l'écran dans tous les cas.

## Erreurs fréquentes

- Créer une seconde fiche pour un client qui existe déjà (cherchez d'abord — deux
  fiches, ce sont deux soldes).
- Encaisser un paiement sur le mauvais client. Il n'y a pas d'annulation ; le reçu
  doit être modifié ou annulé par le super administrateur.
- Supprimer un client pour « effacer » un solde. Cela n'efface rien, et le
  système le refuse.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Voir le registre | `customers.view` |
| Ajouter un client | `customers.add` |
| Modifier un client | `customers.edit` |
| Supprimer un client | `customers.delete` |
| Ouvrir un relevé | `customers.statement` |

## Voir aussi

- [Relevé client](help/customer-statement)
- [Recevoir un paiement](help/receive-payment)
- [Liste des paiements reçus](help/repayment-list)
