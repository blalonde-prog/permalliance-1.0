# Thème Permalliance

Thème bloc sur mesure (FSE) pour permalliance.ca. Rebâti le 20 novembre 2026 après la perte des archives du 18-19 septembre, cette fois directement dans Git.

## Ce qui est en place

- **Jetons** — `theme.json` et `assets/css/jetons.css` sont **générés** par `tokens/generer.py` depuis `tokens/figma-2026-11-20.json`, le relevé du fichier Figma. Rien n'est saisi à la main.
- **Polices** — Arimo (substitut métrique de Helvetica Neue, SIL OFL 1.1) et Fraunces italique (SIL OFL 1.1), servies depuis le thème. À remplacer par Helvetica Neue quand la licence web sera achetée.
- **Verre** — boutons (foncé, clair, lime), en-tête, carte de conversion du pied : `assets/css/verre.css`, `entete-pied.css`.
- **En-tête et pied de page** — blocs dynamiques `permalliance/entete` et `permalliance/pied-de-page`, rendus par `partiels/`.
- **Gabarits** — `page`, `page-large`, `page-legale`, `single`, `index`, `404`.

- **Champs ACF** — `inc/acf/champs-sections.php`, **généré** par `inc/acf/gen.py` depuis `inc/acf/descriptions-figma-*.json` (descriptions des composants Figma). 22 sections (Flexible Content `sections`, pages et articles) et 3 blocs d'article (Flexible Content `blocs_article`, articles). Exige ACF Pro ou Secure Custom Fields.
- **Sections** — 25 partiels dans `sections/` (nom du fichier = nom de la mise en page ACF), pièces partagées dans `pieces/` (carte de poste, carte d'article, puces de filtre, état vide). `inc/class-pa-section-rendu.php` pose l'enveloppe (fond, espacement, motif, ancre) et enregistre les blocs `permalliance/sections` et `permalliance/blocs-article` utilisés par les gabarits. Styles : `assets/css/sections.css` ; FAQ et filtres : `assets/js/interface.js`. Les quatre sections de formulaire affichent leur panneau et appellent `do_action( 'pa_formulaire', $type, $args )` — le formulaire lui-même est l'étape suivante.

## Ce qui reste

1. Les quatre formulaires (`inc/formulaires.php`) et la feuille d'états, branchés sur l'extension `permalliance-crm` (filtre `pa_formulaire_reglages`).
2. La bannière de consentement aux témoins.

## Régénérer les champs ACF

```
python3 inc/acf/gen.py
```

Le générateur confronte chaque champ à la description Figma de sa section et **refuse d'écrire** si un champ déclaré n'y figure pas, si un champ nommé par la description manque, ou si l'obligation (●) diverge. Un écart voulu se déclare avec sa raison (`hors=` ou `EXCLUS`). Les clés sont dérivées du chemin du champ : régénérer donne les mêmes clés.

Après un nouveau relevé Figma : créer `inc/acf/descriptions-figma-AAAA-MM-JJ.json` (le plus récent est lu), régénérer, relire le diff.

## Régénérer les jetons

```
python3 tokens/generer.py
```

Après un nouveau relevé Figma : créer `tokens/figma-AAAA-MM-JJ.json` (le plus récent est lu), régénérer, relire le diff.

## Mesures en deux segments

Figma porte trois modes de mesures (Bureau 1280, Tablette 768, Mobile 390) qui ne sont pas alignés — la marge latérale vaut 160 / 48 / 20. Chaque mesure est donc interpolée en deux segments, Mobile → Tablette puis Tablette → Bureau, et les trois valeurs Figma tombent juste à leur largeur.

## Banc de mise en page

Rendu réel dans Chromium, à 390, 768, 1280 et 1600 px :

```
python3 tests/mesure-socle.py http://localhost:8080/contact/ [dossier-captures]
```

66 contrôles : hauteurs, positions relevées dans Figma, débordement horizontal, polices chargées, menu au clavier, et **chaque variable CSS utilisée par le thème doit être définie** (c'est ce contrôle qui a trouvé que WordPress renomme l'espacement `2xl` en `2-xl`).

Sections, dans un WordPress **local** seulement :

```
php tests/test-partiels.php                       # sans WordPress : champs lus = champs déclarés, classes définies, échappement
wp eval-file tests/banc-contenu.php <8 ids de photos> <id d'icône>   # crée « Banc — sections » et « Banc — contact »
python3 tests/rendu-sections.py http://localhost:8080 [captures]    # 22 sections à 390/768/1280, FAQ, filtres, console
python3 tests/conformite-figma.py http://localhost:8080             # cotes des piles Figma au pixel
```

`conformite-figma.py` reprend les textes de la pile « Contact » (283:842 / 283:843) et compare hero, coordonnées et bande CTA au pixel, plus les cotes indépendantes du texte (bande d'images, visuel de la bande citation et du texte et image, cartes de poste) et l'absence d'écart entre sections.

## Décisions et écarts à connaître

- **Champs ACF hors description Figma**, chacun annoncé dans l'aide du champ : sous-champs `libelle`/`lien` des boutons, `libelle` des sujets, `texte`/`ancre` du sommaire, `texte` des points « À retenir » (catalogue du 5 septembre) ; bascule `source` du sommaire (la description dit « générées … ou saisies ») ; `etat_vide` de la grille d'articles (décision du 18 septembre).
- **`destinataire` du formulaire employeur** n'est pas déclaré : les demandes vont dans Recruit CRM (décision du 20 novembre). La description Figma est à mettre à jour.
- **Le hero n'a pas d'`espacement`** : sa description ne le nomme pas, la hauteur en tient lieu. La version de septembre le lui donnait.
- **Valeurs de `fond`** (clair, vert forêt, vert forêt + motif) : seule la description du hero les énonce ; les autres sections les reprennent.

- **Point de rupture de 900 px** pour l'en-tête : dérivé, pas relevé. Figma n'a que 1280 et 390.
- **Accent/XL et Accent/L** n'ont pas de style mobile dans Figma ; leur taille mobile reprend celle de leur homologue Helvetica de même rang (44 et 34 px).
- **Le panneau du menu** n'a pas de cadre dédié dans Figma ; il reprend le verre de l'en-tête, avec un flou doublé.
- **Les liens légaux** dépassent la marge de 54 px dans Figma ; ici ils s'alignent sur 1120.
- **U+202F** (espace fine insécable) n'existe ni dans Arimo ni dans Fraunces : ne pas l'utiliser dans les contenus.

Sections (26 novembre) :

- **Surface des sections claires** : `--pa-surface-section` vaut le primitif blanc fantôme (#F6F6F6), pas `surface/page` (#FFFFFF). À confirmer.
- **Espacement** serré / normal / large → `4xl` / `5xl` / `6xl` (80 / 120 / 160 au bureau, 48 / 64 / 80 au mobile). Les piles Figma posent 120 / 64 partout, sauf le bloc de texte : **96 / 56**, hors échelle — rendu ici à 120 / 64.
- **Texte et image au mobile** : Figma laisse 88 sous le visuel et 64 au-dessus du texte ; rendu symétrique 64 / 64.
- **Bouton à 44 px** (décision du 18 septembre) contre 48 dans les sections Figma : la carte CTA mobile mesure 252 au lieu de 256.
- **Hero** : hauteur 320 / 400 / 480 au bureau seulement ; au mobile elle suit le contenu (pile Contact : 308). Position de l'image non dessinée : colonne de droite au bureau.
- **Bande CTA (rayon 24) et tuile de logo (rayon 12)** : hors échelle dans Figma, ramenées à `rayon/cta` (26) et `rayon/champ` (10).
- **Carte de poste** : n'affiche que la ville ; le type d'emploi (« Permanent, temps plein ») n'est pas encore stocké par l'extension.
- **Salaire** : toujours au format québécois (« 50 000 $ », espaces insécables), quelle que soit la langue du site.
