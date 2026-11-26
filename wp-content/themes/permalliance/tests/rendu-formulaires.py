"""
Banc des formulaires dans Chromium — WordPress LOCAL rempli par tests/banc-contenu.php.

    python3 tests/rendu-formulaires.py http://localhost:8080

1. Cotes des organismes Figma (232:42, 348:1551, 359:2224, 281:588), Bureau et Mobile.
2. États (spécification du 18 septembre 2026) : validation à la sortie seulement
   si touché, revalidation à la frappe, masque du téléphone, erreur conjointe
   CV-ou-LinkedIn, résumé en tête qui prend le focus, dépôt du CV (refus de taille
   et de type, fichier retenu, retrait), bouton occupé jamais désactivé,
   confirmation qui prend le focus, échec qui conserve la saisie.
3. Envois réels aux routes de l'extension : le serveur accepte le contrat
   (aucun 422) ; sans clé Recruit CRM, il répond « indisponible » ou met la
   candidature en file.
"""
import json
import os
import sys
import tempfile
from playwright.sync_api import sync_playwright

base = sys.argv[1].rstrip("/")
ok = ko = 0
MESSAGES = None


def check(label, cond, detail=""):
    global ok, ko
    if cond:
        ok += 1
        print(f"  ✓ {label}")
    else:
        ko += 1
        print(f"  ✗ {label}" + (f"\n      → {detail}" if detail else ""))


def boite(page, sel, ref=None):
    return page.evaluate("""([s, r]) => { const e = document.querySelector(s); if (!e) return null;
      const b = e.getBoundingClientRect(); const o = r ? document.querySelector(r).getBoundingClientRect() : {x: 0, y: 0};
      return [Math.round(b.x - o.x), Math.round(b.y - o.y), Math.round(b.width), Math.round(b.height)]; }""", [sel, ref])


def proche(m, attendu, tol=1):
    return m is not None and all(a is None or abs(v - a) <= tol for v, a in zip(m, attendu))


# Fichiers d'essai : PDF valide (signature %PDF), image renommée, fichier trop lourd.
tmp = tempfile.mkdtemp()
PDF = os.path.join(tmp, "cv-essai.pdf")
open(PDF, "wb").write(b"%PDF-1.4\n%essai\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")
PNG = os.path.join(tmp, "cv.png")
open(PNG, "wb").write(b"\x89PNG\r\n\x1a\n" + b"\0" * 64)
LOURD = os.path.join(tmp, "cv-lourd.pdf")
with open(LOURD, "wb") as f:
    f.write(b"%PDF-1.4\n" + b"0" * (11 * 1048576))

