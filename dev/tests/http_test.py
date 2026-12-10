#!/usr/bin/env python3
"""DoliFisc lab: pages, actions, token checks and permissions over HTTP.

Usage: dev/tests/run.sh http   (after "seed" and "integration": validated or filed March 2026 expected).
Only talks to the disposable lab on 127.0.0.1.
"""
import html
import http.cookiejar
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = "http://127.0.0.1:" + os.environ.get("LAB_HTTP_PORT", "8094")
MODULE = BASE + "/custom/dolifisc"
PASSWORD = "Dolifisc-Test-1234"
LOG = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "lab", "var", "log", "php-error.log")

passed = 0
failed = 0


def check(condition, message):
    global passed, failed
    if condition:
        passed += 1
    else:
        failed += 1
        print("ÉCHEC : " + message)
    return condition


class Session:
    def __init__(self, login, password):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        page = self.request(BASE + "/index.php")[1]
        token = re.search(r'name="token" value="([^"]+)"', page).group(1)
        body = self.request(BASE + "/index.php", {
            "token": token, "actionlogin": "login", "loginfunction": "loginfunction",
            "username": login, "password": password})[1]
        if 'name="password"' in body:
            raise SystemExit("Connexion impossible : " + login)

    def request(self, url, data=None):
        encoded = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        try:
            with self.opener.open(url, encoded, timeout=120) as response:
                raw = response.read()
                status, headers, final = response.status, response.headers, response.geturl()
        except urllib.error.HTTPError as error:
            raw = error.read()
            status, headers, final = error.code, error.headers, url
        self.headers = headers
        self.raw = raw
        self.url = final
        return status, raw.decode("utf-8", "replace")

    def token(self, url):
        body = self.request(url)[1]
        match = re.search(r'name="(?:anti-csrf-newtoken|token)" (?:value|content)="([^"]+)"', body)
        return match.group(1) if match else ""

    def post(self, url, data, token=True):
        data = dict(data)
        if token is True:
            data["token"] = self.token(MODULE + "/index.php")
        elif token:
            data["token"] = token
        return self.request(url, data)


def text_of(body):
    body = re.sub(r"(?s)<(script|style)\b.*?</\1>", " ", body)
    return html.unescape(re.sub(r"<[^>]+>", " ", body))


def refused(status, body):
    if status == 403:
        return True
    return "mod-dolifisc" not in body and re.search(
        r"Access forbidden|Accès refusé|Accès interdit|Enregistrement introuvable|Jeton de sécurité|token", text_of(body), re.I) is not None


def said(body, message):
    """Message anywhere in the page, including the notifications written by a script."""
    return message in html.unescape(body).replace("\\'", "'")


def page_ok(session, url, name, must=(), buttons=()):
    status, body = session.request(url)
    visible = text_of(body)
    check(status == 200, name + " : HTTP " + str(status))
    check("mod-dolifisc" in body, name + " : page du module non affichée")
    errors = re.findall(r"(?:Fatal error|Parse error|Warning: |Notice: |Deprecated: )[^\n]{0,200}", visible)
    check(not errors, name + " : erreur PHP " + str(errors[:3]))
    keys = re.findall(r"\b(?:DoliFisc[A-Z0-9_]\w*|DOLIFISC_\w+|ErrorBadValueForParamNotAString)", visible)
    check(not keys, name + " : clés non traduites " + str(sorted(set(keys))[:8]))
    for expected in must:
        check(expected in visible, name + " : texte absent « " + expected + " »")
    for label in buttons:
        check('value="%s"' % label in html.unescape(body) or ">%s</button>" % label in html.unescape(body), name + " : bouton absent « " + label + " »")
    return body


def declaration_ids(session):
    body = session.request(MODULE + "/index.php")[1]
    return {ref: int(i) for i, ref in re.findall(r'card\.php\?id=(\d+)[^>]*>(?:<[^>]+>)*\s*((?:CA3|CA12A|CA12|3310A|3514|3519)-[0-9TS\-]+)', body)}


