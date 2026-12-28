#!/usr/bin/env python3
"""Dauerdienst: Anmeldung bei der Hersteller-Cloud, MQTT-Verbindung, Zustandsdatei und Auftraege.

Aufruf ohne Schalter: Dienst (gestartet ueber dienst.sh). --pruefen: Umgebung pruefen, --fassung.
"""
import copy
import hashlib
import http.client
import json
import os
import queue
import random
import re
import shutil
import signal
import ssl
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
from datetime import datetime, timedelta, timezone

try:
    import fcntl
except ImportError:
    fcntl = None

sys.dont_write_bytecode = True
HIER = os.path.dirname(os.path.realpath(__file__))
if HIER not in sys.path:
    sys.path.insert(0, HIER)

import uhrabgleich  # noqa: E402

TAKT_S = 0.25
HERZSCHLAG_S = 20
ANSTOSS_ABSTAND_S = 5
LOG_GRENZE = 512000
MELDUNG_GRENZE = 262144
HTTP_FRIST_S = 15


class Angehalten(BaseException):
    pass


class Abgelehnt(Exception):
    def __init__(self, grund, text):
        super().__init__(text)
        self.grund = grund
        self.text = text


class CloudFehler(Exception):
    def __init__(self, grund, text, status=0):
        super().__init__(text)
        self.grund = grund
        self.text = text
        self.status = status


def json_lesen(pfad):
    try:
        with open(pfad, "rb") as f:
            d = json.loads(f.read().decode("utf-8"))
    except (OSError, ValueError, UnicodeDecodeError):
        return None
    return d if isinstance(d, dict) else None


def json_schreiben(pfad, daten, rechte=0o600):
    tmp = "%s.%d.tmp" % (pfad, os.getpid())
    try:
        fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, rechte)
        with os.fdopen(fd, "wb") as f:
            f.write(json.dumps(daten, ensure_ascii=False, separators=(",", ":")).encode("utf-8"))
        os.chmod(tmp, rechte)
        os.replace(tmp, pfad)
        return True
    except (OSError, ValueError, TypeError):
        try:
            os.unlink(tmp)
        except OSError:
            pass
        return False


def ganz(w, ersatz=None):
    if isinstance(w, bool):
        return ersatz
    if isinstance(w, int):
        return w
    if isinstance(w, float) and w == int(w):
        return int(w)
    if isinstance(w, str) and re.match(r"-?[0-9]{1,12}\Z", w.strip()):
        return int(w.strip())
    return ersatz


def bereich(w, vorgabe, lo, hi):
    n = ganz(w)
    return n if n is not None and lo <= n <= hi else vorgabe


def feld(d, *namen):
    for n in namen:
        if not isinstance(d, dict) or n not in d:
            return None
        d = d[n]
    return d


def zeit_lesen(text):
    if not isinstance(text, str):
        return 0
    t = text.strip().replace(" ", "T")
    t = re.sub(r"\.[0-9]+", "", t)
    if t.endswith("Z"):
        t = t[:-1] + "+00:00"
    try:
        d = datetime.fromisoformat(t)
    except ValueError:
        return 0
    if d.tzinfo is None:
        d = d.replace(tzinfo=timezone.utc)
    return int(d.timestamp())


