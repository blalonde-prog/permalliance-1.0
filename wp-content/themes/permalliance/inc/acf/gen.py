#!/usr/bin/env python3
"""
Déclare le groupe de champs ACF des sections et des blocs d'article, le
confronte aux descriptions des composants Figma, puis écrit
inc/acf/champs-sections.php.

    python3 inc/acf/gen.py

RÈGLE DE PRÉSÉANCE (reconduite du 8 septembre 2026)
  · Les CHAMPS viennent des descriptions des composants Figma, qui font foi.
  · Les IDENTIFIANTS de layout et les valeurs internes des listes viennent du
    catalogue du 5 septembre, seul document qui les écrive.

Le générateur s'arrête si :
  · un champ déclaré n'apparaît pas dans la description de sa section, sauf
    s'il porte `hors=` avec sa raison ;
  · un champ nommé par la description n'est pas déclaré, sauf s'il figure
    dans EXCLUS avec sa raison ;
  · l'obligation (●) diverge entre la déclaration et la description.

Clés : field_<md5(layout/chemin)[:13]>. Régénérer donne les mêmes clés :
aucune donnée saisie n'est perdue, et le diff ne montre que ce qui change.
"""
import hashlib
import json
import pathlib
import re
import sys
import unicodedata

ICI = pathlib.Path(__file__).resolve().parent
SOURCE = sorted(ICI.glob("descriptions-figma-*.json"))[-1]
DESC = json.loads(SOURCE.read_text(encoding="utf-8"))


# ------------------------------------------------------------------ déclaration

def F(nom, type_, req=False, hors=None, **kw):
    """Un champ. `hors` = raison, s'il n'est pas dans la description Figma."""
    return {"nom": nom, "type": type_, "req": req, "hors": hors, **kw}


def choix(*paires):
    return dict(paires)


FOND = choix(("clair", "Clair"), ("vert", "Vert forêt"), ("vert_motif", "Vert forêt + motif"))
ESPACEMENT = choix(("serre", "Serré"), ("normal", "Normal"), ("large", "Large"))
CATALOGUE = "valeurs internes : catalogue du 5 septembre"


def communs(defaut_fond="clair"):
    return [
        F("fond", "select", choices=FOND, default=defaut_fond,
          note="Trois surfaces, celles que la description du hero énonce."),
        F("espacement", "select", choices=ESPACEMENT, default="normal",
          note="Padding vertical de la section. " + CATALOGUE),
    ]


def boutons(max_=2, hors=None):
    return F("boutons", "repeater", max=max_, hors=hors, sub=[
        F("libelle", "text", req=True, hors="sous-champs : catalogue du 5 septembre"),
        F("lien", "link", req=True, hors="sous-champs : catalogue du 5 septembre"),
    ])


