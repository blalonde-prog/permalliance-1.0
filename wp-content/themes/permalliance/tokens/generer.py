#!/usr/bin/env python3
"""
Génère theme.json et assets/css/jetons.css depuis tokens/figma-*.json.

    python3 tokens/generer.py

Aucune valeur de couleur, d'espacement, de rayon ou de typographie n'est
écrite à la main dans le thème : elles passent toutes par ici, depuis le relevé
Figma. Régénérer après chaque nouveau relevé, et relire le diff.

Fluidité : les mesures ont trois modes dans Figma (Bureau 1280, Tablette 768,
Mobile 390) et ils ne sont PAS alignés — la marge latérale vaut 20 / 48 / 160,
qu'une seule droite ne peut pas porter. Chaque mesure devient donc une
variable CSS en deux segments : interpolation Mobile → Tablette sous 768 px,
Tablette → Bureau au-dessus. Les trois valeurs Figma tombent juste à leur
largeur. Les styles de texte n'ont que deux formats (Bureau, Mobile) : un
seul segment.
"""
import json
import pathlib
import re
import sys

ICI = pathlib.Path(__file__).resolve().parent
THEME = ICI.parent
SOURCE = sorted(ICI.glob("figma-*.json"))[-1]
T = json.loads(SOURCE.read_text(encoding="utf-8"))

MOBILE, TABLETTE, BUREAU = 390, 768, 1280


def segment(v1: float, l1: int, v2: float, l2: int) -> str:
    """clamp() linéaire entre deux largeurs d'écran, borné aux deux valeurs."""
    if v1 == v2:
        return f"{fmt(v1)}px"
    pente = (v2 - v1) / (l2 - l1)
    origine = v1 - pente * l1
    bas, haut = sorted((v1, v2))
    return f"clamp({fmt(bas)}px, {fmt(origine, 3)}px + {fmt(pente * 100, 3)}vw, {fmt(haut)}px)"


def fluide(bureau: float, mobile: float) -> str:
    """Un segment Mobile (390) → Bureau (1280)."""
    return segment(mobile, MOBILE, bureau, BUREAU)


VARS_MOBILE: list[str] = []   # sous 768 px
VARS_LARGE: list[str] = []    # à partir de 768 px


def mesure(nom: str, bureau: float, tablette: float, mobile: float) -> str:
    """Variable CSS en deux segments ; renvoie var(--…) pour theme.json."""
    var = "--pa-" + nom
    VARS_MOBILE.append(f"\t{var}: {segment(mobile, MOBILE, tablette, TABLETTE)};")
    VARS_LARGE.append(f"\t\t{var}: {segment(tablette, TABLETTE, bureau, BUREAU)};")
    return f"var({var})"


def fmt(v: float, dec: int = 2) -> str:
    s = f"{v:.{dec}f}".rstrip("0").rstrip(".")
    return "0" if s in ("-0", "") else s


def rgba(spec: str) -> str:
    """'#RRGGBB@NN' → rgba()."""
    m = re.fullmatch(r"#([0-9A-F]{6})@(\d+)", spec)
    if not m:
        sys.exit(f"Couleur illisible : {spec}")
    h, a = m.group(1), int(m.group(2))
    r, g, b = (int(h[i:i + 2], 16) for i in (0, 2, 4))
    return f"rgba({r}, {g}, {b}, {fmt(a / 100)})"


def degrade(stops: list[str]) -> str:
    parts = []
    for s in stops:
        couleur, pos = s.rsplit("/", 1)
        parts.append(f"{rgba(couleur)} {pos}%")
    return "linear-gradient(180deg, " + ", ".join(parts) + ")"


def ombres(liste: list[str]) -> str:
    out = []
    for o in liste:
        inset = o.startswith("inset ")
        x, y, flou, etal, couleur = o.removeprefix("inset ").split()
        px = lambda v: "0" if float(v) == 0 else f"{v}px"
        out.append(("inset " if inset else "") + f"{px(x)} {px(y)} {px(flou)} {px(etal)} {rgba(couleur)}")
    return ", ".join(out)


slug = lambda nom: nom.replace("/", "-")
prim = T["couleurs"]["primitive"]

# ---------------------------------------------------------------- theme.json
palette = [
    {"slug": slug(a), "name": a, "color": prim[p]}
    for a, p in T["couleurs"]["alias"].items()
]

