# Catalog Search for WooCommerce — mode d’emploi

Recherche produit live et légère pour WooCommerce : un index compact dans deux tables, des résultats classés, la correction des fautes de frappe, et un panneau qui ne s’impose pas.

## Installation

1. Activer WooCommerce, puis Catalog Search for WooCommerce.
2. Les tables sont créées à l’activation. Le catalogue est indexé quelques secondes plus tard (WP-Cron). Avant ça, le champ peut rester vide.
3. Dans l’éditeur de site, placer le bloc **Catalog Search for WooCommerce** sur le modèle boutique / archive produit.
4. Ouvrir **Réglages → Catalog Search for WooCommerce**.

Le shortcode `[tllocs_search]` affiche la même loupe hors thème blocs.

### Placer le bloc

- La loupe est dessinée dans la couleur de texte qu’elle hérite. Sur un thème sombre, choisissez une couleur de texte sur le bloc lui-même : sélectionner le bloc → Styles → Couleur → Texte. Une couleur de fond transforme l’icône en pastille ronde.
- Dans un bloc **Rangée** (à côté du nombre de résultats, du tri, d’un autre champ de recherche…), le bloc se place en ligne quel que soit le réglage Disposition, donc il ne pousse jamais ses voisins hors de l’écran.
- Marge et remplissage sont disponibles sur le bloc.

## Réglages

### Affichage

- **Disposition** — verticale (pleine largeur, sous le titre) ou horizontale (alignée avec les voisins). Placez le bloc dans la rangée voulue ; le plugin ne déplace pas le HTML du thème.
- **Ouverture** — voile (page atténuée, champ centré) ou popover (panneau sous l’icône).
- **Couleur du voile** — `#RRGGBBAA`. Les deux derniers chiffres règlent l’opacité. La boutique reste visible derrière.
- **Résultats affichés** — nombre de suggestions dans le panneau (4 à 20). S’il y a plus de correspondances, un lien « Voir les N résultats » suit.

### Recherche

- **Chercher aussi dans** — titre, SKU (parent et variations) et catégories sont toujours indexés. Cochez étiquettes, marques, valeurs d’attributs (couleur, taille, matière…) et/ou les 60 premiers mots de la description courte pour les ajouter. L’enregistrement réindexe le catalogue en arrière-plan. Moins de champs = index plus petit et correspondances plus serrées.
- **Fautes de frappe** — quand rien ne correspond, le mot indexé le plus proche est essayé (une lettre d’écart, deux à partir de sept lettres). Le panneau affiche alors « Résultats pour “…” » avec l’orthographe retenue.
- **Recherches récentes** — les cinq dernières recherches du visiteur apparaissent quand le champ est vide. Conservées dans le navigateur (localStorage) uniquement ; rien n’est envoyé au serveur. Le visiteur peut les effacer depuis le panneau.
- **Page de résultats** — Entrée dans le panneau mène à la page de recherche produits WooCommerce. Si cette case est cochée, cette page liste les mêmes produits dans le même ordre que les suggestions, et la correction des fautes s’y applique aussi. Un tri choisi par le visiteur (prix, date…) est conservé.

### Index

Sous le formulaire : nombre de produits indexés, nombre d’entrées, date de la dernière reconstruction complète, et un bouton **Reconstruire l’index**. La reconstruction laisse l’index actuel répondre tant que le nouveau n’est pas prêt. Les produits sont réindexés automatiquement à l’enregistrement (éditeur, REST, WP-CLI, import CSV), au changement de statut de stock ou de visibilité, au changement d’une variation, et quand une catégorie, étiquette, marque ou valeur d’attribut est renommée ou supprimée. Utilisez le bouton après un import massif ou si un produit semble manquer.

### Statistiques

Désactivées par défaut. Une fois cochées, seul un commit est enregistré : Entrée, clic sur un résultat, ou recherche restée sans résultat. Pas d’IP, pas de compte. Deux tableaux apparaissent en dessous : les termes les plus tapés, et ceux tapés sans résultat — une bonne liste de produits à ajouter ou de mots à mettre en étiquette ou dans une description courte.

## Utilisation

- Ouvrir avec la loupe. Fermer avec la **croix**, Échap, un clic sur le fond, ou un second clic sur la loupe.
- Taper au moins deux caractères. Chaque mot tapé doit correspondre. Six mots au plus sont utilisés. Les mots courts (le, la, de, the, and…) sont ignorés sauf s’il n’y a qu’eux.
- Les résultats sont classés : SKU exact d’abord, puis mot exact du titre, puis mot qui commence le titre, puis préfixes dans le titre, puis catégories, marques, étiquettes, attributs et description. À score égal, les meilleures ventes passent devant.
- Chaque résultat est une ligne : photo, nom avec les lettres tapées en gras, SKU (quand c’est lui qui a matché) et catégorie, prix. En promotion, l’ancien prix est barré. Un produit variable affiche sa fourchette.
- **↓ / ↑** parcourent les résultats, **Entrée** ouvre le produit surligné, **Début / Fin** sautent au premier ou au dernier.
- **Entrée** sans résultat surligné mène à la page de résultats.
- Les SKU matchent avec ou sans séparateurs : « abc123 » trouve « ABC-123 ».
- Les produits masqués ou « catalogue seulement » n’apparaissent pas. Les ruptures de stock suivent le réglage WooCommerce « masquer les produits en rupture ».

## Multilingue

Avec Polylang ou WPML, chaque produit est indexé avec sa langue et le panneau ne liste que les produits de la langue courante du visiteur. Filtres pour d’autres configurations : `tllocs_doc_lang( $lang, $product_id )` et `tllocs_current_lang( $lang )`.

## Filtres pour développeurs

- `tllocs_stopwords( array $words )` — mots courts ignorés dans les requêtes.
- `tllocs_is_searchable( bool $searchable, int $product_id, WC_Product $product )` — exclure ou inclure un produit.
- `tllocs_doc_lang`, `tllocs_current_lang` — voir ci-dessus.

Route REST : `GET /wp-json/tllocs/v1/q?q=…` renvoie `{ "items": [...], "total": n, "q": "requête corrigée" | null }`. Chaque élément a `t` (titre), `u` (URL), et éventuellement `i` (vignette), `p` (prix), `r` (prix barré en promotion), `c` (catégorie), `k` (SKU).

## Confidentialité

Si les stats sont activées, un cookie aléatoire `tllocs_vid` (30 jours, HttpOnly) sert uniquement à dédoublonner. Un texte type est proposé dans **Réglages → Confidentialité**. Les recherches récentes ne quittent jamais le navigateur.