with sync_playwright() as p:
    nav = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])

    # ------------------------------------------------------------------ 1. cotes
    for largeur in (1280, 390):
        print(f"\n— Cotes à {largeur} px")
        page = nav.new_page(viewport={"width": largeur, "height": 900})
        page.route("**/favicon.ico", lambda r: r.fulfill(status=204))
        erreurs = []
        page.on("console", lambda m: m.type == "error" and erreurs.append(m.text))
        page.on("pageerror", lambda e: erreurs.append(str(e)))
        page.goto(f"{base}/banc-sections/", wait_until="networkidle")
        doc = page.evaluate("() => [document.documentElement.scrollWidth, innerWidth]")
        check("aucun débordement horizontal", doc[0] <= doc[1], doc)
        check("aucune erreur console", not erreurs, erreurs[:3])
        if MESSAGES is None:
            MESSAGES = page.evaluate("() => window.paFormulaires && window.paFormulaires.messages")
        bureau = largeur == 1280
        P = "#formulaire-{}"
        F = "#pa-{}"
        if bureau:
            attendu = {
                # contact 281:588 : panneau 500, padding 40, champ 51, libellé → saisie 27
                ("contact", "panneau"): (390, None, 500, None),
                ("contact", "#pa-contact-prenom"): (40, None, 200, 51),
                ("contact", "#pa-contact-nom"): (260, None, 200, 51),
                ("contact", "#pa-contact-courriel"): (40, None, 420, 51),
                ("contact", "#pa-contact-sujet"): (40, None, 420, 51),
                ("contact", "#pa-contact-message"): (40, None, 420, 130),
                ("contact", "[data-pa-envoyer]"): (40, None, 280, 44),
                # candidature 232:42 : trois colonnes de 280, champ 48
                ("candidature", "#pa-candidature-prenom"): (40, None, 280, 48),
                ("candidature", "#pa-candidature-nom"): (340, None, 280, 48),
                ("candidature", "#pa-candidature-courriel"): (640, None, 280, 48),
                ("candidature", "#pa-candidature-linkedin"): (40, None, 880, 48),
                ("candidature", "#pa-candidature-message"): (40, None, 880, 120),
                ("candidature", ".pa-depot__zone"): (40, None, 880, 84),
                ("candidature", "[data-pa-envoyer]"): (40, None, 220, 44),
                # dépôt de CV 348:1551 : deux colonnes de 430, zone 72
                ("depot-cv", "#pa-depot-cv-prenom"): (40, None, 430, 48),
                ("depot-cv", "#pa-depot-cv-nom"): (490, None, 430, 48),
                ("depot-cv", "#pa-depot-cv-secteur"): (40, None, 430, 48),
                ("depot-cv", "#pa-depot-cv-message"): (40, None, 880, 110),
                ("depot-cv", ".pa-depot__zone"): (40, None, 880, 72),
                ("depot-cv", "[data-pa-envoyer]"): (40, None, 380, 44),
                # employeur 359:2224
                ("employeur", "#pa-employeur-entreprise"): (40, None, 430, 48),
                ("employeur", "#pa-employeur-poste"): (490, None, 430, 48),
                ("employeur", "#pa-employeur-message"): (40, None, 880, 110),
                ("employeur", "[data-pa-envoyer]"): (40, None, 380, 44),
            }
        else:
            attendu = {
                ("contact", "panneau"): (20, None, 350, None),
                ("contact", "#pa-contact-prenom"): (24, None, 302, 51),
                ("contact", "#pa-contact-nom"): (24, None, 302, 51),
                ("contact", "[data-pa-envoyer]"): (24, None, 302, 44),
                ("candidature", "#pa-candidature-courriel"): (24, None, 302, 48),
                ("candidature", "[data-pa-envoyer]"): (24, None, 302, 44),
                ("depot-cv", "#pa-depot-cv-linkedin"): (24, None, 302, 48),
                ("depot-cv", "[data-pa-envoyer]"): (24, None, 302, 44),
                ("employeur", "#pa-employeur-poste"): (24, None, 302, 48),
                ("employeur", "[data-pa-envoyer]"): (24, None, 302, 44),
            }
        for (f, sel), cotes in attendu.items():
            if sel == "panneau":
                m = boite(page, P.format(f))
            else:
                m = boite(page, f"{P.format(f)} {sel}", P.format(f))
            check(f"{f} {sel} : {cotes}", proche(m, cotes), m)

        # Écarts verticaux relevés : libellé → saisie, champ → champ.
        if bureau:
            for f, ecart_lib, ecart_champs in (("contact", 6, 26), ("candidature", 5, 26), ("depot-cv", 5, 32), ("employeur", 5, 32)):
                lib = boite(page, f"#pa-{f} label[for='pa-{f}-prenom']")
                sai = boite(page, f"#pa-{f}-prenom")
                cour = boite(page, f"#pa-{f} label[for='pa-{f}-courriel']")
                check(f"{f} : libellé → saisie {ecart_lib}", sai[1] - (lib[1] + lib[3]) == ecart_lib, sai[1] - (lib[1] + lib[3]))
                if f in ("depot-cv", "employeur", "contact"):
                    check(f"{f} : rangée → rangée {ecart_champs}", cour[1] - (sai[1] + sai[3]) == ecart_champs, cour[1] - (sai[1] + sai[3]))
        couleurs = page.evaluate("""() => ['#pa-candidature-prenom', '#pa-depot-cv-prenom', '#pa-employeur-prenom'].map(s => { const c = getComputedStyle(document.querySelector(s)); return [c.backgroundColor, c.borderTopWidth, c.borderTopColor]; })""")
        check("champ blanc à filet forêt sur l'albâtre", couleurs[0] == ["rgb(255, 255, 255)", "1px", "rgb(0, 38, 27)"], couleurs[0])
        check("champ albâtre sans filet sur le vert", couleurs[1][0] == "rgb(237, 237, 237)" and couleurs[1][2] == "rgba(0, 0, 0, 0)", couleurs[1])
        page.close()

    # ------------------------------------------------------------------ 2. états
    print("\n— États")
    page = nav.new_page(viewport={"width": 1280, "height": 900})
    page.route("**/favicon.ico", lambda r: r.fulfill(status=204))
    page.goto(f"{base}/banc-sections/", wait_until="networkidle")
    M = MESSAGES

    def erreur(sel):
        return page.evaluate("(s) => { const e = document.getElementById(document.querySelector(s).id + '-erreur'); return e && !e.hidden ? e.textContent : null; }", sel)

    def invalide(sel):
        return page.get_attribute(sel, "aria-invalid") == "true"

    prenom = "#pa-candidature-prenom"
    page.focus(prenom)
    page.keyboard.press("Tab")
    check("champ obligatoire non touché : pas d'erreur à la sortie", erreur(prenom) is None and not invalide(prenom))
    page.fill(prenom, "a")
    page.fill(prenom, "")
    page.keyboard.press("Tab")
    check("touché puis vidé : « requis » à la sortie", erreur(prenom) == M["requis"] and invalide(prenom), erreur(prenom))
    bord = page.evaluate("(s) => getComputedStyle(document.querySelector(s)).borderTopWidth", prenom)
    check("bordure d'erreur à 2 px", bord == "2px", bord)
    check("message relié par aria-describedby", f"{prenom[1:]}-erreur" in (page.get_attribute(prenom, "aria-describedby") or ""))
    page.focus(prenom)
    page.keyboard.type("B")
    check("en erreur, se revalide à la frappe", erreur(prenom) is None and not invalide(prenom))

    cour = "#pa-candidature-courriel"
    page.fill(cour, "bruno")
    page.keyboard.press("Tab")
    check("courriel sans @", erreur(cour) == M["courriel_arobase"], erreur(cour))
    page.fill(cour, "bruno@gmail")
    page.keyboard.press("Tab")
    check("courriel sans domaine", erreur(cour) == M["courriel_domaine"], erreur(cour))
    page.focus(cour)
    page.keyboard.type(".com")
    check("courriel corrigé : l'erreur tombe à la frappe", erreur(cour) is None)

    tel = "#pa-depot-cv-telephone"
    page.click(tel)
    page.keyboard.type("4380000000")
    check("masque du téléphone : (438) 000-0000", page.input_value(tel) == "(438) 000-0000", page.input_value(tel))
    page.fill(tel, "")
    page.click(tel)
    page.keyboard.type("438")
    page.keyboard.press("Tab")
    attendu = M["telephone"].replace("%s", "sept")
    check("téléphone incomplet : il en manque sept", erreur(tel) == attendu, erreur(tel))

    # Envoi à vide de la candidature : résumé, groupe, consentement.
    page.fill(prenom, "")
    page.fill(cour, "")
    page.click("#pa-candidature [data-pa-envoyer]")
    resume = page.evaluate("() => { const r = document.querySelector('#pa-candidature [data-pa-resume]'); return [r.hidden, document.activeElement === r, r.querySelector('.pa-resume__titre').textContent, r.querySelectorAll('li').length]; }")
    check("résumé en tête, visible, qui prend le focus", resume[0] is False and resume[1] is True, resume)
    check(f"résumé : « {resume[2]} » — prénom, nom, courriel, groupe, consentement", resume[3] == 5 and resume[2].startswith("5 "), resume)
    groupe = page.evaluate("() => [document.querySelector('#pa-candidature [data-pa-groupe-message]').classList.contains('est-en-erreur'), document.querySelector('#pa-candidature-linkedin').getAttribute('aria-invalid'), document.querySelector('#pa-candidature-cv').getAttribute('aria-invalid')]")
    check("CV-ou-LinkedIn : erreur au groupe, aucun des deux champs marqué", groupe == [True, None, None], groupe)
    case = "#pa-candidature-consentement_candidature"
    check("consentement obligatoire non coché : message du serveur", erreur(case) == M["consentement"], erreur(case))
    check("case facultative jamais marquée", page.get_attribute("#pa-candidature-consentement_bassin", "aria-invalid") is None)
    page.check(case)
    check("case cochée : l'erreur tombe", erreur(case) is None)
    page.fill("#pa-candidature-linkedin", "linkedin.com/in/essai")
    check("profil saisi : l'erreur du groupe tombe", not page.evaluate("() => document.querySelector('#pa-candidature [data-pa-groupe-message]').classList.contains('est-en-erreur')"))

    # Dépôt du CV.
    fichier = "#pa-candidature-cv"
    page.set_input_files(fichier, LOURD)
    page.wait_for_timeout(200)
    check("CV de 11 Mo : la taille réelle est nommée", erreur(fichier) == M["cv_taille"].replace("%s", "11,0"), erreur(fichier))
    check("dépôt en état « refus »", page.get_attribute("#pa-candidature [data-pa-depot]", "data-etat") == "refus")
    page.set_input_files(fichier, PNG)
    page.wait_for_timeout(200)
    attendu = M["cv_format"].replace("%s", "cv.png", 1).replace("%s", "png", 1)
    check("image renommée : le type est lu dans le fichier", erreur(fichier) == attendu, erreur(fichier))
    page.set_input_files(fichier, PDF)
    page.wait_for_timeout(200)
    etat = page.evaluate("() => { const d = document.querySelector('#pa-candidature [data-pa-depot]'); return [d.getAttribute('data-etat'), d.querySelector('[data-pa-nom]').textContent, d.querySelector('.pa-depot__zone').offsetHeight]; }")
    check("PDF retenu : nom affiché, zone remplacée", etat[0] == "retenu" and etat[1] == "cv-essai.pdf" and etat[2] == 0, etat)
    check("PDF retenu : plus d'erreur", erreur(fichier) is None)
    page.click("#pa-candidature [data-pa-retirer]")
    check("retirer : retour à la zone vide", page.get_attribute("#pa-candidature [data-pa-depot]", "data-etat") == "vide")

    # Envois simulés : occupé, succès, refus de champ, panne.
    def remplir_contact():
        page.fill("#pa-contact-prenom", "Essai")
        page.fill("#pa-contact-nom", "Banc")
        page.fill("#pa-contact-courriel", "essai@exemple.ca")
        page.select_option("#pa-contact-sujet", index=1)
        page.check("#pa-contact-consentement_demande")

    route_contact = "**/wp-json/permalliance/v1/contact"
    page.route(route_contact, lambda r: r.fulfill(status=503, content_type="application/json", body=json.dumps({"message": M["indisponible"]})))
    remplir_contact()
    page.click("#pa-contact [data-pa-envoyer]")
    page.wait_for_timeout(300)
    b = page.evaluate("() => { const b = document.querySelector('#pa-contact [data-pa-bandeau]'); return [b.hidden, b.textContent]; }")
    check("panne : bandeau avec le message du serveur", b[0] is False and b[1] == M["indisponible"], b)
    check("panne : la saisie est conservée", page.input_value("#pa-contact-prenom") == "Essai" and page.is_checked("#pa-contact-consentement_demande"))
    check("panne : le bouton n'est plus occupé", page.get_attribute("#pa-contact [data-pa-envoyer]", "aria-busy") is None)
    page.unroute(route_contact)

    page.route(route_contact, lambda r: r.fulfill(status=422, content_type="application/json", body=json.dumps({"message": M["choix"], "champ": "sujet"})))
    page.click("#pa-contact [data-pa-envoyer]")
    page.wait_for_timeout(300)
    check("refus du serveur : l'erreur va au champ nommé", erreur("#pa-contact-sujet") == M["choix"] and invalide("#pa-contact-sujet"), erreur("#pa-contact-sujet"))
    page.unroute(route_contact)

    def lent(r):
        page.wait_for_timeout(1200)
        r.fulfill(status=200, content_type="application/json", body=json.dumps({"message": "Message transmis. Nous vous répondons dans les 24 heures ouvrables."}))

    page.select_option("#pa-contact-sujet", index=2)
    page.route(route_contact, lent)
    page.evaluate("() => document.querySelector('#pa-contact [data-pa-envoyer]').click()")
    page.wait_for_timeout(300)
    occ = page.evaluate("() => { const b = document.querySelector('#pa-contact [data-pa-envoyer]'); return [b.getAttribute('aria-busy'), b.disabled, b.textContent.trim()]; }")
    check("pendant l'envoi : aria-busy, jamais désactivé, libellé changé", occ == ["true", False, "Envoi en cours…"], occ)
    page.wait_for_timeout(1500)
    conf = page.evaluate("() => { const c = document.querySelector('[data-pa-confirmation=\"pa-contact\"]'); return [c.hidden, document.activeElement === c, c.textContent.trim(), document.querySelector('#pa-contact').hidden]; }")
    check("succès : la confirmation remplace le formulaire et prend le focus", conf[0] is False and conf[1] is True and conf[3] is True, conf)
    check("succès : elle dit la suite et le délai", "24 heures ouvrables" in conf[2], conf[2])
    page.close()

    # ------------------------------------------------------------------ 3. envois réels
    print("\n— Envois réels aux routes de l'extension")
    page = nav.new_page(viewport={"width": 1280, "height": 900})
    page.goto(f"{base}/banc-sections/", wait_until="networkidle")
    reponses = {}
    page.on("response", lambda r: "/wp-json/permalliance/v1/" in r.url and reponses.__setitem__(r.url.rsplit("/", 1)[1], r.status))

    page.fill("#pa-employeur-prenom", "Essai")
    page.fill("#pa-employeur-nom", "Banc")
    page.fill("#pa-employeur-courriel", "essai@exemple.ca")
    page.fill("#pa-employeur-entreprise", "Entreprise d'essai")
    page.fill("#pa-employeur-telephone", "4380000000")
    page.click("#pa-employeur [data-pa-envoyer]")
    page.wait_for_timeout(1500)
    check("employeur : contrat accepté, CRM absent → 503 « indisponible »", reponses.get("employeur") == 503 and page.inner_text("#pa-employeur [data-pa-bandeau]") == M["indisponible"], (reponses, page.inner_text("#pa-employeur [data-pa-bandeau]")))

    page.fill("#pa-contact-prenom", "Essai")
    page.fill("#pa-contact-nom", "Banc")
    page.fill("#pa-contact-courriel", "essai@exemple.ca")
    page.select_option("#pa-contact-sujet", index=1)
    page.check("#pa-contact-consentement_demande")
    page.click("#pa-contact [data-pa-envoyer]")
    page.wait_for_timeout(1500)
    check("contact : sujet revalidé contre la page, accepté → 503", reponses.get("contact") == 503, reponses)

    page.fill("#pa-depot-cv-prenom", "Essai")
    page.fill("#pa-depot-cv-nom", "Banc")
    page.fill("#pa-depot-cv-courriel", "essai@exemple.ca")
    page.select_option("#pa-depot-cv-secteur", index=1)
    page.set_input_files("#pa-depot-cv-cv", PDF)
    page.wait_for_timeout(200)
    page.check("#pa-depot-cv-consentement_candidature")
    page.click("#pa-depot-cv [data-pa-envoyer]")
    page.wait_for_timeout(2000)
    check("dépôt de CV : secteur revalidé et PDF accepté → 503", reponses.get("depot-cv") == 503, (reponses, page.inner_text("#pa-depot-cv [data-pa-bandeau]")))
    nav.close()

print(f"\n{'✓' if not ko else '✗'} {ok} réussis, {ko} échoués")
sys.exit(1 if ko else 0)