SECTIONS = {
    "hero": [
        F("fond", "select", choices=FOND, default="vert"),
        F("hauteur", "select", choices=choix(("compacte", "320 px"), ("normale", "400 px"), ("haute", "480 px")),
          default="normale", note=CATALOGUE),
        F("surtitre", "text"),
        F("titre", "text", req=True),
        F("chapo", "textarea", rows=3, note="Mesure bornée à 620 px sur bureau."),
        F("boutons", "repeater", max=2, note="Deux boutons : le premier prend le verre lime (primaire d'une paire).", sub=[
            F("libelle", "text", req=True, hors="sous-champs : catalogue du 5 septembre"),
            F("lien", "link", req=True, hors="sous-champs : catalogue du 5 septembre"),
        ]),
        F("image", "image"),
    ],
    "bande_images": [
        F("images", "gallery", req=True, min=4, max=8),
        F("hauteur", "select", choices=choix(("compacte", "320 px"), ("normale", "420 px")), default="normale", note=CATALOGUE),
        *communs(),
    ],
    "texte_riche": [
        F("titre", "text"),
        F("contenu", "wysiwyg", req=True),
        F("mesure", "select", choices=choix(("etroite", "Étroite — 680 px"), ("large", "Large — 960 px")), default="etroite", note=CATALOGUE),
        F("ancre", "text", note="Slug d'ancrage ; alimente le sommaire."),
        *communs(),
    ],
    "texte_deux_colonnes": [
        F("titre", "text", req=True),
        F("niveau", "select", choices=choix(("surtitre", "Surtitre"), ("h2", "H2"), ("h3", "H3")), default="h2"),
        F("contenu", "wysiwyg", req=True),
        F("boutons", "repeater", max=2, sub=[F("libelle", "text", req=True), F("lien", "link", req=True)]),
        F("proportion", "select", choices=choix(("un_tiers", "1/3"), ("moitie", "1/2"), ("deux_tiers", "2/3")), default="un_tiers", note=CATALOGUE),
        *communs(),
    ],
    "texte_image": [
        F("surtitre", "text"),
        F("titre", "text", req=True),
        F("contenu", "wysiwyg", req=True),
        F("image", "image", req=True),
        F("position_image", "select", choices=choix(("gauche", "Gauche"), ("droite", "Droite")), default="droite",
          note="Sur mobile, le visuel passe toujours sous le texte."),
        F("bouton", "group", sub=[
            F("libelle", "text", hors="sous-champs : catalogue du 5 septembre"),
            F("lien", "link", hors="sous-champs : catalogue du 5 septembre"),
        ]),
        *communs(),
    ],
    "bande_citation": [
        F("citation", "textarea", req=True, rows=4),
        F("auteur", "text", req=True),
        F("role", "text"),
        F("image", "image"),
        F("position_image", "select", choices=choix(("gauche", "Gauche"), ("droite", "Droite")), default="gauche"),
        *communs("vert_motif"),
    ],
    "grille_secteurs": [
        F("surtitre", "text"),
        F("titre", "text", req=True),
        F("colonnes", "select", choices=choix(("2", "2"), ("3", "3"), ("4", "4")), default="2",
          note="Défaut 2 : la maquette pose quatre secteurs en deux colonnes."),
        F("items", "repeater", req=True, sub=[
            F("icone", "image", req=True, mime="svg,png", note="SVG : exige une extension qui autorise et assainit le téléversement de SVG."),
            F("titre", "text", req=True),
            F("description", "textarea", rows=3),
            F("lien", "link"),
        ]),
        *communs(),
    ],
    "etapes_numerotees": [
        F("surtitre", "text"),
        F("titre", "text", req=True),
        F("colonnes", "select", choices=choix(("2", "2"), ("3", "3")), default="3"),
        F("etapes", "repeater", note="Numérotation automatique, jamais saisie.", sub=[
            F("titre", "text", req=True),
            F("description", "textarea", rows=3),
        ]),
        *communs("vert"),
    ],
    "liste_services": [
        F("titre", "text", req=True),
        F("chapo", "textarea", rows=3),
        F("colonnes", "select", choices=choix(("1", "1"), ("2", "2"), ("3", "3")), default="2"),
        F("items", "repeater", req=True, sub=[
            F("icone", "image", req=True, mime="svg,png"),
            F("libelle", "text", req=True),
            F("lien", "link"),
        ]),
        *communs(),
    ],
    "cartes_listes": [
        F("titre", "text", req=True),
        F("colonnes", "select", choices=choix(("2", "2"), ("3", "3")), default="3"),
        F("items", "repeater", req=True, sub=[
            F("numero", "text", note="Vide = numérotation automatique."),
            F("titre", "text", req=True),
            F("liste", "textarea", req=True, rows=6, note="Une entrée par ligne."),
        ]),
        *communs(),
    ],
    "faq": [
        F("surtitre", "text"),
        F("titre", "text", req=True),
        F("questions", "repeater", sub=[
            F("question", "text", req=True),
            F("reponse", "wysiwyg", req=True),
        ]),
        F("balisage_faq", "true_false", default=1, note="Émet le JSON-LD FAQPage."),
        *communs(),
    ],
    "temoignages": [
        F("surtitre", "text"),
        F("titre", "text", req=True),
        F("colonnes", "select", choices=choix(("2", "2"), ("3", "3")), default="3"),
        F("items", "repeater", req=True, sub=[
            F("portrait", "image", req=True),
            F("citation", "textarea", req=True, rows=4),
            F("nom", "text", req=True),
            F("role", "text"),
        ]),
        *communs(),
    ],
    "logos_partenaires": [
        F("titre", "text"),
        F("logos", "repeater", req=True, note="La description dit « galerie » ; un logo porte un nom et un lien, ce qu'une galerie ne sait pas porter.", sub=[
            F("image", "image", req=True),
            F("nom", "text", req=True),
            F("lien", "url"),
        ]),
        F("niveaux_de_gris", "true_false", default=1, note="Le guide veut les logos clients en gris. Défaut oui (" + CATALOGUE + ")."),
        *communs(),
    ],
    "grille_postes": [
        F("titre", "text"),
        F("source", "select", choices=choix(("recents", "Récents"), ("categorie", "Par secteur"), ("manuel", "Choix manuel")), default="recents"),
        F("categorie", "taxonomy", taxonomy="poste_categorie", si=("source", "categorie")),
        F("postes", "relationship", post_type="poste", si=("source", "manuel")),
        F("nombre", "number", default=3, min=1, max=12),
        F("afficher_filtres", "true_false", default=0),
        F("lien_voir_tout", "link"),
        F("etat_vide", "text", note="Message quand aucun poste ne correspond."),
        *communs(),
    ],
    "grille_articles": [
        F("titre", "text"),
        F("source", "select", choices=choix(("recents", "Récents"), ("categorie", "Par catégorie"), ("manuel", "Choix manuel")), default="recents"),
        F("categorie", "taxonomy", taxonomy="category", si=("source", "categorie")),
        F("articles", "relationship", post_type="post", si=("source", "manuel")),
        F("nombre", "number", default=3, min=1, max=12),
        F("afficher_filtres", "true_false", default=0),
        F("exclure_vedette", "true_false", default=1, note="Évite le doublon avec « Article en vedette »."),
        F("etat_vide", "text", hors="décision du 18 septembre (passe d'états) : avec trois articles et exclure_vedette, la grille du Blogue tombe à deux"),
        *communs(),
    ],
    "article_en_vedette": [
        F("source", "select", choices=choix(("dernier", "Le plus récent"), ("manuel", "Choix manuel")), default="dernier"),
        F("article", "post_object", post_type="post", si=("source", "manuel")),
        F("etiquette", "text", default="En vedette"),
        *communs(),
    ],
    "bande_cta": [
        F("titre", "text", req=True),
        F("sous_titre", "text"),
        F("bouton", "group", sub=[F("libelle", "text"), F("lien", "link")]),
        *communs(),
    ],
    "formulaire_candidature": [
        F("titre", "text", default="Postuler à ce poste", hors=None),
        F("intro", "textarea", rows=3),
        F("poste", "post_object", post_type="poste", note="Vide sur une fiche de poste : pris dans le contexte."),
        *communs(),
    ],
    "formulaire_depot_cv": [
        F("titre", "text", req=True, default="Un processus simplifié, sans CV",
          note="Défaut : formulation retenue le 18 septembre ; la maquette porte encore l'ancienne."),
        F("intro", "textarea", rows=3),
        F("secteurs", "taxonomy", taxonomy="poste_categorie", multiple=True,
          note="Alimente la liste « Secteur d'intérêt ». La route du dépôt de CV refuse tout secteur absent de cette liste."),
        *communs("vert_motif"),
    ],
    "formulaire_employeur": [
        F("titre", "text", req=True, default="Notre garantie de remplacement"),
        F("intro", "textarea", rows=3),
        *communs(),
    ],
    "formulaire_contact": [
        F("titre", "text", default="Écrivez-nous"),
        F("intro", "textarea", rows=3),
        F("sujets", "repeater", note="Alimente la liste « Sujet de votre demande ». La route refuse tout sujet absent de cette liste.", sub=[
            F("libelle", "text", req=True, hors="sous-champ : catalogue du 5 septembre"),
        ]),
        *communs(),
    ],
    "bloc_coordonnees": [
        F("titre", "text"),
        F("telephone", "text"),
        F("adresse", "textarea", rows=3),
        F("heures", "repeater", sub=[F("jours", "text"), F("plage", "text")]),
        *communs(),
    ],
}