def card_value(body, field):
    match = re.search(r'<td [^>]*data-field="%s" data-value="([^"]*)"' % re.escape(field), body)
    return match.group(1) if match else None


def run():
    log_size = os.path.getsize(LOG) if os.path.exists(LOG) else 0
    admin = Session("admin", "admin")

    # Pages
    ids = declaration_ids(admin)
    check("CA3-2026-03" in ids, "la déclaration de mars (test d'intégration) est listée : " + str(ids))
    march = ids.get("CA3-2026-03", 0)
    index = page_ok(admin, MODULE + "/index.php?mainmenu=billing&leftmenu=dolifisc", "tableau de bord", ["Prochaines échéances", "ne les télétransmet pas", "CA12", "CA3-2026-03"])
    check("/custom/dolifisc/index.php" in index and "action=create" in index, "menus de gauche sous Facturation")
    page_ok(admin, MODULE + "/index.php?search_year=2026&search_status=2&search_form=CA3", "liste filtrée", ["CA3-2026-03"])
    page_ok(admin, MODULE + "/card.php?action=create&form=CA3", "création", ["Nouvelle déclaration", "3310-CA3-SD"])
    card = page_ok(admin, MODULE + "/card.php?id=%d" % march, "fiche", ["Total à payer", "Déposée", "Cadre B"])
    check(card_value(card, "32") == "93", "fiche : total à payer 93, lu " + str(card_value(card, "32")))
    page_ok(admin, MODULE + "/card.php?id=%d&showall=1" % march, "fiche avec toutes les lignes", ["Masquer les lignes vides"])
    page_ok(admin, MODULE + "/detail.php?id=%d&line=A1" % march, "détail A1", ["FA2603-0001", "DFT Client France", "50"])
    page_ok(admin, MODULE + "/detail.php?id=%d&line=20" % march, "détail 20", ["SI2603-0002", "ER"])
    page_ok(admin, MODULE + "/anomalies.php?id=%d" % march, "anomalies", ["brouillon datée"])
    page_ok(admin, MODULE + "/admin/setup.php", "configuration", ["Périodicité de la CA3", "Règles de classement", "Compte de TVA à décaisser"])
    page_ok(admin, MODULE + "/admin/about.php", "à propos", ["3310-CA3-SD", "ne télétransmet"])
    status, body = admin.request(MODULE + "/card.php?id=999999")
    check(refused(status, body), "fiche inexistante refusée")
    status, body = admin.request(MODULE + "/detail.php?id=%d&line=ZZZ" % march)
    check(refused(status, body), "ligne inexistante refusée")

    # A token is required for every change
    before = set(declaration_ids(admin))
    data = {"action": "add", "form": "CA3", "period": "2026-06-01_2026-06-30"}
    admin.post(MODULE + "/card.php", data, token=False)
    admin.request(MODULE + "/card.php?" + urllib.parse.urlencode(data))
    admin.post(MODULE + "/card.php", data, token="0123456789abcdef0123456789abcdef")
    check(set(declaration_ids(admin)) == before, "création sans jeton ou avec un faux jeton refusée")
    status, body = admin.post(MODULE + "/card.php", data, token=False)
    check(said(body, "Jeton de sécurité absent ou expiré") or status == 403, "refus sans jeton : message traduit")

    # Life cycle through the pages
    status, body = admin.post(MODULE + "/card.php", data)
    match = re.search(r"card\.php\?id=(\d+)", admin.url)
    check(match is not None, "création de juin : redirection vers la fiche (" + admin.url + ")")
    if not match:
        return finish()
    june = int(match.group(1))
    url = MODULE + "/card.php?id=%d" % june
    status, body = admin.post(MODULE + "/card.php", data)
    check(said(body, "Un brouillon existe déjà") and said(body, "CA3-2026-06"), "double soumission de la création refusée")
    check("CA3-2026-06-2" not in declaration_ids(admin), "pas de second brouillon")
    body = page_ok(admin, url, "fiche de juin", ["Brouillon"], ["Recalculer", "Enregistrer les saisies"])
    check(card_value(body, "22") == "0", "juin : crédit de mars nul reporté")

    status, body = admin.post(url, {"action": "recalculate"})
    check(said(body, "Déclaration recalculée"), "recalcul")
    status, body = admin.post(url, {"action": "savevalues", "field_29": "1 250", "field_22A": "<b>x</b>95"})
    check(said(body, "Saisies enregistrées"), "enregistrement des saisies")
    check(card_value(body, "29") == "1250" and card_value(body, "32") == "1250", "saisie reportée dans le total")
    check("<b>x</b>" not in body, "le texte saisi est échappé ou nettoyé")
    status, body = admin.post(url, {"action": "savevalues", "field_29": "1 249,60"})
    check(said(body, "Montants arrondis") and said(body, "1 249,60"), "l'arrondi d'un montant à centimes est signalé")
    check(card_value(body, "29") == "1250", "montant arrondi à l'euro")
    status, body = admin.post(url, {"action": "savevalues", "field_29": "1 250"})
    check(not said(body, "Montants arrondis"), "pas de message d'arrondi pour un montant entier")
    status, body = admin.post(url, {"action": "savevalues", "field_29": "abc"})
    check(said(body, "Montants refusés"), "montant invalide refusé")
    status, body = admin.post(url, {"action": "recalculate", "field_29": "1 260"})
    check(said(body, "Déclaration recalculée") and card_value(body, "29") == "1260", "une saisie en cours est gardée par le recalcul")
    admin.post(url, {"action": "savevalues", "field_29": "1 250"})

    token = admin.token(MODULE + "/index.php")
    status, body = admin.request(url + "&action=validate&token=" + token)
    check("Elle sera figée" in text_of(body), "demande de confirmation de validation")
    status, body = admin.post(url, {"action": "confirm_validate", "confirm": "yes"})
    check(said(body, "Déclaration validée"), "validation")
    body = page_ok(admin, url, "fiche validée", ["Validée"], ["Marquer comme déposée"])
    check('name="field_29"' not in body, "aucune saisie possible sur une déclaration validée")
    status, body = admin.post(url, {"action": "savevalues", "field_29": "1"})
    check(card_value(body, "29") == "1250", "modification d'une déclaration validée refusée")
    status, body = admin.request(url + "&action=delete&token=" + admin.token(MODULE + "/index.php"))
    check("Supprimer définitivement" not in text_of(body), "pas de confirmation de suppression sur une validée")
    admin.post(url, {"action": "confirm_delete", "confirm": "yes"})
    check("CA3-2026-06" in declaration_ids(admin), "suppression d'une déclaration validée refusée")
    status, body = admin.request(url + "&action=unvalidate&token=" + admin.token(MODULE + "/index.php"))
    check("Repasser la déclaration en brouillon" in text_of(body), "demande de confirmation de dévalidation")
    status, body = admin.post(url, {"action": "confirm_unvalidate", "confirm": "yes"})
    check(said(body, "repassée en brouillon"), "dévalidation")

    # Read only user
    reader = Session("dflecteur", PASSWORD)
    page_ok(reader, MODULE + "/index.php", "lecteur : tableau de bord")
    body = page_ok(reader, MODULE + "/card.php?id=%d" % march, "lecteur : fiche")
    body = page_ok(reader, url, "lecteur : brouillon")
    check('value="recalculate"' not in body and 'name="field_29"' not in body, "lecteur : aucun bouton de modification")
    body = page_ok(reader, MODULE + "/detail.php?id=%d&line=A1" % march, "lecteur : détail", ["FA2603-0001", "Non autorisé"])
    check("DFT Client" not in body, "lecteur sans droit tiers : noms masqués")
    check("Contrôle avec la comptabilité" in text_of(card), "administrateur : contrôle avec la comptabilité")
    check("Contrôle avec la comptabilité" not in text_of(reader.request(MODULE + "/card.php?id=%d" % march)[1]),
          "lecteur sans droit comptable : pas de contrôle avec la comptabilité")
    page_ok(reader, MODULE + "/anomalies.php?id=%d" % march, "lecteur : anomalies")
    for path in ("CA3-2026-03/../../../conf.php", "../../mysql/ibdata1"):
        reader.request(BASE + "/document.php?modulepart=dolifisc&entity=1&file=" + path)
        check(not reader.raw.startswith(b"%PDF") and b"dolibarr_main_db" not in reader.raw, "lecteur : chemin refusé " + path)
    reader_token = reader.token(MODULE + "/index.php") or reader.token(url)
    for action in ({"action": "recalculate"}, {"action": "savevalues", "field_29": "7"}, {"action": "confirm_validate", "confirm": "yes"},
                   {"action": "confirm_delete", "confirm": "yes"}):
        status, body = reader.post(url, action, token=reader_token or "x")
        check(refused(status, body), "lecteur : action refusée " + action["action"])
    status, body = reader.post(MODULE + "/card.php", data, token=reader_token or "x")
    check(refused(status, body), "lecteur : création refusée")
    status, body = reader.request(MODULE + "/card.php?action=create&form=CA3")
    check('name="action" value="add"' not in body, "lecteur : formulaire de création refusé")
    for page in ("/admin/setup.php", "/admin/about.php"):
        status, body = reader.request(MODULE + page)
        check(refused(status, body), "lecteur : " + page + " refusé")
    check(card_value(admin.request(url)[1], "29") == "1250", "rien n'a été modifié par le lecteur")

    accounting_entries(admin, reader, march)

    # No right, then external user
    for login in ("dfsans", "dfexterne"):
        other = Session(login, PASSWORD)
        for page in ("/index.php", "/card.php?id=%d" % march, "/detail.php?id=%d&line=A1" % march, "/anomalies.php?id=%d" % march, "/entries.php?id=%d" % march, "/admin/setup.php"):
            status, body = other.request(MODULE + page)
            check("mod-dolifisc" not in body, login + " : " + page + " refusé")

    # Filing, then deletion of a draft
    admin.post(url, {"action": "confirm_validate", "confirm": "yes"})
    status, body = admin.post(url, {"action": "setfiled", "date_filed": "2026-05-12"})
    check("Elle ne pourra plus être dévalidée" in text_of(body) and not said(body, "marquée comme déposée"), "demande de confirmation du dépôt")
    check("Marquer comme déposée" in text_of(admin.request(url)[1]) or 'value="Marquer comme déposée"' in html.unescape(admin.request(url)[1]),
          "toujours validée sans confirmation")
    status, body = admin.post(url, {"action": "confirm_setfiled", "confirm": "yes", "date_filed": "2026-05-12"})
    check(said(body, "marquée comme déposée"), "dépôt")
    status, body = admin.post(url, {"action": "confirm_unvalidate", "confirm": "yes"})
    check("Déposée" in text_of(body) and not said(body, "repassée en brouillon"), "une déclaration déposée ne se dévalide pas")
    status, body = admin.post(MODULE + "/card.php", {"action": "add", "form": "CA3", "period": "custom", "period_start": "2026-05-31", "period_end": "2026-05-01"})
    check(said(body, "Formulaire ou période invalide"), "période inversée refusée")
    status, body = admin.post(MODULE + "/card.php", {"action": "add", "form": "CA3", "period": "custom", "period_start": "2027-01-01", "period_end": "2027-01-31"})
    match = re.search(r"card\.php\?id=(\d+)", admin.url)
    if check(match is not None, "création d'une période 2027"):
        draft = MODULE + "/card.php?id=%d" % int(match.group(1))
        page_ok(admin, draft, "fiche 2027", ["ne correspond pas au millésime 2026"])
        status, body = admin.request(draft + "&action=delete&token=" + admin.token(MODULE + "/index.php"))
        check("Supprimer définitivement" in text_of(body), "demande de confirmation de suppression")
        status, body = admin.post(draft, {"action": "confirm_delete", "confirm": "yes"})
        check(said(body, "supprimée"), "suppression d'un brouillon")

    # Setup
    setup = MODULE + "/admin/setup.php"
    values = {"action": "update", "DOLIFISC_PERIODICITY": "quarterly", "DOLIFISC_DEADLINE_DAY": "19",
              "DOLIFISC_IMMO_ACCOUNT_PREFIXES": "2", "DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES": "775",
              "DOLIFISC_RC_DEFAULT_RATE": "20", "new_value": "624", "new_direction": "purchase", "new_type": "account",
              "new_target_purchase": "no_deduction", "new_target_sale": "sale_taxed"}
    admin.post(setup, values, token=False)
    check("624" not in re.sub(r"(?s)^.*?Règles de classement", "", text_of(admin.request(setup)[1])), "configuration sans jeton refusée")
    status, body = admin.post(setup, values)
    check('name="delete_rule[]" value="0"' in body and "TVA non déductible" in text_of(body), "règle ajoutée")
    check(re.search(r'value="quarterly" selected', body) is not None, "périodicité enregistrée")
    page_ok(admin, MODULE + "/index.php", "tableau de bord trimestriel", ["Trimestrielle", "2026-T3"])
    values.update({"DOLIFISC_PERIODICITY": "monthly", "DOLIFISC_DEADLINE_DAY": "15", "new_value": "bad value;", "delete_rule[]": ["0"]})
    status, body = admin.post(setup, values)
    check('name="delete_rule[]"' not in body, "règle supprimée")
    check(said(body, "Règle refusée"), "règle invalide refusée")

    values.update({"new_value": "", "DOLIFISC_DEADLINE_DAY": "31", "DOLIFISC_RC_DEFAULT_RATE": "abc", "DOLIFISC_IMMO_ACCOUNT_PREFIXES": "2;205",
                   "DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES": "7" * 65, "DOLIFISC_PERIODICITY": "weekly"})
    status, body = admin.post(setup, values)
    for message in ("de 1 à 28", "un taux supérieur à 0", "format non accepté", "64 caractères au plus",
                    "valeur non proposée", "Les autres réglages sont enregistrés"):
        check(said(body, message), "configuration : message « " + message + " »")
    body = admin.request(setup)[1]
    check('value="15"' in body and 'value="775"' in body and 'value="2"' in body, "configuration : valeurs précédentes conservées")

    forms_of_all_regimes(admin, reader=Session("dflecteur", PASSWORD))

    # Server log
    log = ""
    if os.path.exists(LOG):
        with open(LOG, encoding="utf-8", errors="replace") as handle:
            handle.seek(log_size)
            log = handle.read()
    lines = [line for line in log.splitlines() if "dolifisc" in line.lower()]
    check(not lines, "erreurs PHP du module dans le journal : " + "\n".join(lines[:10]))
    finish()


