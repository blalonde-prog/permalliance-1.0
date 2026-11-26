"""
Conformité au pixel avec les piles Figma (fichier o5NvgHjRTIWKHeVMLynPUi).

    python3 tests/conformite-figma.py http://localhost:8080

Cotes relevées le 26 novembre 2026 par get_metadata sur les instances des piles
« Contact » (283:842 bureau, 283:843 mobile) et « Accueil » (354:1596, 354:1877).
Positions relatives au haut de la section, tolérance 1 px — 2 px pour les cotes
sous plusieurs lignes de Titre/Composant : Figma y compte 26 px par ligne, le
navigateur 26,4 (22 px × 120 %).

Écart voulu : bouton 44 px (décision du 18 septembre) contre 48 dans Figma —
la carte CTA mobile mesure donc 252 au lieu de 256, la section 380 au lieu de 384.
"""
import sys
from playwright.sync_api import sync_playwright

base = sys.argv[1].rstrip("/")
ok = ko = 0

# largeur → { (section, sélecteur, rang) : (x, y, l, h) } ; None = cote non vérifiée
CONTACT = {
    1280: {
        ("hero", None, 0): (0, 0, 1280, 401),
        ("hero", ".pa-surtitre", 0): (160, 90, None, 17),
        ("hero", ".pa-hero__titre", 0): (160, 127, None, 88),
        ("hero", ".pa-hero__chapo", 0): (160, 263, 620, 48),
        ("bloc_coordonnees", None, 0): (0, 0, 1280, 439),
        ("bloc_coordonnees", "h2", 0): (160, 120, 960, 56),
        ("bloc_coordonnees", ".pa-coordonnees__bloc", 0): (160, 224, 293, 51),
        ("bloc_coordonnees", ".pa-coordonnees__bloc", 1): (493, 224, 293, 77),
        ("bloc_coordonnees", ".pa-coordonnees__bloc", 2): (827, 224, 293, 95),
        ("bande_cta", None, 0): (0, 0, 1280, 398),
        ("bande_cta", ".pa-cta", 0): (160, 120, 960, 158),
        ("bande_cta", ".pa-cta h2, .pa-cta .pa-titre-grille", 0): (200, 160, None, 38),
        ("bande_cta", ".pa-cta__sous-titre", 0): (200, 214, None, 24),
    },
    390: {
        ("hero", None, 0): (0, 0, 390, 308),
        ("hero", ".pa-surtitre", 0): (20, 56, None, 17),
        ("hero", ".pa-hero__titre", 0): (20, 93, 350, 39),
        ("hero", ".pa-hero__chapo", 0): (20, 180, 350, 72),
        ("bloc_coordonnees", None, 0): (0, 0, 390, 493, 2),
        ("bloc_coordonnees", "h2", 0): (20, 64, 350, 30),
        ("bloc_coordonnees", ".pa-coordonnees__bloc", 0): (20, 142, 350, 51),
        ("bloc_coordonnees", ".pa-coordonnees__bloc", 1): (20, 225, 350, 77),
        ("bloc_coordonnees", ".pa-coordonnees__bloc", 2): (20, 334, 350, 95, 2),
        ("bande_cta", None, 0): (0, 0, 390, 380),
        ("bande_cta", ".pa-cta", 0): (20, 64, 350, 252),
        ("bande_cta", ".pa-cta h2, .pa-cta .pa-titre-grille", 0): (44, 88, 302, 76),
        ("bande_cta", ".pa-cta__sous-titre", 0): (44, 176, 302, 48),
        ("bande_cta", ".pa-cta .pa-bouton", 0): (44, 248, 302, 44),
    },
}

# Cotes indépendantes du texte, sur la page « Banc — sections ».
SECTIONS = {
    1280: {
        ("bande_images", None, 0): (0, 0, 1280, 580),
        ("bande_citation", ".pa-citation__visuel", 0): (0, 0, 635, 689),
        ("bande_citation", ".pa-citation__texte", 0): (716, None, 404, None),
        ("texte_image", ".pa-texte-image__texte", 0): (160, None, 440, None),
        ("texte_image", ".pa-texte-image__visuel img", 0): (660, None, 460, 331),
        ("grille_postes", ".pa-carte-poste", 0): (160, None, 313, 400),
        ("grille_postes", ".pa-carte-poste", 1): (483, None, 313, 400),
        ("grille_postes", ".pa-carte-poste", 2): (806, None, 313, 400),
    },
    390: {
        ("bande_images", None, 0): (0, 0, 390, 380),
        ("bande_citation", ".pa-citation__visuel", 0): (0, 0, 390, 340),
        ("bande_citation", ".pa-citation__texte", 0): (0, 372, 390, None),
        ("texte_image", ".pa-texte-image__visuel img", 0): (20, None, 350, 252),
        ("grille_postes", ".pa-carte-poste", 0): (20, None, 350, 400),
    },
}

MESURE = """([section, sel, rang]) => {
  const s = document.querySelector('.pa-section--' + section); if (!s) return null;
  const e = sel ? s.querySelectorAll(sel)[rang] : s; if (!e) return null;
  const a = s.getBoundingClientRect(), b = e.getBoundingClientRect();
  return [b.x, b.y - a.y, b.width, b.height];
}"""

JOINTES = """() => [...document.querySelectorAll('.pa-section')].slice(1).map(s => {
  const p = s.previousElementSibling; return p && p.classList.contains('pa-section') ? Math.round(s.getBoundingClientRect().top - p.getBoundingClientRect().bottom) : 0; })"""


def comparer(page, attendu):
    global ok, ko
    for (section, sel, rang), cotes in attendu.items():
        m = page.evaluate(MESURE, [section, sel, rang])
        nom = f"{section} {sel or '(section)'}{'' if not rang else f' #{rang + 1}'}"
        if m is None:
            ko += 1
            print(f"  ✗ {nom} introuvable")
            continue
        tol = cotes[4] if len(cotes) > 4 else 1
        ecarts = [f"{k} {v:.0f}≠{a}" for k, v, a in zip("xylh", m, cotes[:4]) if a is not None and abs(v - a) > tol]
        if ecarts:
            ko += 1
            print(f"  ✗ {nom} : " + ", ".join(ecarts))
        else:
            ok += 1
            print(f"  ✓ {nom}")


with sync_playwright() as p:
    nav = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    for largeur in (1280, 390):
        page = nav.new_page(viewport={"width": largeur, "height": 900})
        for chemin, attendu in (("/banc-contact/", CONTACT), ("/banc-sections/", SECTIONS)):
            print(f"\n— {largeur} px {chemin}")
            page.goto(base + chemin, wait_until="networkidle")
            comparer(page, attendu[largeur])
            j = page.evaluate(JOINTES)
            bon = all(v == 0 for v in j)
            ok, ko = ok + bon, ko + (not bon)
            print(f"  {'✓' if bon else '✗'} sections jointives (écart 0)" + ("" if bon else f" : {j}"))
        page.close()
    nav.close()

print(f"\n{'✓' if not ko else '✗'} {ok} réussis, {ko} échoués")
sys.exit(1 if ko else 0)