BLOCS_ARTICLE = {
    "sommaire": [
        F("titre", "text", req=True, default="Ce que vous allez lire"),
        F("source", "select", choices=choix(("auto", "Automatique — les H2 de l'article"), ("manuel", "Saisie manuelle")), default="auto",
          hors="la description dit « générées depuis les H2 de l'article ou saisies » sans nommer la bascule ; nom et valeurs du catalogue"),
        F("entrees", "repeater", req=True, si=("source", "manuel"), sub=[
            F("texte", "text", req=True, hors="sous-champs : catalogue du 5 septembre"),
            F("ancre", "text", req=True, hors="sous-champs : catalogue du 5 septembre"),
        ]),
    ],
    "encadre_a_retenir": [
        F("titre", "text", req=True, default="À retenir"),
        F("points", "repeater", req=True, min=3, max=5, sub=[
            F("texte", "text", req=True, hors="sous-champ : catalogue du 5 septembre"),
        ]),
    ],
    "signature_auteur": [
        F("auteur", "user", req=True),
        F("photo", "image"),
        F("nom", "text", req=True),
        F("fonction", "text"),
        F("lien_linkedin", "url"),
    ],
}

# Champs nommés par une description Figma et volontairement NON déclarés.
EXCLUS = {
    ("formulaire_employeur", "destinataire"):
        "décision de Bruno du 20 novembre 2026 : les demandes d'employeur vont dans Recruit CRM, plus par courriel ; la description Figma est à mettre à jour",
}