fonction = {}
for k, v in T["couleurs"]["fonction"].items():
    fonction[k] = prim[v[1:]] if v.startswith("@") else v

E = T["mesures"]["espacement"]
espacements = [
    # Slug au format que WordPress produit lui-même (« 2xl » devient « 2-xl »
    # dans le nom de variable CSS) : on l'écrit tel quel pour que
    # --wp--preset--spacing--<slug> soit prévisible.
    {"slug": re.sub(r"(\d)([a-z])", r"\1-\2", k), "name": f"espacement/{k}", "size": mesure(f"espacement-{k}", b, t, m)}
    for k, (b, t, m) in E.items()
]

R = T["mesures"]["rayon"]
rayons = {k: mesure(f"rayon-{k}", b, t, m) for k, (b, t, m) in R.items()}

G = T["mesures"]["grille"]
marge = mesure("marge-laterale", *G["marge-laterale"])
gouttiere = mesure("gouttiere", *G["gouttiere"])

tailles = []
for nom, st in T["typographie"]["styles"].items():
    s = slug(nom).lower().replace(" ", "-").replace("é", "e")
    px = st["px"]
    taille = fluide(px[0], px[1]) if isinstance(px, list) else f"{px}px"
    if any(t["slug"] == s for t in tailles):
        continue
    tailles.append({"slug": s, "name": nom, "size": taille, "fluid": False})

SANS = '"Arimo", "Helvetica Neue", Helvetica, Arial, sans-serif'
SERIF = '"Fraunces", Georgia, serif'

theme = {
    "$schema": "https://schemas.wp.org/wp/6.6/theme.json",
    "version": 3,
    "settings": {
        "appearanceTools": True,
        "useRootPaddingAwareAlignments": True,
        "color": {
            "custom": False, "customGradient": False, "customDuotone": False,
            "defaultPalette": False, "defaultGradients": False, "defaultDuotone": False,
            "duotone": [],
            "palette": palette,
            "gradients": [
                {"slug": k, "name": k, "gradient": f"linear-gradient(135deg, {a} 0%, {b} 100%)"}
                for k, (a, b) in T["couleurs"]["degrades_guide_de_marque"].items()
            ],
        },
        "spacing": {
            "units": ["px", "rem", "%", "vw"],
            "defaultSpacingSizes": False,
            "spacingSizes": espacements,
        },
        "typography": {
            "customFontSize": False, "fluid": False, "dropCap": False,
            "defaultFontSizes": False,
            "fontFamilies": [
                {
                    "slug": "sans", "name": "Helvetica Neue (Arimo)", "fontFamily": SANS,
                    "fontFace": [
                        {"fontFamily": "Arimo", "fontWeight": "400 700", "fontStyle": "normal", "fontDisplay": "swap",
                         "src": ["file:./assets/fonts/arimo-latin-wght.woff2"],
                         "unicodeRange": "U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD"},
                        {"fontFamily": "Arimo", "fontWeight": "400 700", "fontStyle": "normal", "fontDisplay": "swap",
                         "src": ["file:./assets/fonts/arimo-latin-ext-wght.woff2"],
                         "unicodeRange": "U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF"},
                    ],
                },
                {
                    "slug": "serif-italique", "name": "Fraunces italique", "fontFamily": SERIF,
                    "fontFace": [
                        {"fontFamily": "Fraunces", "fontWeight": "100 900", "fontStyle": "italic", "fontDisplay": "swap",
                         "src": ["file:./assets/fonts/fraunces-latin-italic.woff2"]},
                    ],
                },
            ],
            "fontSizes": tailles,
        },
        "layout": {"contentSize": f"{G['largeur-contenu'][0]}px", "wideSize": f"{G['largeur-page'][0]}px"},
        "border": {"radius": True, "color": True, "style": True, "width": True},
        "shadow": {"defaultPresets": False},
        "custom": {
            "primitive": prim,
            "fonction": fonction,
            "rayon": rayons,
            "marge": marge,
            "gouttiere": gouttiere,
            "mouvement": {"courbe": "cubic-bezier(0.32, 0.72, 0, 1)", "courbe-entree": "cubic-bezier(0.42, 0, 0.58, 1)",
                          "pression": "140ms", "normal": "280ms", "lent": "420ms"},
        },
    },
    "styles": {
        "color": {"background": "var(--wp--preset--color--surface-page)", "text": "var(--wp--preset--color--texte-principal)"},
        "spacing": {"padding": {"left": "var(--wp--custom--marge)", "right": "var(--wp--custom--marge)"}, "blockGap": "var(--wp--preset--spacing--lg)"},
        "typography": {"fontFamily": "var(--wp--preset--font-family--sans)", "fontSize": "var(--wp--preset--font-size--corps-m)",
                       "lineHeight": "1.5", "letterSpacing": "-0.03em"},
        "elements": {
            "h1": {"typography": {"fontSize": "var(--wp--preset--font-size--affichage-heros)", "fontWeight": "400", "lineHeight": "0.88", "letterSpacing": "-0.03em"}},
            "h2": {"typography": {"fontSize": "var(--wp--preset--font-size--titre-section)", "fontWeight": "400", "lineHeight": "0.88", "letterSpacing": "-0.03em"}},
            "h3": {"typography": {"fontSize": "var(--wp--preset--font-size--titre-carte)", "fontWeight": "400", "lineHeight": "1.1", "letterSpacing": "-0.01em"}},
            "h4": {"typography": {"fontSize": "var(--wp--preset--font-size--titre-composant)", "fontWeight": "400", "lineHeight": "1.2", "letterSpacing": "-0.01em"}},
            "link": {"color": {"text": "inherit"}},
            "button": {"typography": {"fontSize": "var(--wp--preset--font-size--interface-bouton)", "letterSpacing": "0", "textTransform": "none"},
                       "border": {"radius": rayons["pilule"]}},
        },
    },
    "customTemplates": [
        {"name": "page-large", "title": "Page pleine largeur (sections)", "postTypes": ["page"]},
        {"name": "page-legale", "title": "Page légale (colonne de lecture)", "postTypes": ["page"]},
    ],
}