def accounting_entries(admin, reader, march):
    """Entry of the CA3 of March: needs the accounts and the accounting period set by the integration test."""
    url = MODULE + "/entries.php?id=%d" % march
    page_ok(admin, url, "écritures : aperçu", ["Aperçu de l'écriture", "44571", "523,00", "1 293,00"], ["Enregistrer l'écriture"])
    check("Générer les écritures comptables" in text_of(admin.request(MODULE + "/card.php?id=%d" % march)[1]), "fiche : bouton des écritures")
    for action in ("createentries", "confirm_deleteentries"):
        for session, token, who in ((admin, False, "sans jeton"), (reader, True, "lecteur")):
            status, body = session.post(url, {"action": action, "confirm": "yes"}, token=token)
            check(refused(status, body) or said(body, "Jeton de sécurité"), "écritures %s refusé %s" % (action, who))
    check(refused(*reader.request(url)), "écritures : page refusée au lecteur sans droit de comptabilité")
    check(refused(*admin.request(MODULE + "/entries.php?id=999999")), "écritures : déclaration inexistante")
    page_ok(admin, url, "écritures : toujours rien", ["Aperçu de l'écriture"])
    status, body = admin.post(url, {"action": "createentries"})
    check(said(body, "Écriture enregistrée dans le grand livre"), "écritures : création")
    page_ok(admin, url, "écritures : enregistrées", ["Écriture dans le grand livre", "44551", "Supprimer l'écriture"])
    status, body = admin.post(url, {"action": "createentries"})
    check(said(body, "est dans le grand livre : supprimez-la"), "écritures : pas de doublon")
    status, body = admin.post(url.replace("entries.php", "card.php"), {"action": "confirm_unvalidate", "confirm": "yes"})
    check("Déposée" in text_of(body) or "Validée" in text_of(body), "écritures : déclaration toujours validée")
    status, body = admin.request(url + "&action=deleteentries&token=" + admin.token(url))
    check("Supprimer du grand livre toutes les lignes" in text_of(body), "écritures : demande de confirmation")
    status, body = admin.post(url, {"action": "confirm_deleteentries", "confirm": "yes"})
    check(said(body, "Écriture supprimée du grand livre"), "écritures : suppression")