# ------------------------------------------------------------------ confrontation

def norme(s: str) -> str:
    s = unicodedata.normalize("NFKD", s.lower())
    s = "".join(c for c in s if not unicodedata.combining(c))
    return re.sub(r"[_\s]+", " ", s).strip()


def sans_parentheses(s: str) -> str:
    out, prof = [], 0
    for c in s:
        if c == "(":
            prof += 1
        elif c == ")":
            prof -= 1
        elif prof == 0:
            out.append(c)
    return "".join(out)


def parentheses_apres(texte: str, nom: str) -> str:
    """Contenu des parenthèses qui suivent la première occurrence de `nom`."""
    m = re.search(r"(?<![a-z])" + re.escape(nom) + r"(?![a-z])[^(,]*\(", texte)
    if not m:
        return ""
    i, prof, out = m.end(), 1, []
    while i < len(texte) and prof:
        c = texte[i]
        prof += c == "("
        prof -= c == ")"
        if prof:
            out.append(c)
        i += 1
    return "".join(out)


def liste_acf(description: str) -> str:
    """La partie « Champs ACF : … » jusqu'au point qui la clôt."""
    d = norme(description).replace("●", " ● ")
    d = re.sub(r"\s+", " ", d)
    debut = d.index("champs acf :") + len("champs acf :")
    reste = d[debut:]
    prof, fin = 0, len(reste)
    for i, c in enumerate(reste):
        prof += c == "("
        prof -= c == ")"
        if c == "." and prof == 0:
            fin = i
            break
    return reste[:fin]


def obligatoire_dans(portee: str, nom: str) -> bool | None:
    m = re.search(r"(?<![a-z])" + re.escape(nom) + r"(?![a-z])\s*(●)?", portee)
    return None if not m else bool(m.group(1))


erreurs = []


def confronter(famille: str, layout: str, champs: list, description: str):
    liste = liste_acf(description)
    haut = sans_parentheses(liste)

    def verifier(champ, portee, chemin):
        n = norme(champ["nom"])
        if champ["hors"]:
            return
        req = obligatoire_dans(portee, n)
        if req is None:
            erreurs.append(f"{famille}/{layout} : « {chemin} » n'est pas dans la description Figma")
        elif req != champ["req"]:
            erreurs.append(f"{famille}/{layout} : « {chemin} » obligatoire = {champ['req']} ; la description dit {req}")

    for c in champs:
        verifier(c, haut, c["nom"])
        for s in c.get("sub", []):
            verifier(s, parentheses_apres(liste, norme(c["nom"])), f"{c['nom']}/{s['nom']}")

    declares = {norme(c["nom"]) for c in champs}
    exclus = {norme(n) for (l, n) in EXCLUS if l == layout}
    for morceau in haut.split(","):
        nom = re.split(r"\s*●|\s*$", morceau.strip())[0].strip()
        if nom and nom not in declares and nom not in exclus:
            erreurs.append(f"{famille}/{layout} : la description nomme « {nom} », qui n'est pas déclaré")


