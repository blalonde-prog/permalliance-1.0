"""
Banc de rendu des sections — WordPress LOCAL rempli par tests/banc-contenu.php.

    python3 tests/rendu-sections.py http://localhost:8080 [dossier-captures]

À 390 / 768 / 1280 px : les 22 sections de la page « Banc — sections »,
débordement horizontal, images chargées, motif chargé, FAQ (fermée, réponses
présentes dans le DOM, ouverture au clic), puces de filtre, erreurs console ;
puis les blocs de l'article (sommaire relié aux H2, encadré, signature).
"""
import sys
from playwright.sync_api import sync_playwright

base = sys.argv[1].rstrip("/")
captures = sys.argv[2] if len(sys.argv) > 2 else None
ok = ko = 0
ATTENDUES = [
    "hero", "bande_images", "texte_riche", "texte_deux_colonnes", "texte_image", "bande_citation",
    "grille_secteurs", "etapes_numerotees", "liste_services", "cartes_listes", "faq", "temoignages",
    "logos_partenaires", "grille_postes", "grille_articles", "article_en_vedette", "bande_cta",
    "formulaire_candidature", "formulaire_depot_cv", "formulaire_employeur", "formulaire_contact",
    "bloc_coordonnees",
]


def check(label, cond, detail=""):
    global ok, ko
    if cond:
        ok += 1
        print(f"  ✓ {label}")
    else:
        ko += 1
        print(f"  ✗ {label}" + (f"\n      → {detail}" if detail else ""))


ETAT = """() => {
  const sections = [...document.querySelectorAll('.pa-section')].map(s => [...s.classList].find(c => c.startsWith('pa-section--')).slice(12));
  const larges = [...document.querySelectorAll('body *')].filter(e => { const b = e.getBoundingClientRect(); return b.width > 0 && (b.right > innerWidth + 1 || b.left < -1) && !e.closest('[aria-hidden="true"], .pa-entete__panneau'); })
    .filter(e => getComputedStyle(e).position !== 'fixed').slice(0, 5).map(e => e.className + ' ' + Math.round(e.getBoundingClientRect().right));
  const imgs = [...document.querySelectorAll('main img, .pa-section img')];
  const motif = document.querySelector('.pa-motif');
  const reponses = [...document.querySelectorAll('.pa-faq__reponse')];
  return {
    sections, doc: document.documentElement.scrollWidth, vw: innerWidth, larges,
    imgs: imgs.length, imgsKo: imgs.filter(i => !i.complete || i.naturalWidth === 0).map(i => i.src).slice(0, 3),
    motif: motif ? getComputedStyle(motif, '::before').backgroundImage : '',
    faqFermees: reponses.filter(r => r.getBoundingClientRect().height < 1).length, faqTotal: reponses.length,
    faqTexte: reponses.every(r => r.textContent.trim().length > 0),
    js: document.documentElement.classList.contains('pa-js'),
  };
}"""

with sync_playwright() as p:
    nav = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    for largeur in (390, 768, 1280):
        print(f"\n— {largeur} px")
        page = nav.new_page(viewport={"width": largeur, "height": 900})
        # php -S ne passe pas /favicon.ico à WordPress : l'icône de site n'est pas l'objet de ce banc.
        page.route("**/favicon.ico", lambda r: r.fulfill(status=204))
        erreurs, echecs = [], []
        page.on("console", lambda m: m.type == "error" and erreurs.append(m.text))
        page.on("pageerror", lambda e: erreurs.append(str(e)))
        page.on("requestfailed", lambda r: echecs.append(r.url))
        page.on("response", lambda r: r.status >= 400 and echecs.append(f"{r.status} {r.url}"))
        page.goto(f"{base}/banc-sections/", wait_until="networkidle")
        page.evaluate("async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { scrollTo(0, y); await new Promise(r => setTimeout(r, 40)); } scrollTo(0, 0); }")
        page.wait_for_load_state("networkidle")
        e = page.evaluate(ETAT)

        check("22 sections dans l'ordre", e["sections"] == ATTENDUES, e["sections"])
        check("aucun débordement horizontal", e["doc"] <= e["vw"], f"{e['doc']} > {e['vw']} : {e['larges']}")
        check(f"{e['imgs']} images chargées", e["imgs"] > 0 and not e["imgsKo"], e["imgsKo"])
        check("motif chargé (::before)", "motif-tuile.svg" in e["motif"], e["motif"])
        check("aucune requête en échec", not echecs, echecs[:3])
        check("classe pa-js posée", e["js"])
        check("FAQ fermée au chargement", e["faqFermees"] == e["faqTotal"] == 3, f"{e['faqFermees']}/{e['faqTotal']}")
        check("réponses FAQ présentes dans le DOM", e["faqTexte"])

        bouton = page.locator(".pa-faq__question button").first
        bouton.click()
        page.wait_for_timeout(400)
        ouverte = page.evaluate("() => document.querySelector('.pa-faq__reponse').getBoundingClientRect().height")
        check("FAQ s'ouvre au clic", bouton.get_attribute("aria-expanded") == "true" and ouverte > 10, ouverte)
        bouton.click()
        page.wait_for_timeout(400)
        check("FAQ se referme", bouton.get_attribute("aria-expanded") == "false")

        grille = page.locator(".pa-section--grille_postes")
        total = grille.locator("[data-pa-termes]").count()
        puce = grille.locator("[data-pa-filtre]:not([data-pa-filtre=''])").first
        if puce.count():
            puce.click()
            visibles = grille.locator("[data-pa-termes]:visible").count()
            check(f"puce de filtre ({total} → {visibles} cartes)", puce.get_attribute("aria-pressed") == "true" and 0 < visibles < total, visibles)
            check("annonce du filtre", grille.locator("[data-pa-annonce]").inner_text().strip() != "")
            puce.click()
            check("puce désactivée → toutes les cartes", grille.locator("[data-pa-termes]:visible").count() == total)
        else:
            check("puces de filtre présentes", False)

        check("aucune erreur console", not erreurs, erreurs[:3])
        if captures:
            page.screenshot(path=f"{captures}/sections-{largeur}.png", full_page=True)

        page.goto(f"{base}/les-meilleurs-candidats-ne-vous-attendent-pas/", wait_until="networkidle")
        a = page.evaluate("""() => {
          const liens = [...document.querySelectorAll('.pa-sommaire a')].map(a => a.getAttribute('href'));
          return { liens, cibles: liens.filter(h => document.querySelector(h)).length,
                   retenir: !!document.querySelector('.pa-a-retenir'), signature: !!document.querySelector('.pa-signature'),
                   doc: document.documentElement.scrollWidth, vw: innerWidth };
        }""")
        check("sommaire relié aux H2", len(a["liens"]) == 2 and a["cibles"] == 2, a["liens"])
        check("encadré et signature", a["retenir"] and a["signature"])
        check("article sans débordement", a["doc"] <= a["vw"], f"{a['doc']} > {a['vw']}")
        if captures:
            page.screenshot(path=f"{captures}/article-{largeur}.png", full_page=True)
        page.close()
    nav.close()

print(f"\n{'✓' if not ko else '✗'} {ok} réussis, {ko} échoués")
sys.exit(1 if ko else 0)