def new_declaration(session, form, start, end):
    session.post(MODULE + "/card.php", {"action": "add", "form": form, "period": "custom", "period_start": start, "period_end": end})
    match = re.search(r"card\.php\?id=(\d+)", session.url)
    if check(match is not None, "création %s %s %s" % (form, start, end)):
        return MODULE + "/card.php?id=" + match.group(1)
    return None


def remove(session, url):
    status, body = session.post(url, {"action": "confirm_delete", "confirm": "yes"})
    check(said(body, "supprimée"), "suppression du brouillon " + url)


def forms_of_all_regimes(admin, reader):
    """Other forms: needs the declarations left by the integration test."""
    numbers = {"CA3": "3310-CA3-SD", "3310A": "3310-A-SD", "CA12": "3517-S-SD", "3514": "3514-SD", "CA12A": "3517-AGR-SD", "3519": "3519-SD"}
    for code, number in numbers.items():
        body = page_ok(admin, MODULE + "/card.php?action=create&form=" + code, "création " + code, [number, "Période"])
        check('name="form" value="%s"' % code in body, "formulaire choisi " + code)
    page_ok(admin, MODULE + "/admin/about.php", "à propos : tous les formulaires", list(numbers.values()))

    # Declarations validated by the integration test: card, anomalies and detail
    ids = declaration_ids(admin)
    expected = {
        "3310A-2026-07": ("47", "100", ["Taxes assimilées", "145"]),
        "CA12-2026-03": ("56", "113", ["TVA brute", "Base de calcul des acomptes"]),
        "CA12-20260401-20261231": ("51", "160", ["Demande de remboursement", "2026"]),
        "3514-2026-S2": ("03", "1600", ["Acompte"]),
        "3519-20260401-20261231": ("R", "1000", ["cadre VII de la CA12"]),
    }
    for ref, (field, value, texts) in expected.items():
        if not check(ref in ids, "déclaration présente : " + ref + " " + str(sorted(ids))):
            continue
        url = MODULE + "/card.php?id=%d" % ids[ref]
        body = page_ok(admin, url, "fiche " + ref, texts + [ref])
        check(card_value(body, field) == value, "%s : case %s = %s, lue %s" % (ref, field, value, card_value(body, field)))
        page_ok(admin, url + "&showall=1", "fiche avec toutes les lignes " + ref)
        page_ok(admin, MODULE + "/anomalies.php?id=%d" % ids[ref], "anomalies " + ref)
        page_ok(reader, url, "lecteur : fiche " + ref)
    if "CA12-2026-03" in ids:
        page_ok(admin, MODULE + "/detail.php?id=%d&line=5A" % ids["CA12-2026-03"], "détail CA12 5A", ["SI2603"])
        page_ok(admin, MODULE + "/anomalies.php?id=%d" % ids["CA12-2026-03"], "anomalie d'importation", ["Importation"])

    # Manual entries of every kind on a 3310-A draft
    url = new_declaration(admin, "3310A", "2026-09-01", "2026-09-30")
    if url:
        status, body = admin.post(url, {"action": "savevalues", "field_55_N": "1 234,5", "field_47_B": "20 000", "field_81_1_I": 'Parc <b>éolien</b> " >', "field_ALONE": "1"})
        check(said(body, "Saisies enregistrées"), "3310-A : saisies")
        check(card_value(body, "47") == "200", "3310-A : taxe calculée sur la base saisie, lue " + str(card_value(body, "47")))
        check('value="1234,5"' in body, "3310-A : quantité décimale affichée")
        typed = re.search(r'name="field_81_1_I"[^>]*value="([^"]*)"', body)
        check(typed is not None and "<" not in typed.group(1) and ">" not in typed.group(1) and "&gt;" in typed.group(1), "3310-A : texte échappé dans le champ, lu " + str(typed and typed.group(1)))
        status, body = admin.post(url, {"action": "savevalues", "field_55_N": "douze"})
        check(said(body, "Montants refusés"), "3310-A : quantité invalide refusée")
        remove(admin, url)

    # A refund request without any source, then a CA12A and a CA12 of 2027
    url = new_declaration(admin, "3519", "2026-09-01", "2026-09-30")
    if url:
        body = page_ok(admin, url, "3519 sans source", ["Aucune déclaration de la même période", "Aucun montant de remboursement"])
        status, body = admin.post(url, {"action": "confirm_validate", "confirm": "yes"})
        check(not said(body, "Déclaration validée"), "3519 sans montant : validation refusée")
        remove(admin, url)
    url = new_declaration(admin, "CA12A", "2025-04-01", "2026-03-31")
    if url:
        body = page_ok(admin, url, "CA12A décalée", ["3517-AGR-SD", "05/08/2026"])
        remove(admin, url)
    url = new_declaration(admin, "CA12", "2027-01-01", "2027-12-31")
    if url:
        page_ok(admin, url, "CA12 2027", ["supprimé à compter du 1er janvier 2027"])
        remove(admin, url)
    page_ok(admin, MODULE + "/card.php?action=create&form=CA12&period=2027-01-01_2027-12-31", "création CA12 2027", ["supprimé à compter du 1er janvier 2027"])

    # Periods refused
    for form, start, end, message in (("3514", "2026-03-01", "2026-08-31", "semestre civil"), ("CA12", "2024-01-01", "2026-12-31", "deux ans au plus"),
                                      ("ZZZ", "2026-01-01", "2026-01-31", "Formulaire ou période invalide")):
        status, body = admin.post(MODULE + "/card.php", {"action": "add", "form": form, "period": "custom", "period_start": start, "period_end": end})
        check(said(body, message), "période refusée " + form)

    # The regime drives the dashboard and the proposed form
    setup = MODULE + "/admin/setup.php"
    values = {"action": "update", "DOLIFISC_PERIODICITY": "monthly", "DOLIFISC_DEADLINE_DAY": "15",
              "DOLIFISC_IMMO_ACCOUNT_PREFIXES": "2", "DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES": "775",
              "DOLIFISC_RC_DEFAULT_RATE": "20"}
    for regime, texts, default in (("simplified", ["Réel simplifié", "3517-S-SD", "3514-SD"], "CA12"),
                                   ("agricultural", ["Simplifié agricole", "3517-AGR-SD"], "CA12A"),
                                   ("normal", ["Réel normal", "3310-CA3-SD"], "CA3")):
        status, body = admin.post(setup, dict(values, DOLIFISC_REGIME=regime))
        check(re.search(r'value="%s" selected' % regime, body) is not None, "régime enregistré " + regime)
        page_ok(admin, MODULE + "/index.php", "tableau de bord " + regime, texts)
        body = page_ok(admin, MODULE + "/card.php?action=create", "création par défaut " + regime)
        check('name="form" value="%s"' % default in body, "formulaire proposé " + default)


def finish():
    print("%d vérification(s) réussie(s), %d échec(s)" % (passed, failed))
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    run()