for layout, champs in SECTIONS.items():
    confronter("sections", layout, champs, DESC["sections"][layout]["description"])
for layout, champs in BLOCS_ARTICLE.items():
    confronter("blocs_article", layout, champs, DESC["blocs_article"][layout]["description"])

if set(SECTIONS) != set(DESC["sections"]) or set(BLOCS_ARTICLE) != set(DESC["blocs_article"]):
    erreurs.append("Les layouts déclarés ne correspondent pas aux composants relevés.")

if erreurs:
    print("Confrontation aux descriptions Figma : échec\n  " + "\n  ".join(erreurs))
    sys.exit(1)


# ------------------------------------------------------------------ émission PHP

def cle(prefixe: str, chemin: str) -> str:
    return f"{prefixe}_{hashlib.md5(chemin.encode()).hexdigest()[:13]}"


def php(v, ind=0) -> str:
    t = "\t" * ind
    if isinstance(v, bool):
        return "true" if v else "false"
    if v is None:
        return "null"
    if isinstance(v, (int, float)):
        return str(v)
    if isinstance(v, str):
        return "'" + v.replace("\\", "\\\\").replace("'", "\\'") + "'"
    if isinstance(v, list):
        if not v:
            return "[]"
        return "[\n" + "".join(f"{t}\t{php(x, ind + 1)},\n" for x in v) + f"{t}]"
    if isinstance(v, dict):
        if not v:
            return "[]"
        return "[\n" + "".join(f"{t}\t{php(k)} => {php(x, ind + 1)},\n" for k, x in v.items()) + f"{t}]"
    raise TypeError(v)


LIBELLES = {
    "chapo": "Chapô", "libelle": "Libellé", "etapes": "Étapes", "reponse": "Réponse", "role": "Rôle",
    "telephone": "Téléphone", "entrees": "Entrées", "numero": "Numéro", "etiquette": "Étiquette",
    "lien_linkedin": "Lien LinkedIn", "icone": "Icône", "niveaux_de_gris": "Niveaux de gris",
    "position_image": "Position de l'image", "balisage_faq": "Balisage FAQPage", "afficher_filtres": "Afficher les filtres",
    "lien_voir_tout": "Lien « Voir tout »", "etat_vide": "Message si vide", "exclure_vedette": "Exclure l'article en vedette",
    "sous_titre": "Sous-titre", "categorie": "Catégorie",
}


def libelle(nom: str) -> str:
    return LIBELLES.get(nom, nom.replace("_", " ").capitalize())


def champ_acf(c: dict, chemin: str, freres: dict) -> dict:
    f = {"key": cle("field", chemin), "label": libelle(c["nom"]), "name": c["nom"], "type": c["type"]}
    if c["req"]:
        f["required"] = 1
    instr = " ".join(x for x in (c.get("note"), ("Hors description Figma — " + c["hors"]) if c["hors"] else None) if x)
    if instr:
        f["instructions"] = instr
    t = c["type"]
    if "default" in c:
        f["default_value"] = c["default"]
    if t == "select":
        f["choices"] = c["choices"]
        f["return_format"] = "value"
        f["ui"] = 0
    elif t == "true_false":
        f["ui"] = 1
    elif t in ("image", "gallery"):
        f["return_format"] = "array" if t == "image" else "array"
        f["preview_size"] = "medium"
        f["library"] = "all"
        if c.get("mime"):
            f["mime_types"] = c["mime"]
        if t == "gallery":
            f["min"], f["max"] = c.get("min", 0), c.get("max", 0)
    elif t == "link":
        f["return_format"] = "array"
    elif t == "textarea":
        f["rows"] = c.get("rows", 4)
        f["new_lines"] = ""
    elif t == "wysiwyg":
        f["tabs"] = "visual"
        f["toolbar"] = "basic"
        f["media_upload"] = 0
    elif t == "number":
        f["min"], f["max"] = c.get("min", ""), c.get("max", "")
    elif t == "taxonomy":
        f["taxonomy"] = c["taxonomy"]
        f["field_type"] = "multi_select" if c.get("multiple") else "select"
        f["return_format"] = "id"
        f["add_term"] = 0
        f["save_terms"] = 0
        f["load_terms"] = 0
    elif t == "relationship":
        f["post_type"] = [c["post_type"]]
        f["filters"] = ["search"]
        f["return_format"] = "id"
    elif t == "post_object":
        f["post_type"] = [c["post_type"]]
        f["return_format"] = "id"
        f["allow_null"] = 1
    elif t == "user":
        f["return_format"] = "id"
        f["allow_null"] = 0
    elif t == "repeater":
        f["layout"] = "block"
        f["button_label"] = "Ajouter"
        if c.get("min"):
            f["min"] = c["min"]
        if c.get("max"):
            f["max"] = c["max"]
    if c.get("si"):
        cible, valeur = c["si"]
        f["conditional_logic"] = [[{"field": freres[cible], "operator": "==", "value": valeur}]]
    if c.get("sub"):
        sous_freres = {s["nom"]: cle("field", f"{chemin}/{s['nom']}") for s in c["sub"]}
        f["sub_fields"] = [champ_acf(s, f"{chemin}/{s['nom']}", sous_freres) for s in c["sub"]]
    return f


