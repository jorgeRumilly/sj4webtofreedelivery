# Changelog – sj4webtofreedelivery

## [2.0.2] – 2026-12-20

### Corrections
- Paliers de remise (`sj4web_paymentdiscount`) de nouveau affichés : depuis la prise en compte des avoirs `sj4web_ordercredits`, le module s'arrêtait dès que le port était gratuit. Or les paliers commencent au-dessus du seuil de livraison gratuite, ils n'étaient donc plus jamais affichés. Le port gratuit ne masque plus que le message de livraison gratuite.

### Tests
- `tests/tiers.php` : 23 cas. Nouveaux : port déjà gratuit (paliers toujours annoncés, plus de message de livraison) et passage complet par `getWidgetVariables()` avec un vrai panier au port gratuit (406 €, -5 % annoncé). 2 échouent sur la 2.0.1.

## [2.0.1] – 2026-11-28

### Corrections
- Paliers de remise (`sj4web_paymentdiscount`) : un palier n'est plus annoncé si son bon ne peut s'appliquer à aucun produit du panier (restrictions produits, marques, catégories de la règle panier, via `CartRule::checkProductRestrictionsFromCart`). Exemple : -3 % réservé à une marque, plus annoncé sur un panier sans cette marque.
- Un palier dont le code de bon n'existe plus dans PrestaShop est ignoré (avant : annoncé à « 0 % »).
- Plus de montant restant négatif (« Plus que -20,00 € ») quand le dernier palier est atteint sans que son bon soit dans le panier.
- Paliers renumérotés après filtrage (le palier suivant était cherché par clé).

### Tests
- `tests/tiers.php` (CLI, base locale, données temporaires supprimées) : 17 cas (avec/sans la marque, 200 à 520 €, bon présent ou non, panier vide, code absent). 7 échouent sur l'ancien code.

## [1.0.0] – Version initiale stable

### Ajouts
- Affichage du montant restant pour bénéficier de la **livraison gratuite** ou d'une **remise**
- Paramétrage complet depuis le back-office :
    - Seuils personnalisables pour la livraison et la remise
    - Choix du type de remise (montant fixe ou pourcentage)
    - Montant minimum optionnel pour afficher la remise
    - Messages complémentaires personnalisables
    - Couleurs personnalisables (fond, texte, sous-titre)
- Exclusion de certaines catégories de produits
- Système de hooks activables :
    - `displayCartAjaxFreeShipp` *(hook personnalisé pour mini-panier et blocs sans hook natif)*
    - `displayCartModalContent`
    - `displayRightColumn`
    - `displayReassurance`
- Utilisation du nouveau système de traduction PrestaShop (`trans()`)

### Techniques
- Nécessite PHP ≥ 7.4 (compatible avec PrestaShop 1.7.8 à 8.x)
- Rendu conditionnel selon les règles panier (pays, produits, catégories, remises existantes)
- Code modulaire et évolutif
# 2026-07-18

- Hide the free-shipping progress message when the effective shipping cost is already zero, including payment-credit gift cards.
- Reuse the `sj4web_ordercredits` shipping eligibility base when available.
