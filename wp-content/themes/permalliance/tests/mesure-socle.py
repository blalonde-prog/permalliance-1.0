"""
Banc de mise en page du socle — rendu réel dans Chromium.

    python3 tests/mesure-socle.py http://localhost:8080/contact/ [dossier-captures]

Mesure, à 390 / 768 / 1280 / 1600 px : hauteur d'en-tête et de pied, logo,
carte de conversion, liens légaux, filet, débordement horizontal, polices.
Valeurs attendues relevées sur les composants Figma 223:58/59 et 183:33/224:426.
"""
import sys
from playwright.sync_api import sync_playwright

url = sys.argv[1]
captures = sys.argv[2] if len(sys.argv) > 2 else None
ok = ko = 0


def check(label, cond, detail=""):
    global ok, ko
    if cond:
        ok += 1
        print(f"  ✓ {label}")
    else:
        ko += 1
        print(f"  ✗ {label}" + (f"\n      → {detail}" if detail else ""))


JS = """() => {
  const r = s => { const e = document.querySelector(s); if (!e) return null; const b = e.getBoundingClientRect(); return {x: b.x, y: b.y + scrollY, w: b.width, h: b.height, r: b.right}; };
  const pied = document.querySelector('.pa-pied');
  return {
    doc: document.documentElement.scrollWidth, vw: innerWidth, docH: document.documentElement.scrollHeight,
    entete: r('.pa-entete'), logo: r('.pa-entete__logo'), cv: r('.pa-entete__cv'), raccourcis: r('.pa-entete__raccourcis'),
    menu: r('.pa-entete__menu'),
    pied: r('.pa-pied'), cta: r('.pa-pied__cta'), legaux: r('.pa-pied__legaux'), filet: r('.pa-pied__filet'),
    piedTop: pied ? pied.getBoundingClientRect().top + scrollY : 0,
    polices: [...document.fonts].filter(f => f.status === 'loaded').map(f => f.family + ' ' + f.style + ' ' + f.weight),
    copyCentre: getComputedStyle(document.querySelector('.pa-pied__copyright')).textAlign,
    linkedin: getComputedStyle(document.querySelector('.pa-pied__linkedin')).color,
  };
}"""

import pathlib, re

THEME = pathlib.Path(__file__).resolve().parent.parent
utilisees = set()
declarees = set()
for f in list((THEME / "assets/css").glob("*.css")) + list((THEME / "templates").glob("*.html")):
    texte = f.read_text(encoding="utf-8")
    utilisees |= set(re.findall(r"var\((--(?:wp|pa)-[a-z0-9-]+)", texte))
    declarees |= set(re.findall(r"(--pa-[a-z0-9-]+)\s*:", texte))
# Variables posées localement par un composant (--pa-b-* bouton, --pa-s-* surface, --pa-f-* formulaire) :
# définies sur l'élément, pas sur :root — elles doivent au moins être déclarées dans une feuille.
LOCALES = re.compile(r"^--pa-(b|s|f)-")