def layouts(famille: str, decl: dict, max_par_layout=None) -> dict:
    out = {}
    for nom, champs in decl.items():
        freres = {c["nom"]: cle("field", f"{famille}/{nom}/{c['nom']}") for c in champs}
        L = {
            "key": cle("layout", f"{famille}/{nom}"),
            "name": nom,
            "label": DESC[famille][nom]["composant"].split("/", 1)[1],
            "display": "block",
            "sub_fields": [champ_acf(c, f"{famille}/{nom}/{c['nom']}", freres) for c in champs],
        }
        if max_par_layout:
            L["max"] = max_par_layout
        out[L["key"]] = L
    return out


groupes = [
    {
        "key": "group_pa_sections",
        "title": "Sections de la page",
        "fields": [{
            "key": cle("field", "sections"),
            "label": "Sections", "name": "sections", "type": "flexible_content",
            "button_label": "Ajouter une section",
            "layouts": layouts("sections", SECTIONS),
        }],
        "location": [[{"param": "post_type", "operator": "==", "value": "page"}],
                     [{"param": "post_type", "operator": "==", "value": "post"}]],
        "position": "normal", "style": "seamless", "hide_on_screen": [],
        "active": True, "show_in_rest": 0,
    },
    {
        "key": "group_pa_blocs_article",
        "title": "Blocs de l'article",
        "fields": [{
            "key": cle("field", "blocs_article"),
            "label": "Blocs de l'article", "name": "blocs_article", "type": "flexible_content",
            "button_label": "Ajouter un bloc",
            "layouts": layouts("blocs_article", BLOCS_ARTICLE, max_par_layout=1),
        }],
        "location": [[{"param": "post_type", "operator": "==", "value": "post"}]],
        "position": "side" if False else "normal", "style": "seamless", "menu_order": 1,
        "active": True, "show_in_rest": 0,
    },
]

entete = [
    "<?php",
    "/**",
    " * Groupe de champs ACF — GÉNÉRÉ par inc/acf/gen.py. Ne pas modifier à la main.",
    " *",
    f" * Source des champs : {SOURCE.name} (descriptions des composants Figma).",
    " * Identifiants de layout : catalogue du 5 septembre 2026.",
    " *",
    " * Descriptions, mot pour mot :",
]
for famille in ("sections", "blocs_article"):
    for nom, d in DESC[famille].items():
        entete.append(f" *   {nom} ({d['noeud']}) — {d['description']}")
entete += [
    " *",
    " * Exclusions :",
    *[f" *   {l}/{n} — {r}" for (l, n), r in EXCLUS.items()],
    " *",
    " * @package Permalliance",
    " */",
    "",
    "defined( 'ABSPATH' ) || exit;",
    "",
    "return " + php(groupes) + ";",
    "",
]
(ICI / "champs-sections.php").write_text("\n".join(entete), encoding="utf-8")

nb = sum(len(c.get("sub", [])) + 1 for d in (SECTIONS, BLOCS_ARTICLE) for ch in d.values() for c in ch)
print(f"Confrontation aux descriptions Figma : conforme. {len(SECTIONS)} sections, {len(BLOCS_ARTICLE)} blocs d'article, {nb} champs.")
