# Catalog Search for WooCommerce — mode d’emploi

Recherche produit live, légère, pour WooCommerce. Elle ne remplace pas la recherche WordPress.

## Installation

1. Activer WooCommerce, puis Catalog Search for WooCommerce.
2. Les tables sont créées à l’activation. Le catalogue est indexé quelques secondes plus tard (WP-Cron). Avant ça, le champ peut rester vide.
3. Dans l’éditeur de site, placer le bloc **Catalog Search for WooCommerce** sur le modèle boutique / archive produit.
4. Ouvrir **Réglages → Catalog Search for WooCommerce**.

Le shortcode `[tllocs_search]` affiche la même loupe hors thème blocs.

## Réglages

- **Disposition** — verticale (pleine largeur, sous le titre) ou horizontale (alignée avec les voisins). Placez le bloc dans la rangée voulue ; le plugin ne déplace pas le HTML du thème.
- **Ouverture** — voile (page atténuée, champ centré) ou popover (panneau sous l’icône).
- **Couleur du voile** — `#RRGGBBAA`. Les deux derniers chiffres règlent l’opacité. La boutique reste visible derrière.
- **Statistiques** — désactivées par défaut. Une fois cochées, seul un commit est enregistré (Entrée, clic résultat, ou vide stable). Pas d’IP, pas de compte.

## Utilisation

- Ouvrir avec la loupe.
- Fermer avec la **croix** du panneau, Échap, un clic sur le fond, ou un second clic sur la loupe.
- Taper au moins deux caractères. Les résultats viennent du titre, du SKU (y compris les variations) et des catégories.
- Chaque résultat est une ligne : photo, nom, prix. En promotion, l’ancien prix est barré. Un produit variable affiche sa fourchette. Sans photo, un carré vide garde les lignes alignées.
- Les produits masqués ou « catalogue seulement » n’apparaissent pas. Les ruptures de stock suivent le réglage WooCommerce « masquer les produits en rupture ».

## Confidentialité

Si les stats sont activées, un cookie aléatoire `tllocs_vid` (30 jours, HttpOnly) sert uniquement à dédoublonner. Un texte type est proposé dans **Réglages → Confidentialité**.