with sync_playwright() as p:
    nav = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    page = nav.new_page(viewport={"width": 1280, "height": 900})
    page.goto(url, wait_until="networkidle")
    vides = page.evaluate("(noms) => noms.filter(n => getComputedStyle(document.documentElement).getPropertyValue(n).trim() === '')",
                          sorted(v for v in utilisees if not LOCALES.match(v)))
    print("\n— variables CSS")
    check(f"les {len(utilisees)} variables utilisées par le thème sont définies", not vides, ", ".join(vides))
    orphelines = sorted(v for v in utilisees if LOCALES.match(v) and v not in declarees)
    check("les variables locales employées sont déclarées dans une feuille", not orphelines, ", ".join(orphelines))
    page.close()
    for largeur in (390, 768, 1280, 1600):
        page = nav.new_page(viewport={"width": largeur, "height": 900})
        page.goto(url, wait_until="networkidle")
        page.evaluate("document.fonts.ready")
        m = page.evaluate(JS)
        print(f"\n— {largeur} px")
        bureau = largeur >= 900
        check("aucun débordement horizontal", m["doc"] <= m["vw"], f"{m['doc']} > {m['vw']}")
        check("en-tête collé au haut de la page", round(m["entete"]["y"]) == 0, str(m["entete"]["y"]))
        check("pied de page collé au bas du document", round(m["pied"]["y"] + m["pied"]["h"]) == m["docH"], f"{m['pied']['y'] + m['pied']['h']} / {m['docH']}")
        check(f"en-tête {80 if bureau else 64} px", round(m["entete"]["h"]) == (80 if bureau else 64), str(m["entete"]["h"]))
        check(f"logo {229 if bureau else 176} px", round(m["logo"]["w"]) == (229 if bureau else 176), str(m["logo"]["w"]))
        check("raccourcis " + ("visibles" if bureau else "masqués"), (m["raccourcis"]["w"] > 0) == bureau)
        check("cible du menu ≥ 44 px", m["menu"]["w"] >= 44 and m["menu"]["h"] >= 44)
        check("carte de conversion 195 × 195", round(m["cta"]["w"]) == 195 and round(m["cta"]["h"]) == 195, str(m["cta"]))
        check("filet pleine largeur", round(m["filet"]["x"]) == 0 and round(m["filet"]["w"]) == largeur, str(m["filet"]))
        check("polices Arimo et Fraunces chargées",
              any(f.startswith("Arimo") for f in m["polices"]) and any(f.startswith("Fraunces") for f in m["polices"]), str(m["polices"]))
        check("icône LinkedIn en lime #DAFF56", m["linkedin"] == "rgb(218, 255, 86)", m["linkedin"])
        if largeur == 1280:
            check("pied de page 800 px", round(m["pied"]["h"]) == 800, str(m["pied"]["h"]))
            check("logo à x 160 (marge)", round(m["logo"]["x"]) == 160, str(m["logo"]["x"]))
            check("carte de conversion à x 925", round(m["cta"]["x"]) == 925, str(m["cta"]["x"]))
            check("carte à y 172 dans le pied", round(m["cta"]["y"] - m["piedTop"]) == 172, str(m["cta"]["y"] - m["piedTop"]))
            check("liens légaux : bord droit à 1120", round(m["legaux"]["r"]) == 1120, str(m["legaux"]["r"]))
            check("bouton CV : bord droit + menu dans la marge", m["menu"]["r"] <= 1127, str(m["menu"]["r"]))
            check("copyright centré", m["copyCentre"] == "center")
        if largeur == 390:
            check("logo à x 20", round(m["logo"]["x"]) == 20, str(m["logo"]["x"]))
            check("carte de conversion à x 20", round(m["cta"]["x"]) == 20, str(m["cta"]["x"]))
        page.click("[data-pa-menu]")
        page.wait_for_timeout(450)
        pan = page.evaluate("() => { const b = document.querySelector('[data-pa-panneau]').getBoundingClientRect(); return {h: b.height, y: b.top, focus: document.activeElement.closest('[data-pa-panneau]') !== null}; }")
        check("menu : le panneau s'ouvre sous l'en-tête et occupe l'écran", pan["h"] > 400 and round(pan["y"]) == (80 if bureau else 64), str(pan))
        check("menu : le focus entre dans le panneau", pan["focus"])
        if captures:
            page.screenshot(path=f"{captures}/menu-{largeur}.png")
        page.keyboard.press("Escape")
        check("menu : Échap referme et rend le focus au bouton",
              page.evaluate("() => document.querySelector('[data-pa-panneau]').hidden && document.activeElement.matches('[data-pa-menu]')"))
        if captures:
            page.screenshot(path=f"{captures}/socle-{largeur}.png", full_page=True)
        page.close()
    nav.close()

print(f"\n{'⚠' if ko else '✓'}  {ok} réussis, {ko} échoués\n")
sys.exit(1 if ko else 0)