(THEME / "theme.json").write_text(json.dumps(theme, ensure_ascii=False, indent="\t") + "\n", encoding="utf-8")

# ---------------------------------------------------------------- jetons.css
V = T["verre"]
css = [
    "/* Généré par tokens/generer.py depuis " + SOURCE.name + " — ne pas modifier à la main. */",
    "",
    ":root {",
]
for mat in ("clair", "lime", "fonce"):
    m = V[mat]
    css += [
        f"\t/* Verre / {mat} — {m['role']} */",
        f"\t--pa-verre-{mat}-fond: {degrade(m['fond'])};",
        f"\t--pa-verre-{mat}-lisere: {degrade(m['lisere'])};",
        f"\t--pa-verre-{mat}-flou: {fmt(m['flou'] / 2)}px;",
        f"\t--pa-verre-{mat}-ombre: {ombres(m['ombres'])};",
    ]
e = V["entete"]
css += [
    f"\t/* Verre / Entête — {e['role']} */",
    f"\t--pa-entete-fond: {degrade(e['fond_repos'])};",
    f"\t--pa-entete-fond-dense: {degrade(e['fond_dense'])};",
    f"\t--pa-entete-flou: {fmt(e['flou'] / 2)}px;",
    f"\t--pa-entete-ombre: {ombres(e['ombres'])};",
]
c = V["carte_cta_pied"]
css += [
    f"\t/* {c['role']} */",
    f"\t--pa-cta-pied-fond: {degrade(c['fond'])};",
    f"\t--pa-cta-pied-lisere: {degrade(c['lisere'])};",
    f"\t--pa-cta-pied-flou: {fmt(c['flou'] / 2)}px;",
    f"\t--pa-cta-pied-ombre: {ombres(c['ombres'])};",
]
css += ["\t/* Mesures en deux segments (Mobile → Tablette → Bureau) */"] + VARS_MOBILE
css += [
    "}",
    "",
    "@media (min-width: 768px) {",
    "\t:root {",
] + VARS_LARGE + [
    "\t}",
    "}",
    "",
]
(THEME / "assets/css/jetons.css").write_text("\n".join(css), encoding="utf-8")

print(f"theme.json : {len(palette)} couleurs, {len(espacements)} espacements, {len(tailles)} tailles, {len(rayons)} rayons")
print("jetons.css : verre clair, lime, foncé, entête, carte du pied")