def minuten_bis_mitternacht(jetzt=None):
    j = jetzt or datetime.now()
    m = (j + timedelta(days=1)).replace(hour=0, minute=0, second=0, microsecond=0)
    return max(1, min(1440, int((m - j).total_seconds() // 60) + 1))


def kann_auftrag(m):
    return any(k in (s or {}) for s in (feld(m, "cfg", "sc"), feld(m, "dat", "sc")) for k in ("ots", "once"))


def nachrichten(befehl, wert, m, jetzt=None):
    """Nachrichten an den Maeher zu einem Befehl, ohne Umschlag. Belege je Befehl: README, Abschnitt Schnittstelle."""
    draht = m.get("protokoll") != 1
    cfg = m.get("cfg") or {}
    sc = cfg.get("sc") if isinstance(cfg.get("sc"), dict) else None
    fest = {"start": 1, "stop": 2, "home": 3, "sicher_heim": 9, "neustart": 7, "aktualisieren": 0}
    if befehl in fest:
        return [{"cmd": fest[befehl]}]
    if befehl == "sperre":
        return [{"cmd": 5 if wert else 6}]
    if befehl == "auto":
        return [{"sc": {"m": 1, "distm": 0}}] if draht else [{"cmd": 0, "sc": {"enabled": 1}}]
    if befehl == "man":
        return [{"sc": {"m": 0}}] if draht else [{"sc": {"enabled": 0}}]
    if befehl == "party":
        if draht:
            return [{"sc": {"m": 2 if wert else 1, "distm": 0}}]
        return [{"cmd": 0, "sc": {"enabled": 0 if wert else 1}}]
    if befehl in ("pause", "eod"):
        n = minuten_bis_mitternacht(jetzt) if befehl == "eod" else wert
        p = {"sc": {"m": 0, "distm": n}} if draht else {"sc": {"paused": n}}
        return [p, {"cmd": 3}] if befehl == "eod" else [p]
    if befehl == "regen":
        return [{"rd": wert}] if draht else [{"cfg": {"rd": wert}}]
    if befehl == "drehmoment":
        if "tq" not in cfg:
            raise Abgelehnt("nicht_unterstuetzt", "Der Maeher meldet kein Raddrehmoment")
        return [{"tq": wert}] if draht else [{"cfg": {"tq": wert}}]
    if befehl in ("job", "kante"):
        if not cfg:
            raise Abgelehnt("keine_daten", "Vom Maeher liegen noch keine Einstellungen vor")
        if not kann_auftrag(m):
            raise Abgelehnt("nicht_unterstuetzt", "Der Maeher meldet keinen Einmalauftrag")
        if befehl == "kante":
            return [{"sc": {"ots": {"bc": 1, "wtm": 0}}}] if draht else [{"cmd": 101}]
        rand = 1 if m.get("_kante") else 0
        if draht:
            return [{"sc": {"ots": {"bc": rand, "wtm": wert}}}]
        return [{"cmd": 10, "sc": {"once": {"cfg": {"cut": {"b": rand, "z": []}}, "time": wert}}}]
    if befehl == "mehrzeit":
        if not draht:
            raise Abgelehnt("nicht_unterstuetzt", "Die Mehrzeit gibt es nur bei Maehern mit Begrenzungsdraht")
        if sc is None or not isinstance(sc.get("d"), list):
            raise Abgelehnt("keine_daten", "Vom Maeher liegt noch kein Zeitplan vor")
        neu = {k: copy.deepcopy(v) for k, v in sc.items() if k not in ("ots", "distm")}
        neu["p"] = wert
        return [{"sc": neu}]
    if befehl == "zone":
        if not draht:
            raise Abgelehnt("nicht_unterstuetzt", "Die Zone laesst sich nur bei Maehern mit Begrenzungsdraht waehlen")
        mz, folge = cfg.get("mz"), cfg.get("mzv")
        if not isinstance(mz, list) or not isinstance(folge, list) or not folge:
            raise Abgelehnt("keine_daten", "Vom Maeher liegt noch keine Zoneneinteilung vor")
        z = wert - 1
        if z >= len(mz) or not mz[z]:
            raise Abgelehnt("zone_ungueltig", "Zone %d ist am Maeher nicht eingerichtet" % wert)
        if z not in folge:
            raise Abgelehnt("zone_ungueltig", "Zone %d hat keinen Anteil an der Startfolge" % wert)
        steht = ganz(feld(m, "dat", "lz"), 0)
        versatz = (folge.index(z) - steht) % len(folge)
        return [{"mzv": [folge[(versatz + i) % len(folge)] for i in range(len(folge))]}]
    raise Abgelehnt("unbekannter_befehl", "Unbekannter Befehl")


class Zaehler:
    def __init__(self, pfad):
        self.pfad = pfad
        d = json_lesen(pfad) or {}
        self.d = {"tag": str(d.get("tag") or ""), "abrufe": ganz(d.get("abrufe"), 0), "anmeldungen": ganz(d.get("anmeldungen"), 0),
                  "verbindungen": ganz(d.get("verbindungen"), 0),
                  "befehle": d.get("befehle") if isinstance(d.get("befehle"), dict) else {},
                  "abfragen": d.get("abfragen") if isinstance(d.get("abfragen"), dict) else {},
                  "fenster": [x for x in d.get("fenster", []) if isinstance(x, int)] if isinstance(d.get("fenster"), list) else [],
                  "sperre_bis": ganz(d.get("sperre_bis"), 0)}
        self.tag()

    def tag(self):
        heute = time.strftime("%Y-%m-%d")
        if self.d["tag"] != heute:
            self.d.update(tag=heute, abrufe=0, anmeldungen=0, verbindungen=0, befehle={}, abfragen={})
        jetzt = int(time.time())
        if self.d["sperre_bis"] > jetzt + 7 * 86400:
            self.d["sperre_bis"] = 0
        return self.d

    def plus(self, art, kennung=None):
        d = self.tag()
        if kennung is None:
            d[art] += 1
        else:
            d[art][kennung] = ganz(d[art].get(kennung), 0) + 1
        json_schreiben(self.pfad, d)

    def stand(self, art, kennung=None):
        d = self.tag()
        return d[art] if kennung is None else ganz(d[art].get(kennung), 0)


class Dienst:
    def __init__(self, wurzel, ordner):
        self.wurzel = wurzel
        self.ordner = ordner
        self.config = os.path.join(wurzel, "config", "plugins", ordner, "landroid.json")
        self.zugang_pfad = os.path.join(wurzel, "config", "plugins", ordner, "zugang.json")
        self.daten = os.path.join(wurzel, "data", "plugins", ordner)
        self.log_pfad = os.path.join(wurzel, "log", "plugins", ordner, "dienst.log")
        self.fluechtig = os.path.join("/tmp", ordner)
        self.stand_pfad = os.path.join(self.fluechtig, "dienst.json")
        self.takt_php = os.path.join(HIER, "cron.php")
        self.ein = os.path.join(self.daten, "auftraege")
        self.aus = os.path.join(self.daten, "antworten")
        for o in (self.daten, self.ein, self.aus, os.path.dirname(self.log_pfad), self.fluechtig):
            os.makedirs(o, exist_ok=True)
        for o in (self.ein, self.aus):
            os.chmod(o, 0o700)
        self.s = json_lesen(os.path.join(HIER, "schnittstelle.json"))
        if not self.s or not self.s.get("clouds"):
            raise SystemExit("FEHLER: schnittstelle.json fehlt oder ist nicht lesbar.")
        self.g = self.s["grenzen"]
        self.zaehler = Zaehler(os.path.join(self.daten, "zaehler.json"))
        self.sitzung_pfad = os.path.join(self.daten, "sitzung.json")
        self.sitzung = {}
        self.geheim = []
        self.zugang = None
        self.cfg = dict(self.s["vorgaben"])
        self.kennungen = []
        self.merk_zeit = {}
        self.start_ts = int(time.time())
        self.maeher = {}
        self.abruf_ts = 0
        self.phase = "start"
        self.grund = ""
        self.grundtext = ""
        self.warte_bis = 0.0
        self.fehl_http = 0
        self.liste_ab = 0.0
        self.c = None
        self.lauf = 0
        self.verbunden = False
        self.verbunden_seit = 0
        self.abonniert = False
        self.getrennt_seit = self.start_ts
        self.http_grund = ("", "")
        self.themen = {}
        self.mqtt_ab = 0.0
        self.wartet_auf_netz = False
        self.abgewiesen = 0
        self.fehl_mqtt = 0
        self.abbrueche = 0
        self.anmelden_neu = False
        self.post = queue.Queue()
        self.offen = []
        self.abfrage_ts = {}
        self.unbeantwortet = {}
        self.nummer = random.randint(1024, 65535)
        self.schmutzig = True
        self.letzter_stand = 0.0
        self.anstoss = False
        self.letzter_anstoss = 0.0
        self.kind = None
        self.ende = False
        self.letzte_meldung = {}
        self.einst_ab = 0.0
        self._alt_laden()

    # ---- Protokoll ----

    def saeubern(self, text):
        t = str(text)
        for g in self.geheim:
            if len(g) >= 4:
                t = t.replace(g, "***").replace(urllib.parse.quote(g), "***")
        for k in list(self.maeher) + self.kennungen:
            if len(k) >= 8:
                t = t.replace(k, "..." + k[-4:])
        t = re.sub(r"eyJ[A-Za-z0-9_+/%=-]{8,}(?:\.[A-Za-z0-9_+/%=-]+)*", "***", t)
        return re.sub(r"[\x00-\x1f\x7f]+", " ", t).strip()

    def log(self, text):
        z = "[%s] %s\n" % (time.strftime("%Y-%m-%d %H:%M:%S"), self.saeubern(text))
        try:
            if os.path.isfile(self.log_pfad) and os.path.getsize(self.log_pfad) > LOG_GRENZE:
                with open(self.log_pfad, "rb") as f:
                    rest = b"".join(f.read().splitlines(True)[-200:])
                with open(self.log_pfad, "wb") as f:
                    f.write(rest)
            with open(self.log_pfad, "ab") as f:
                f.write(z.encode("utf-8", "replace"))
        except OSError:
            pass

    def log_neu(self, schluessel, text, frist=3600):
        alt = self.letzte_meldung.get(schluessel)
        jetzt = time.monotonic()
        if alt and alt[0] == text and jetzt - alt[1] < frist:
            return
        self.letzte_meldung[schluessel] = (text, jetzt)
        self.log(text)

    # ---- Einstellungen ----

    def _geaendert(self, pfad):
        try:
            s = os.stat(pfad)
            z = (s.st_mtime_ns, s.st_size, s.st_ino)
        except OSError:
            z = None
        if self.merk_zeit.get(pfad, 0) == z:
            return False
        self.merk_zeit[pfad] = z
        return True

    def einstellungen(self):
        if self._geaendert(self.config):
            d = json_lesen(self.config) or {}
            v = self.s["vorgaben"]
            self.cfg = {
                "abruf_min": bereich(d.get("abruf_min"), v["abruf_min"], 10, 1440),
                "abfrage_min": bereich(d.get("abfrage_min"), v["abfrage_min"], 0, 240),
                "grenze_abrufe": bereich(d.get("grenze_abrufe"), v["grenze_abrufe"], 50, 180),
                "grenze_befehle": bereich(d.get("grenze_befehle"), v["grenze_befehle"], 1, 250),
            }
            neu = []
            for m in d.get("mowers") if isinstance(d.get("mowers"), list) else []:
                k = str(m.get("kennung") or "").strip() if isinstance(m, dict) else ""
                if k and k not in neu:
                    neu.append(k)
            if neu != self.kennungen:
                self.kennungen = neu
                if self.c is not None:
                    self.trennen()
                self.mqtt_ab = 0.0
                self.schmutzig = True
        if self._geaendert(self.zugang_pfad):
            d = json_lesen(self.zugang_pfad) or {}
            email, wort, cloud = str(d.get("email") or "").strip(), str(d.get("passwort") or ""), str(d.get("cloud") or "worx")
            neu = {"email": email, "passwort": wort, "cloud": cloud} if email and wort and cloud in self.s["clouds"] else None
            if neu != self.zugang:
                war = self.zugang
                self.zugang = neu
                self.geheim = [x for x in (wort, email) if x]
                self.trennen()
                self._sitzung_laden()
                self.warte_bis = 0.0
                self.fehl_http = 0
                self.mqtt_ab = 0.0
                if war is not None or not self._konto_passt():
                    self.maeher = {}
                    self.abruf_ts = 0
                    self.liste_ab = 0.0
                self.schmutzig = True

    def _konto(self):
        z = self.zugang or {}
        return hashlib.sha256(("%s|%s|%s" % (z.get("cloud"), str(z.get("email")).lower(), z.get("passwort"))).encode("utf-8")).hexdigest()

    def _konto_passt(self):
        return bool(self.sitzung.get("konto")) and self.sitzung.get("konto") == self._konto()

    def _sitzung_laden(self):
        d = json_lesen(self.sitzung_pfad) or {}
        self.sitzung = d if self.zugang and d.get("konto") == self._konto() else {}
        self._geheim_token()

    def _geheim_token(self):
        z = self.zugang or {}
        self.geheim = [x for x in (z.get("passwort"), z.get("email"), self.sitzung.get("access_token"), self.sitzung.get("refresh_token")) if x]

    def _alt_laden(self):
        d = json_lesen(os.path.join(self.daten, "maeher.json")) or {}
        if isinstance(d.get("maeher"), dict):
            self.maeher = {str(k): v for k, v in d["maeher"].items() if isinstance(v, dict)}
            self.abruf_ts = min(ganz(d.get("abruf_ts"), 0), int(time.time()))
        s = json_lesen(self.stand_pfad) or {}
        for k, v in (s.get("maeher") if isinstance(s.get("maeher"), dict) else {}).items():
            if k in self.maeher and isinstance(v, dict) and ganz(v.get("ts"), 0) >= ganz(self.maeher[k].get("ts"), 0):
                self.maeher[k].update({n: v[n] for n in ("ts", "seit", "cfg", "dat", "quelle", "online") if n in v})
        g = json_lesen(os.path.join(self.daten, "geraet.json")) or {}
        self.uuid = g.get("uuid") if isinstance(g.get("uuid"), str) and re.match(r"[0-9a-f-]{36}\Z", g["uuid"]) else ""
        if not self.uuid:
            self.uuid = str(uuid.uuid4())
            json_schreiben(os.path.join(self.daten, "geraet.json"), {"uuid": self.uuid})

    def uhr_pruefen(self):
        jetzt = int(time.time())
        for n in ("start_ts", "verbunden_seit", "getrennt_seit", "abruf_ts"):
            if getattr(self, n) > jetzt:
                setattr(self, n, jetzt)
                self.schmutzig = True
        for m in self.maeher.values():
            for n in ("ts", "seit"):
                if ganz(m.get(n), 0) > jetzt:
                    m[n] = jetzt
                    self.schmutzig = True
        self.abfrage_ts = {k: min(x, jetzt + 1) for k, x in self.abfrage_ts.items()}

    # ---- Abrufe ----

    def abruf_gesperrt(self, art):
        d = self.zaehler.tag()
        jetzt = int(time.time())
        if d["sperre_bis"] > jetzt:
            return "gesperrt", "Die Cloud hat wegen zu vieler Abrufe gesperrt, bis " + time.strftime("%d.%m. %H:%M", time.localtime(d["sperre_bis"]))
        d["fenster"] = [x for x in d["fenster"] if 0 <= jetzt - x < self.g["fenster_s"]]
        if len(d["fenster"]) >= self.g["abrufe_fenster"]:
            return "fenster", "Hoechstens %d Abrufe in %d Minuten" % (self.g["abrufe_fenster"], self.g["fenster_s"] // 60)
        if art == "anmeldungen" and d["anmeldungen"] >= self.g["anmeldungen_tag"]:
            return "tagesgrenze", "Tagesgrenze von %d Anmeldungen erreicht" % self.g["anmeldungen_tag"]
        if art == "abrufe" and d["abrufe"] >= self.cfg["grenze_abrufe"]:
            return "tagesgrenze", "Tagesgrenze von %d Abrufen erreicht" % self.cfg["grenze_abrufe"]
        return "", ""

    def http(self, methode, url, koerper=None, bearer=None, art="abrufe"):
        grund, text = self.abruf_gesperrt(art)
        if grund:
            raise CloudFehler(grund, text)
        self.zaehler.d["fenster"].append(int(time.time()))
        self.zaehler.plus(art)
        self.schmutzig = True
        kopf = {"Accept": "application/json", "User-Agent": ("loxberry-plugin-landroid/" + FASSUNG).rstrip("/")}
        inhalt = None
        if koerper is not None:
            kopf["Content-Type"] = "application/json"
            inhalt = json.dumps(koerper).encode("utf-8")
        if bearer:
            kopf["Authorization"] = "Bearer " + bearer
        anfrage = urllib.request.Request(url, data=inhalt, headers=kopf, method=methode)
        a = time.monotonic()
        try:
            self.wartet_auf_netz = True
            with urllib.request.urlopen(anfrage, timeout=HTTP_FRIST_S) as r:
                status, koepfe, roh = r.status, r.headers, r.read(4000000)
        except urllib.error.HTTPError as e:
            status, koepfe = e.code, e.headers
            try:
                roh = e.read(20000)
            except (OSError, http.client.HTTPException):
                roh = b""
        except (urllib.error.URLError, http.client.HTTPException, OSError, ValueError) as e:
            raise CloudFehler("cloud_nicht_erreichbar", "Die Cloud antwortet nicht (%s)" % type(getattr(e, "reason", e)).__name__)
        finally:
            self.wartet_auf_netz = False
        dauer = int((time.monotonic() - a) * 1000)
        host = urllib.parse.urlsplit(url).hostname or ""
        uhrabgleich.uhr_merken(self.daten, uhrabgleich.uhr_aus_koepfen(koepfe), dauer, host)
        if status == 429:
            wie = ganz(koepfe.get("Retry-After"), 0) if koepfe else 0
            wie = wie if 0 < wie <= 7 * 86400 else self.g["sperre_429_s"]
            self.zaehler.d["sperre_bis"] = int(time.time()) + wie
            json_schreiben(self.zaehler.pfad, self.zaehler.d)
            raise CloudFehler("gesperrt", self.abruf_gesperrt("")[1], 429)
        try:
            d = json.loads(roh.decode("utf-8")) if roh else None
        except (ValueError, UnicodeDecodeError):
            d = None
        return status, d

    def cloud(self):
        return self.s["clouds"][self.zugang["cloud"]]

    def token_holen(self):
        c = self.cloud()
        url = "https://%s/oauth/token" % c["anmeldung"]
        frisch = self.sitzung.get("refresh_token")
        if frisch:
            status, d = self.http("POST", url, {"grant_type": "refresh_token", "client_id": c["client_id"], "scope": "*", "refresh_token": frisch}, art="anmeldungen")
            if status in (400, 401):
                self.log("Das Erneuern der Anmeldung wurde abgewiesen (HTTP %d) - es wird neu angemeldet." % status)
                self.sitzung = {}
                json_schreiben(self.sitzung_pfad, {})
                frisch = None
        if not frisch:
            status, d = self.http("POST", url, {"grant_type": "password", "client_id": c["client_id"], "scope": "*",
                                                "username": self.zugang["email"], "password": self.zugang["passwort"]}, art="anmeldungen")
            if status in (400, 401):
                raise CloudFehler("anmeldung", "E-Mail oder Passwort stimmen nicht (HTTP %d)" % status, status)
        if status != 200:
            raise CloudFehler("cloud_abgewiesen" if status == 403 else "cloud_fehler", "Die Anmeldung antwortet mit HTTP %d" % status, status)
        if not isinstance(d, dict) or not isinstance(d.get("access_token"), str) or d["access_token"].count(".") < 2:
            raise CloudFehler("cloud_fehler", "Die Anmeldung lieferte keinen brauchbaren Schluessel")
        gilt = bereich(d.get("expires_in"), 3600, 60, 86400 * 30)
        self.sitzung = {"konto": self._konto(), "access_token": d["access_token"],
                        "refresh_token": d["refresh_token"] if isinstance(d.get("refresh_token"), str) else "",
                        "gueltig_bis": int(time.time()) + gilt, "dauer": gilt}
        json_schreiben(self.sitzung_pfad, self.sitzung)
        self._geheim_token()
        self.log("Anmeldung %s, gueltig %d min." % ("erneuert" if frisch else "erfolgt", gilt // 60))

    def token_faellig(self):
        if not self.sitzung.get("access_token") or self.anmelden_neu:
            return True
        rest = ganz(self.sitzung.get("gueltig_bis"), 0) - int(time.time())
        dauer = ganz(self.sitzung.get("dauer"), 3600)
        return rest < min(self.g["token_vorlauf_s"], dauer // 3) or rest > dauer + 300

    def api(self, methode, pfad):
        url = "https://%s/api/v2/%s" % (self.cloud()["api"], pfad)
        status, d = self.http(methode, url, bearer=self.sitzung["access_token"])
        if status == 401:
            self.anmelden_neu = True
            raise CloudFehler("cloud_fehler", "Die Cloud hat den Schluessel nicht angenommen (HTTP 401)", 401)
        if status < 200 or status > 299:
            raise CloudFehler("cloud_abgewiesen" if status == 403 else "cloud_fehler", "Die Cloud antwortet mit HTTP %d" % status, status)
        return d

    def modelle(self):
        pfad = os.path.join(self.daten, "modelle.json")
        d = json_lesen(pfad) or {}
        if isinstance(d.get("modelle"), dict) and 0 <= int(time.time()) - ganz(d.get("ts"), 0) < 30 * 86400 and d.get("cloud") == self.zugang["cloud"]:
            return d["modelle"]
        try:
            liste = self.api("GET", "products")
        except CloudFehler as e:
            self.log_neu("modelle", "Modellnamen nicht geladen: " + e.text)
            return d.get("modelle") if isinstance(d.get("modelle"), dict) else {}
        aus = {}
        for x in liste if isinstance(liste, list) else []:
            if isinstance(x, dict) and ganz(x.get("id")) is not None:
                aus[str(x["id"])] = (str(x.get("default_name") or "") + " " + str(x.get("code") or "")).strip()[:60]
        json_schreiben(pfad, {"ts": int(time.time()), "cloud": self.zugang["cloud"], "modelle": aus})
        return aus

    def liste_laden(self):
        d = self.api("GET", "product-items?status=1")
        if not isinstance(d, list):
            raise CloudFehler("cloud_fehler", "Die Maeherliste hat eine unbekannte Form")
        modelle = self.modelle() if d else {}
        neu = {}
        jetzt = int(time.time())
        for x in d:
            k = str(x.get("serial_number") or "").strip() if isinstance(x, dict) else ""
            if not k:
                continue
            alt = self.maeher.get(k, {})
            m = {"name": str(x.get("name") or "")[:60], "modell": modelle.get(str(x.get("product_id")), alt.get("modell", "")),
                 "protokoll": 1 if ganz(x.get("protocol"), 0) == 1 else 0, "online": 1 if x.get("online") else 0,
                 "uuid": str(x.get("uuid") or ""), "endpunkt": str(x.get("mqtt_endpoint") or ""),
                 "thema_ein": str(feld(x, "mqtt_topics", "command_in") or ""), "thema_aus": str(feld(x, "mqtt_topics", "command_out") or ""),
                 "benutzer": ganz(x.get("user_id"), 0), "firmware": str(x.get("firmware_version") or ""), "zeitzone": str(x.get("time_zone") or ""),
                 "messer_null": ganz(x.get("blade_work_time_reset"), 0) or 0, "zyklen_null": ganz(x.get("battery_charge_cycles_reset"), 0) or 0,
                 "ts": alt.get("ts", 0), "seit": alt.get("seit", 0), "quelle": alt.get("quelle", ""), "cfg": alt.get("cfg"), "dat": alt.get("dat")}
            ls = x.get("last_status")
            p = feld(ls, "payload")
            if isinstance(p, dict) and (p.get("cfg") or p.get("dat")):
                ts = zeit_lesen(feld(p, "dat", "tm")) or zeit_lesen(ls.get("timestamp"))
                ts = min(ts, jetzt)
                if ts > ganz(m["ts"], 0) or not m["dat"]:
                    self._uebernehmen(m, p, ts, "abruf")
            neu[k] = m
        self.maeher = neu
        self.abruf_ts = jetzt
        self.schmutzig = True
        self.anstoss = True
        json_schreiben(os.path.join(self.daten, "maeher.json"), {"abruf_ts": jetzt, "maeher": neu})
        fremd = [k for k in self.kennungen if k not in neu]
        if fremd:
            self.log_neu("fremd", "%d eingetragene Maeher stehen nicht (mehr) im Konto." % len(fremd), 86400)
        self.log_neu("liste", "Maeherliste geladen: %d Maeher, davon %d online." % (len(neu), sum(1 for m in neu.values() if m["online"])), 21600)

    # ---- Zustand ----

    @staticmethod
    def _kern(m):
        dat, cfg = m.get("dat") or {}, m.get("cfg") or {}
        return [dat.get("ls"), dat.get("le"), dat.get("lz"), dat.get("lk"), feld(dat, "bt", "c"), feld(dat, "rain", "s"), feld(dat, "cut", "z"),
                feld(cfg, "sc", "m"), feld(cfg, "sc", "enabled"), bool(feld(cfg, "sc", "paused")), feld(cfg, "sc", "p"), cfg.get("rd"), m.get("online")]

    def _uebernehmen(self, m, p, ts, quelle):
        vorher = self._kern(m)
        lage = [feld(m, "dat", "ls"), feld(m, "dat", "le"), feld(m, "dat", "bt", "c")]
        for n in ("cfg", "dat"):
            if isinstance(p.get(n), dict):
                m[n] = p[n]
        m["ts"] = ts
        m["quelle"] = quelle
        if lage[0] is not None and lage != [feld(m, "dat", "ls"), feld(m, "dat", "le"), feld(m, "dat", "bt", "c")]:
            m["seit"] = ts
        return self._kern(m) != vorher

    def meldung(self, thema, roh):
        k = self.themen.get(thema)
        if k is None or k not in self.maeher:
            return
        if len(roh) > MELDUNG_GRENZE:
            self.log_neu("gross", "Eine Meldung mit %d Byte wurde verworfen." % len(roh))
            return
        try:
            p = json.loads(roh.decode("utf-8"))
        except (ValueError, UnicodeDecodeError):
            p = None
        if not isinstance(p, dict) or not (isinstance(p.get("cfg"), dict) or isinstance(p.get("dat"), dict)):
            self.log_neu("form", "Eine Meldung ohne cfg und dat wurde verworfen.")
            return
        m = self.maeher[k]
        war = m.get("online")
        m["online"] = 1
        if self._uebernehmen(m, p, int(time.time()), "meldung") or war != 1:
            self.anstoss = True
        self.schmutzig = True
        self.fehl_mqtt = 0
        self.abbrueche = 0
        self.unbeantwortet[k] = 0
        nr = {ganz(x) for x in (p.get("id"), feld(p, "cfg", "id"), feld(p, "dat", "id"))}
        for o in self.offen:
            if o["kennung"] == k:
                o["nummern"] = [n for n in o["nummern"] if n not in nr]

    def stand_schreiben(self):
        z = self.zaehler.tag()
        json_schreiben(self.stand_pfad, {
            "fassung": FASSUNG, "ts": int(time.time()), "start": self.start_ts, "pid": os.getpid(),
            "phase": self.phase, "grund": self.grund, "grundtext": self.saeubern(self.grundtext),
            "weiter": int(time.time() + max(0.0, self.warte_bis - time.monotonic())) if self.warte_bis > time.monotonic() else 0,
            "cloud": (self.zugang or {}).get("cloud", ""), "verbunden": 1 if self.verbunden else 0, "verbunden_seit": self.verbunden_seit,
            "getrennt_seit": 0 if self.verbunden else self.getrennt_seit, "maeher_soll": len(self.kennungen),
            "abruf_ts": self.abruf_ts, "zaehler": {n: z[n] for n in ("tag", "abrufe", "anmeldungen", "verbindungen", "befehle", "abfragen", "sperre_bis")},
            "maeher": self.maeher,
        })
        self.schmutzig = False
        self.letzter_stand = time.monotonic()

    def php_anstossen(self):
        if self.kind is not None and self.kind.poll() is None:
            return
        self.kind = None
        if not self.anstoss or time.monotonic() - self.letzter_anstoss < ANSTOSS_ABSTAND_S:
            return
        if self.schmutzig:
            self.stand_schreiben()
        self.anstoss = False
        self.letzter_anstoss = time.monotonic()
        php = shutil.which("php")
        if not php or not os.path.isfile(self.takt_php):
            return
        try:
            self.kind = subprocess.Popen([php, self.takt_php, "--sofort"], stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, close_fds=True)
        except OSError:
            self.kind = None

    # ---- MQTT ----

    def ziele(self):
        return [k for k in self.kennungen if k in self.maeher and self.maeher[k]["thema_ein"] and self.maeher[k]["thema_aus"] and self.maeher[k]["endpunkt"]]

    def trennen(self):
        c, self.c = self.c, None
        self.lauf += 1
        war, self.verbunden, self.abonniert = self.verbunden, False, False
        if war:
            self.getrennt_seit = int(time.time())
            self.schmutzig = True
        if c is not None:
            try:
                c.disconnect()
            except Exception:  # noqa: BLE001
                pass
            try:
                c.loop_stop()
            except Exception:  # noqa: BLE001
                pass

    def verbinden(self, ziele):
        import paho.mqtt.client as paho
        self.trennen()
        lauf = self.lauf
        erster = self.maeher[ziele[0]]
        host, _, port = erster["endpunkt"].partition(":")
        if any(self.maeher[k]["endpunkt"] != erster["endpunkt"] for k in ziele):
            self.log_neu("endpunkt", "Die Maeher nennen verschiedene Gegenstellen; benutzt wird die des ersten.", 86400)
        kennung = "%s/USER/%s/loxberry/%s" % (self.cloud()["kennung"], erster["benutzer"], self.uuid)
        wahl = {"client_id": kennung, "clean_session": False, "transport": "websockets"}
        api = getattr(paho, "CallbackAPIVersion", None)
        vorn = [api.VERSION2] if api is not None else []
        try:
            c = paho.Client(*vorn, reconnect_on_failure=False, **wahl)
            selbst = False
        except TypeError:
            c = paho.Client(*vorn, **wahl)
            selbst = True

        def kein_neuaufbau(*_):
            raise OSError("Neuaufbau nur ueber den Dienst")
        t = [urllib.parse.quote(x) for x in self.sitzung["access_token"].replace("_", "/").replace("-", "+").split(".")]
        c.username_pw_set("bot?jwt=%s.%s&x-amz-customauthorizer-name=''&x-amz-customauthorizer-signature=%s" % (t[0], t[1], t[2]), None)
        c.tls_set_context(ssl.create_default_context())
        c.ws_set_options(path="/mqtt")

        def wert(rc):
            return rc.value if hasattr(rc, "value") else rc
        c.on_connect = lambda *a: self.post.put(("verbunden", lauf, wert(a[3])))
        c.on_disconnect = lambda *a: self.post.put(("getrennt", lauf, wert(a[3] if len(a) > 3 else a[2])))
        c.on_message = lambda _c, _u, n: self.post.put(("meldung", lauf, n.topic, bytes(n.payload)))
        c.on_publish = lambda *a: self.post.put(("quittung", lauf, a[2]))
        c.on_subscribe = lambda *a: self.post.put(("abo", lauf, [wert(x) for x in a[3]]))
        self.themen = {self.maeher[k]["thema_aus"]: k for k in ziele}
        self.c = c
        self.zaehler.plus("verbindungen")
        try:
            self.wartet_auf_netz = True
            c.connect(host, int(port) if port.isdigit() else 443, keepalive=30)
            self.wartet_auf_netz = False
            if selbst:
                c.reconnect = kein_neuaufbau
            c.loop_start()
        except Exception as e:  # noqa: BLE001
            self.trennen()
            self.mqtt_fehl("Die MQTT-Verbindung kam nicht zustande (%s)" % type(e).__name__)
        finally:
            self.wartet_auf_netz = False

    def mqtt_fehl(self, text):
        self.fehl_mqtt += 1
        self.abbrueche += 1
        if self.abbrueche >= self.g["abbrueche_ohne_meldung"]:
            self.abbrueche = 0
            wie = self.g["abbruch_pause_s"]
        else:
            wie = min(self.g["abstand_max_s"], self.g["abstand_min_s"] * 2 ** min(10, self.fehl_mqtt - 1))
            wie = int(wie * random.uniform(0.9, 1.1))
        self.mqtt_ab = time.monotonic() + wie
        self.schmutzig = True
        self.log("%s - naechster Versuch in %d s." % (text, wie))

    def ereignis(self, e):
        if e[1] != self.lauf:
            return
        if e[0] == "verbunden":
            if e[2] != 0:
                self.trennen()
                alt = ganz(self.sitzung.get("dauer"), 3600) - ganz(self.sitzung.get("gueltig_bis"), 0) + int(time.time())
                if e[2] in (4, 5, 134, 135) and (self.abgewiesen == 0 or alt >= 3600):
                    self.anmelden_neu = True
                self.abgewiesen += 1
                self.mqtt_fehl("Die MQTT-Gegenstelle hat abgewiesen (Code %s)" % e[2])
                return
            self.verbunden = True
            self.abgewiesen = 0
            self.verbunden_seit = int(time.time())
            self.schmutzig = True
            self.log("MQTT verbunden, %d Maeher abonniert." % len(self.themen))
            for t in self.themen:
                self.c.subscribe(t, 1)
        elif e[0] == "abo":
            if any(x >= 128 for x in e[2] if isinstance(x, int)):
                self.trennen()
                self.mqtt_fehl("Das Abonnement wurde abgelehnt")
            else:
                self.abonniert = True
                for k in self.themen.values():
                    if self.abfrage_ts.get(k, 0) < self.verbunden_seit:
                        self.abfragen(k)
        elif e[0] == "getrennt":
            self.trennen()
            self.mqtt_fehl("MQTT-Verbindung getrennt (Code %s)" % e[2])
        elif e[0] == "meldung":
            self.meldung(e[2], e[3])
        elif e[0] == "quittung":
            for o in self.offen:
                o["quittungen"].discard(e[2])

    def umschlag(self, k, inhalt):
        self.nummer = 1024 + (self.nummer - 1024 + 1) % (65535 - 1024 + 1)
        m = self.maeher[k]
        if m["protokoll"] == 1:
            d = {"id": self.nummer, "uuid": m["uuid"], "tm": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")}
        else:
            j = datetime.now()
            d = {"id": self.nummer, "sn": k, "tm": j.strftime("%H:%M:%S"), "dt": j.strftime("%d/%m/%Y")}
        d.update(inhalt)
        return self.nummer, json.dumps(d, separators=(",", ":"))

    def senden(self, k, inhalt):
        nr, text = self.umschlag(k, inhalt)
        r = self.c.publish(self.maeher[k]["thema_ein"], text, qos=1)
        if r.rc != 0:
            raise Abgelehnt("nicht_verbunden", "Die Nachricht ging nicht hinaus")
        return nr, r.mid

    def abfragen(self, k):
        if not self.verbunden or self.maeher[k].get("online") == 0:
            return
        if self.zaehler.stand("abfragen", k) >= self.g["abfragen_tag"]:
            self.log_neu("abfragen", "Tagesgrenze von %d Statusabfragen erreicht." % self.g["abfragen_tag"], 86400)
            return
        self.abfrage_ts[k] = time.time()
        self.unbeantwortet[k] = self.unbeantwortet.get(k, 0) + 1
        try:
            self.senden(k, {"cmd": 0})
            self.zaehler.plus("abfragen", k)
            self.schmutzig = True
        except Abgelehnt:
            pass

    def abfragen_faellig(self):
        n = self.cfg["abfrage_min"] * 60
        if not self.abonniert or n <= 0:
            return
        jetzt = time.time()
        for k in self.themen.values():
            m = self.maeher.get(k)
            if not m or m.get("online") == 0:
                continue
            letzt = max(ganz(m.get("ts"), 0) if m.get("quelle") == "meldung" else 0, self.abfrage_ts.get(k, 0))
            if jetzt - letzt >= n:
                self.abfragen(k)
                if self.unbeantwortet.get(k, 0) >= 3:
                    self.unbeantwortet[k] = 0
                    self.liste_ab = time.monotonic()

    # ---- Auftraege ----

    def antworten(self, nr, d):
        d["ts"] = int(time.time())
        json_schreiben(os.path.join(self.aus, nr + ".json"), d)

    def auftrag_annehmen(self, nr, a):
        k = str(a.get("kennung") or "")
        befehl = str(a.get("befehl") or "")
        wert = ganz(a.get("wert"), 0)
        probe = bool(a.get("probe"))
        if abs(time.time() - ganz(a.get("ts"), 0)) > self.g["auftrag_frist_s"]:
            raise Abgelehnt("abgelaufen", "Der Auftrag war aelter als %d s" % self.g["auftrag_frist_s"])
        if befehl == "abruf":
            grund, text = self.abruf_gesperrt("abrufe")
            if grund or not self.zugang:
                raise Abgelehnt(grund or "kein_zugang", text or "Es sind keine Zugangsdaten eingetragen")
            rest = int(self.warte_bis - time.monotonic())
            if rest > 0 and self.http_grund[0]:
                raise Abgelehnt(self.http_grund[0], "%s - naechster Versuch in %d min" % (self.http_grund[1], rest // 60 + 1))
            self.abruf_ts = 0
            self.liste_ab = 0.0
            return {"ok": 1, "text": "Die Maeherliste wird geladen"}
        if k not in self.maeher:
            raise Abgelehnt("unbekannter_maeher", "Der Maeher steht nicht im Konto")
        m = self.maeher[k]
        if befehl == "messer_cloud":
            if probe:
                return {"ok": 2, "text": "wuerde den Messerzaehler in der Cloud zuruecksetzen"}
            try:
                self.api("POST", "product-items/%s/counters/blade/reset" % urllib.parse.quote(k, safe=""))
            except (CloudFehler, KeyError) as e:
                raise Abgelehnt(getattr(e, "grund", "cloud_fehler"), getattr(e, "text", "Es besteht keine Anmeldung"))
            self.abruf_ts = 0
            self.liste_ab = 0.0
            return {"ok": 1, "bestaetigt": 1, "text": "Der Messerzaehler in der Cloud wurde zurueckgesetzt"}
        folge = nachrichten(befehl, wert, dict(m, _kante=ganz(a.get("kante"), 0)))
        zahl = "abfragen" if befehl == "aktualisieren" else "befehle"
        grenze = self.g["abfragen_tag"] if zahl == "abfragen" else self.cfg["grenze_befehle"]
        sperre = None
        if m.get("online") == 0:
            sperre = ("offline", "Der Maeher ist offline")
        elif not self.verbunden:
            sperre = ("nicht_verbunden", "Der Dienst ist gerade nicht mit der Cloud verbunden")
        elif self.zaehler.stand(zahl, k) + len(folge) > grenze:
            sperre = ("tagesgrenze", "Tagesgrenze von %d %s erreicht" % (grenze, "Statusabfragen" if zahl == "abfragen" else "Befehlen"))
        if probe:
            return {"ok": 2, "text": json.dumps(folge, separators=(",", ":")), "grund": sperre[0] if sperre else "", "sperre": sperre[1] if sperre else ""}
        if sperre:
            raise Abgelehnt(*sperre)
        o = {"nr": nr, "kennung": k, "nummern": [], "quittungen": set(), "bis": time.monotonic() + self.g["bestaetigung_s"]}
        for x in folge:
            n, mid = self.senden(k, x)
            o["nummern"].append(n)
            o["quittungen"].add(mid)
            self.zaehler.plus(zahl, k)
        self.schmutzig = True
        self.offen.append(o)
        return None

    def auftraege(self):
        try:
            namen = sorted(n for n in os.listdir(self.ein) if n.endswith(".json"))
        except OSError:
            return
        for n in namen:
            pfad = os.path.join(self.ein, n)
            nr = n[:-5]
            a = json_lesen(pfad)
            try:
                os.unlink(pfad)
            except OSError as e:
                self.log_neu("auftrag", "Ein Auftrag liess sich nicht entfernen (%s) und wurde nicht ausgefuehrt." % type(e).__name__)
                continue
            if not re.match(r"[0-9]{10,16}_[0-9a-f]{8,32}\Z", nr) or a is None:
                continue
            try:
                r = self.auftrag_annehmen(nr, a)
            except Abgelehnt as e:
                r = {"ok": 0, "grund": e.grund, "text": e.text}
            if r is not None:
                self.antworten(nr, r)

    def offene_pruefen(self):
        bleibt = []
        for o in self.offen:
            if not o["nummern"]:
                self.antworten(o["nr"], {"ok": 1, "bestaetigt": 1, "text": "vom Maeher bestaetigt"})
            elif time.monotonic() < o["bis"]:
                bleibt.append(o)
            elif o["quittungen"]:
                self.antworten(o["nr"], {"ok": 0, "grund": "keine_quittung", "text": "Die Cloud hat nicht quittiert - Ausgang unbekannt"})
            else:
                self.antworten(o["nr"], {"ok": 1, "bestaetigt": 0, "text": "von der Cloud angenommen, vom Maeher noch nicht bestaetigt"})
        self.offen = bleibt

    def aufraeumen(self):
        for o in (self.aus, self.ein):
            try:
                for n in os.listdir(o):
                    p = os.path.join(o, n)
                    if abs(time.time() - os.path.getmtime(p)) > 600:
                        os.unlink(p)
            except OSError:
                pass

    # ---- Ablauf ----

    def lage(self, phase, grund="", text=""):
        if (phase, grund, text) != (self.phase, self.grund, self.grundtext):
            if grund and grund != self.grund:
                self.log(text)
            wechsel = phase != self.phase or grund != self.grund
            self.phase, self.grund, self.grundtext = phase, grund, text
            self.schmutzig = True
            self.anstoss = self.anstoss or wechsel

    def http_fehl(self, e):
        self.fehl_http += 1
        wie = min(self.g["abstand_max_s"], self.g["abstand_min_s"] * 2 ** min(10, self.fehl_http - 1))
        jetzt = time.time()
        if e.grund == "anmeldung":
            wie = 6 * 3600
        elif e.grund == "gesperrt":
            wie = max(wie, self.zaehler.d["sperre_bis"] - jetzt + 1)
        elif e.grund == "fenster":
            aeltester = min(self.zaehler.d["fenster"] or [int(jetzt)])
            wie = max(5, self.g["fenster_s"] - (jetzt - aeltester) + 1)
            self.fehl_http -= 1
        elif e.grund == "tagesgrenze":
            wie = minuten_bis_mitternacht() * 60
        self.warte_bis = time.monotonic() + wie
        self.http_grund = (e.grund, e.text)
        if e.grund == "anmeldung":
            self.trennen()

    def ereignisse(self):
        while True:
            try:
                self.ereignis(self.post.get_nowait())
            except queue.Empty:
                break

    def schritt(self):
        jetzt = time.monotonic()
        if jetzt >= self.einst_ab:
            self.einst_ab = jetzt + 3
            self.einstellungen()
        self.uhr_pruefen()
        self.ereignisse()
        self.auftraege()
        self.offene_pruefen()
        if not self.zugang:
            self.trennen()
            self.lage("wartet", "kein_zugang", "Es sind keine Zugangsdaten eingetragen")
        else:
            if jetzt >= self.warte_bis:
                try:
                    self._http_schritt(jetzt)
                    self.fehl_http = 0
                    self.http_grund = ("", "")
                except CloudFehler as e:
                    self.http_fehl(e)
            self._mqtt_schritt(jetzt)
        self.abfragen_faellig()
        self.php_anstossen()
        if self.schmutzig or time.monotonic() - self.letzter_stand >= HERZSCHLAG_S:
            self.stand_schreiben()

    def _http_schritt(self, jetzt):
        if self.token_faellig():
            abgewiesen = self.anmelden_neu
            self.token_holen()
            self.anmelden_neu = False
            self.ereignisse()
            self.trennen()
            if not abgewiesen:
                self.mqtt_ab = min(self.mqtt_ab, jetzt)
        if self.liste_ab == 0.0 and self._liste_frisch():
            self.liste_ab = jetzt + max(60, self.cfg["abruf_min"] * 60 - (int(time.time()) - self.abruf_ts))
        elif jetzt >= self.liste_ab:
            try:
                self.liste_laden()
                self.liste_ab = time.monotonic() + self.cfg["abruf_min"] * 60
            except CloudFehler as e:
                if e.grund != "tagesgrenze" or not self.maeher:
                    raise
                self.liste_ab = time.monotonic() + minuten_bis_mitternacht() * 60
                self.log_neu("tagesgrenze", e.text + " - die Maeherliste ruht bis Mitternacht.", 43200)

    def _token_gilt(self):
        return bool(self.sitzung.get("access_token")) and not self.anmelden_neu and ganz(self.sitzung.get("gueltig_bis"), 0) > time.time()

    def _liste_frisch(self):
        return bool(self.maeher) and self._konto_passt() and 0 <= int(time.time()) - self.abruf_ts < self.cfg["abruf_min"] * 60 \
            and all(k in self.maeher for k in self.kennungen)

    def _mqtt_schritt(self, jetzt):
        ziele = self.ziele()
        if self.verbunden:
            self.lage("verbunden", *self.http_grund)
            for k in ziele if self.abonniert else []:
                if self.maeher[k]["thema_aus"] not in self.themen:
                    self.themen[self.maeher[k]["thema_aus"]] = k
                    self.c.subscribe(self.maeher[k]["thema_aus"], 1)
        elif self.http_grund[0] and not (self._token_gilt() and ziele):
            self.lage("warten", *self.http_grund)
        elif not self.maeher:
            self.lage("wartet", "leeres_konto", "Im Konto steht kein Maeher")
        elif not ziele:
            self.lage("wartet", "ohne_maeher", "Es ist noch kein Maeher eingetragen")
        else:
            if self.fehl_mqtt:
                self.lage("warten", "mqtt", "Die MQTT-Verbindung zur Cloud steht nicht")
            else:
                self.lage("verbinden")
            if self.c is None and jetzt >= self.mqtt_ab and self._token_gilt():
                self.verbinden(ziele)

    def laufen(self):
        self.log("Dienst gestartet, Fassung %s, Python %s, paho-mqtt %s." % (FASSUNG or "unbekannt", sys.version.split()[0], paho_fassung()))
        naechstes = 0.0
        while not self.ende:
            try:
                self.schritt()
            except Angehalten:
                break
            except Exception as e:  # noqa: BLE001
                tb = e.__traceback__
                while tb and tb.tb_next:
                    tb = tb.tb_next
                self.log_neu("abbruch", "Unerwarteter Fehler: %s in Zeile %s: %s" % (type(e).__name__, tb.tb_lineno if tb else "?", e))
                time.sleep(2)
            if time.monotonic() >= naechstes:
                naechstes = time.monotonic() + 300
                self.aufraeumen()
            time.sleep(TAKT_S)
        self.trennen()
        for o in self.offen:
            self.antworten(o["nr"], {"ok": 0, "grund": "dienst", "text": "Der Dienst wurde angehalten - Ausgang unbekannt"})
        self.phase, self.grund, self.grundtext = "angehalten", "", ""
        self.stand_schreiben()
        self.log("Dienst beendet.")


def paho_fassung():
    try:
        import paho.mqtt as p
        return str(p.__version__)
    except Exception:  # noqa: BLE001
        return "fehlt"


def wurzel_suchen():
    w = os.path.dirname(os.path.dirname(os.path.dirname(HIER)))
    ok = os.path.basename(os.path.dirname(HIER)) == "plugins" and all(os.path.isdir(os.path.join(w, x, "plugins")) for x in ("config", "data")) \
        and os.path.isfile(os.path.join(w, "config", "system", "general.json"))
    return (w, os.path.basename(HIER)) if ok else (None, None)


def fassung_lesen():
    w, ordner = wurzel_suchen()
    liste = (json_lesen(os.path.join(w, "data", "system", "plugindatabase.json")) or {}).get("plugins") if w else None
    for e in liste.values() if isinstance(liste, dict) else liste if isinstance(liste, list) else []:
        if isinstance(e, dict) and e.get("folder") == ordner and e.get("version"):
            return str(e["version"]).strip()
    try:
        with open(os.path.join(os.path.dirname(HIER), "plugin.cfg"), encoding="utf-8", errors="replace") as f:
            return next((z[8:].strip() for z in f if z.startswith("VERSION=")), "")
    except OSError:
        return ""


FASSUNG = fassung_lesen()


def pruefen():
    f = paho_fassung()
    ok = f != "fehlt" and bool((json_lesen(os.path.join(HIER, "schnittstelle.json")) or {}).get("clouds"))
    print("PRUEFUNG;OK=%d;PYTHON=%s;PAHO=%s;TLS=%s" % (ok, sys.version.split()[0], f, ssl.OPENSSL_VERSION.split(" ")[1]))
    return 0 if ok else 1


def main(argv):
    if len(argv) > 1:
        if argv[1] == "--pruefen":
            return pruefen()
        if argv[1] == "--fassung":
            print(FASSUNG)
            return 0
        print("Aufruf: landroid.py [--pruefen|--fassung]", file=sys.stderr)
        return 2
    w, ordner = wurzel_suchen()
    if w is None:
        print("FEHLER: Diese Datei liegt nicht in einer LoxBerry-Installation. Es wurde nichts gestartet.", file=sys.stderr)
        return 1
    if paho_fassung() == "fehlt":
        print("FEHLER: Das Paket python3-paho-mqtt fehlt. Abhilfe: sudo apt-get install python3-paho-mqtt", file=sys.stderr)
        return 1
    os.umask(0o027)
    d = Dienst(w, ordner)
    sperre = open(os.path.join(d.daten, "dienst.lock"), "a")
    if fcntl is not None:
        try:
            fcntl.flock(sperre, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            print("FEHLER: Der Dienst laeuft bereits.", file=sys.stderr)
            return 3

    def halt(*_):
        d.ende = True
        if d.wartet_auf_netz:
            d.wartet_auf_netz = False
            raise Angehalten()
    signal.signal(signal.SIGTERM, halt)
    signal.signal(signal.SIGINT, halt)
    d.laufen()
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
