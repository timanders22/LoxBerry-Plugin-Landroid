# LoxBerry-Plugin: Mähroboter (Worx)

Bindet **WORX-Landroid-Mähroboter** an Loxone an. Auswählbar sind auch Kress, Landxcape und Ferrex, deren Geräte
dieselbe Technik benutzen.

Der Mäher spricht nur mit der Cloud des Herstellers. Ein Dienst auf dem LoxBerry meldet sich dort mit dem Zugang der
Hersteller-App an, hält eine Verbindung offen und reicht jede Meldung des Mähers über MQTT oder HTTP an den Miniserver
weiter. Umgekehrt nimmt er Befehle entgegen: Starten, Anhalten, zur Ladestation, Partymodus, Regenverzögerung und
weitere.

Themen und Felder heißen wie im Plugin [Rasenmäher (Robonect)](https://github.com/timanders22/LoxBerry-Plugin-Robonect).
Die beiden Seiten „Robonect“ und „Robonect Steuerung“ aus dem
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) lassen sich deshalb
weiterverwenden; nur das Präfix `maeher` wird durch `landroid` ersetzt.

LoxBerry 3.x und 4, PHP 7.4 und 8.x, Python 3 mit `python3-paho-mqtt` (installiert der LoxBerry mit).

## Was geprüft ist und was nicht

> **Diese Fassung ist noch mit keinem echten Mäher und keinem echten Konto gemessen.**

Geprüft wurde gegen eine nachgebildete Cloud: Anmeldung, Ablauf und Erneuerung des Tokens, falsches Kennwort, Sperre
wegen zu vieler Anfragen, Verbindungsabbruch, Ausfall der Cloud, fremdes Zertifikat, mehrere Mäher, alle Befehle. Die
nachgebildete Cloud verhält sich so, wie es die unten genannten Projekte beschreiben. Ob die echte Cloud und ein
bestimmtes Modell sich genauso verhalten, zeigt erst der Betrieb. Nicht gemessen sind insbesondere:

- die Anmeldung an der echten Cloud und die Wirkung der Befehle am Mäher,
- die Installation auf einem echten LoxBerry; durchgespielt wurde sie in einer nachgebildeten Umgebung,
- welche Modelle welche Werte liefern (ältere Modelle mit Begrenzungsdraht, Vision-Modelle),
- die Bedeutung von Status 8: Die Quellen nennen dafür Verschiedenes,
- die Marken Kress, Landxcape und Ferrex.

Rückmeldungen, gern mit der Rohdatenanzeige aus dem Reiter *Test*, bitte als
[Issue](https://github.com/timanders22/LoxBerry-Plugin-Landroid/issues). Seriennummern, Zugangsdaten und Standort sind dort
schon unkenntlich gemacht.

## Neu in 0.9.1

Pflegefassung. Bedienung, Themen, Felder und Einstellungen bleiben, wie sie sind.

- **Fassung des Dienstes:** Der Dienst liest seine Nummer jetzt aus der Plugindatenbank des LoxBerry, statt sie selbst
  zu tragen. Protokoll, Reiter *Test* und die Kennung gegenüber der Cloud nennen damit immer die installierte Fassung.
- **Zurückgestellte Uhr:** Springt die Uhr des LoxBerry zurück, etwa nach einem Start ohne Netz, gelten gemerkte
  Zeitpunkte ab der nächsten Minute als „jetzt“. Bisher galten alte Werte des Mähers so lange als frisch, bis die
  frühere Uhrzeit wieder erreicht war, und der halbstündliche volle MQTT-Satz blieb so lange aus.
- **Gemeinsame Module:** Sprachausgabe 1.5.4, Sicherung 1.3.1 und Befehlsbrücke 1.0.7. Die Befehlsbrücke nimmt nach
  einer zurückgestellten Uhr weiter Befehle über MQTT an.

## Einrichten

1. Plugin installieren und den Reiter *Einstellungen* öffnen.
2. Marke, E-Mail und Passwort der Hersteller-App eintragen und speichern.
3. „Dienst starten“. Der Dienst holt die Liste der Mäher.
4. Den gefundenen Mäher mit „Übernehmen“ einrichten, bis zu neun Stück.
5. MQTT einschalten und den Schritten im Reiter *Einbindung in Loxone* folgen.

Ab Werk aus und einzeln einzuschalten: MQTT, Steuerbefehle, Befehle über MQTT, Schalten im Schaubild, Sprachansagen,
Meldungen an SignalBot, Mitzählen der Einsätze und das Zurücksetzen des Messerzählers in der Cloud.

## Funktionen

- **Werte:** Zustand, Akku, Fehler, Betriebsstunden, Messerlaufzeit, Regensensor, Regenverzögerung, Partymodus, Zone,
  Tastensperre, nächster Start, Akkutemperatur, Ladezyklen, Strecke und weitere
- **Steuerung** über das Schaubild, über MQTT oder per HTTP mit Aktionstoken
- **Schaubild** je Mäher mit Akku, Messer, Zustand und Reglern
- **Messerwechsel:** Restzeit bis zum Wechsel, Warnung, Quittieren
- **Meldungen** als Sprachansage, Push oder über das Plugin SignalBot: Störung, Mähen beendet, Messerwechsel fällig,
  Akku schwach, Regen, keine Meldung mehr
- **Importvorlagen** für Loxone Config, dazu eine nummerierte Baustein-Liste
- **Healthcheck** des LoxBerry, Selbstprüfung im Reiter *Test*
- **Einstellungen sichern und zurückspielen**, Oberfläche deutsch und englisch

## Grenzen der Cloud

Die Schnittstelle ist vom Hersteller nicht dokumentiert, und die Cloud sperrt Konten, die zu oft anfragen, für bis zu
24 Stunden. Der Dienst hält deshalb diese Grenzen ein und zeigt den Stand im Reiter *Einstellungen*:

| Grenze | Vorgabe | einstellbar |
|---|---|---|
| Abrufe der Mäherliste je Tag | 70 | 50 bis 180 |
| Abrufe in 10 Minuten | 5 | nein |
| Anmeldungen je Tag | 48 | nein |
| Befehle je Mäher und Tag | 50 | 1 bis 250 |
| Wertabfragen je Mäher und Tag | 150 | nein |
| Abstand der Mäherliste | 60 min | 10 bis 1440 min |
| Abstand der Wertabfrage | 15 min | 0 (aus) bis 240 min |

Antwortet die Cloud mit „zu viele Anfragen“ (HTTP 429), wartet der Dienst die genannte Zeit ab, ohne Angabe 24 Stunden,
auch über einen Neustart hinweg. Nach Verbindungsabbrüchen wächst der Abstand bis zum nächsten Versuch von 30 Sekunden
auf 30 Minuten; nach 15 Fehlschlägen ohne eine einzige Meldung dazwischen ruht er eine Stunde.

Ist die Tagesgrenze der Abrufe erreicht, ruht nur die Mäherliste bis Mitternacht. Anmeldung, Meldungen und Befehle laufen
weiter, denn sie zählen eigens.

Läuft auf demselben Konto noch ein anderes Programm (ioBroker, Home Assistant), zählen dessen Abrufe bei der Cloud mit.

## Andere Landroid-Plugins für den LoxBerry

Im LoxBerry-Wiki stehen zwei ältere Plugins, beide dort als eingestellt geführt: „Worx Landroid Mährobotor“ (Ordner
`landroid`) und „Worx Landroid Mährobotor NG“ (Ordner `landroid-ng`). Dieses Plugin ist eine eigene Entwicklung und
übernimmt von ihnen weder Code noch Einstellungen. Es heißt intern `worxlandroid` und lässt sich daneben installieren.
Laufen sollte aber nur eines, denn jedes meldet sich am Konto des Herstellers an und verbraucht dessen Abrufe. Die
MQTT-Themen der drei Plugins sind verschieden; eine bestehende Einbindung in Loxone läuft nicht ohne Anpassung weiter.

## Endpunkte

| Aufruf | Zweck |
|---|---|
| `/plugins/worxlandroid/mower.php` | Zeile `MOWER;OK=..;CODE=..;BATT=..;…;TS=..;ZAEHLER=..` |
| `/plugins/worxlandroid/mower.php?dev=2` | zweiter Mäher (1 bis 9) |
| `/plugins/worxlandroid/mower.php?json=1` | alle Werte als JSON; ohne Token ohne Namen und Klartexte |
| `/plugins/worxlandroid/mower.php?debug=1&token=…` | Klartext-Übersicht |
| `/plugins/worxlandroid/mower.php?selftest=1&token=…` | prüft das Token, löst nichts aus |
| `/plugins/worxlandroid/mower.php?cmd=…&token=…` | Befehl an den Mäher |
| `/plugins/worxlandroid/mower.php?cmd=…&probe=1&token=…` | Trockenlauf: sagt, was gesendet würde, und nennt mit `GRUND`, was gerade dagegen spricht |
| `/plugins/worxlandroid/mower.php?cmd=blade_reset&token=…` | Messerwechsel quittieren |

Jeder auslösende Aufruf verlangt das Aktionstoken aus dem Reiter *Einbindung in Loxone*. Befehle an den Mäher brauchen
dazu den Haken „Steuerbefehle an den Mäher zulassen“; `blade_reset`, `ptest` und das Anfordern der Werte gehen auch ohne
ihn. Die Antwort lautet `CMD;OK=1|0|2;BEFEHL=…[;BESTAETIGT=…][;UNVERAENDERT=1][;GRUND=…];INFO=…`.

### Befehle

| HTTP (`cmd=`) | MQTT (`landroid/befehl/…`) | Parameter `p` | Wirkung |
|---|---|---|---|
| `start` | `starten` | | Mähen starten |
| `stop` | `anhalten` | | anhalten |
| `home` | `heim` | | zur Ladestation |
| `auto` | `automatik` | | Zeitplan ein, Pause aufheben |
| `man` | `handbetrieb` | | Zeitplan aus |
| `eod` | `feierabend` | | heute nicht mehr mähen |
| `job` | `auftrag` | 30 bis 480 min, Schritt 30 | einmaliger Mähauftrag |
| `kante` | `kante` | | Kante schneiden |
| `party` | `party` | 0 oder 1 | Partymodus |
| `pause` | `pause` | 1 bis 1440 min | Zeitplan für diese Zeit aussetzen |
| `regenverz` | `regenverzoegerung` | 0 bis 720 min, Schritt 30 | Regenverzögerung einstellen |
| `zone` | `zone` | 1 bis 4 | Startzone |
| `sperre` | `tastensperre` | 0 oder 1 | Tastensperre |
| `mehrzeit` | `mehrzeit` | -100 bis 100 % | Mähzeit verlängern oder verkürzen |
| `drehmoment` | – | -50 bis 50 % | Radmoment |
| `sicherheim` | – | | mit stehenden Messern zur Ladestation |
| `neustart` | – | | Mäher neu starten |
| `aktualisieren` | `aktualisieren` | | Werte sofort anfordern |
| `blade_reset` | `messer_gewechselt` | | Messerwechsel quittieren |

Weitere Mäher: `dev=2` bei HTTP, `landroid/befehl/2/…` bei MQTT. Kann ein Modell einen Befehl nicht, sagt die Antwort
das; es geht dann nichts hinaus. `GRUND` nennt unter anderem `steuern_aus`, `nicht_verbunden`, `offline`,
`tagesgrenze` und `nicht_unterstuetzt`. `BESTAETIGT=1` heißt, der Mäher hat den Befehl quittiert; bei `BESTAETIGT=0` hat
ihn die Cloud angenommen, eine Quittung des Mähers kam bis dahin nicht.

## Zustände

`code` benutzt die Zahlen des Robonect-Plugins, damit vorhandene Bausteine weiter passen. `lcode` trägt zusätzlich die
Zahl des Landroid. Die Zuordnung steht auch im Reiter *Test*.

| Landroid (`lcode`) | Bedeutung | `code` |
|---|---|---|
| 0 | bereit | 1 (parkt) |
| 1 | in der Ladestation | 1 (parkt) |
| 2 | Startvorgang | 5 (sucht) |
| 3 | verlässt die Ladestation | 5 (sucht) |
| 4 | folgt dem Begrenzungsdraht | 3 (sucht die Ladestation) |
| 5 | sucht die Ladestation | 3 (sucht die Ladestation) |
| 6 | sucht den Begrenzungsdraht | 3 (sucht die Ladestation) |
| 7 | mäht | 2 (mäht) |
| 8 | angehoben | 7 (Fehler) |
| 9 | festgefahren | 7 (Fehler) |
| 10 | Messer blockiert | 7 (Fehler) |
| 11 | Prüfbetrieb | 18 (wartet) |
| 12 | fährt | 5 (sucht) |
| 13 | hat den digitalen Zaun verlassen | 7 (Fehler) |
| 30 | fährt zur Ladestation | 3 (sucht die Ladestation) |
| 31 | lernt die Zonen an | 18 (wartet) |
| 32 | schneidet die Kante | 2 (mäht) |
| 33 | sucht den Startpunkt der Zone | 5 (sucht) |
| 34 | Pause | 1 (parkt) |
| 100 | erstellt die Karte | 18 (wartet) |
| 101 | verarbeitet die Karte | 18 (wartet) |
| 102 | Firmware wird aktualisiert | 18 (wartet) |
| 103 | fährt zur Zone | 5 (sucht) |
| 104 | fährt zur Ladestation | 3 (sucht die Ladestation) |
| 105 | bereit zum Anlernen | 18 (wartet) |
| 106 | lädt die Karte herunter | 18 (wartet) |
| 107 | lädt die Karte hoch | 18 (wartet) |
| 108 | Anlernen angehalten | 18 (wartet) |
| 109 | lernt an | 18 (wartet) |
| 110 | überquert eine Grenze | 5 (sucht) |
| 111 | erkundet den Rasen | 5 (sucht) |
| 112 | fährt zum Wiederherstellungspunkt | 5 (sucht) |
| 113 | wartet auf die Position | 18 (wartet) |
| 114 | lernt an | 18 (wartet) |
| 115 | lernt an | 18 (wartet) |

Während der Mäher in der Ladestation steht und lädt, ist `code` 4 (lädt). Meldet er einen Fehler, ist `code` 7, bei
Problemen mit dem Begrenzungsdraht (Fehler 3, 13 und 20) 8. Die Regenverzögerung (Fehler 5) gilt nicht als Störung:
`fehler` bleibt 0, `regen` und `regenrest` zeigen sie an. Meldet der Mäher eine Störung ohne Nummer (angehoben,
eingeklemmt), ist `fehler` 1 und `lfehler` 0; der Klartext steht in `text`.

## Werte

Jedes Thema steht unter dem eingestellten Präfix, ab Werk `landroid/`. Weitere Mäher folgen unter `landroid/2/`,
`landroid/3/` und so fort. Was ein Mäher nicht meldet, trägt den angegebenen Fehlwert; der virtuelle Eingang muss ihn
zulassen. Die Importvorlage setzt die Grenzen passend.

| MQTT-Thema | Bedeutung | Bereich | auch im Robonect-Plugin |
|---|---|---|---|
| `ok` | Mäher meldet sich (1/0) | 0 … 1 | ja |
| `code` | Status des Mähers (1 parkt, 2 mäht, 3 sucht Station, 4 lädt, 5 sucht, 7 Fehler, 8 Schleifensignal verloren, 16 aus, 18 wartet; -1 = nicht bekannt) | -1 … 99 | ja |
| `status` | Zustand als Klartext (nur über MQTT), nicht zurückbehalten — meldet sich der Mäher nicht, steht hier, warum | Text | ja |
| `maeherstatus` | Zustand als Klartext, wie der Mäher ihn meldet (nur über MQTT), zurückbehalten — geht nur hinaus, wenn sich der Mäher meldet | Text | ja |
| `modus` | Betriebsart (0 Automatik, 1 Handbetrieb, 2 Pause oder Party, 4 Auftrag; -1 = nicht bekannt) | -1 … 99 | ja |
| `batterie` | Akku (-1 = nicht bekannt) | -1 … 100 % | ja |
| `maeht` | Mäht gerade (-1 = nicht bekannt) | -1 … 1 | ja |
| `laedt` | Lädt gerade (-1 = nicht bekannt) | -1 … 1 | ja |
| `fehler` | Fehlercode (Landroid), 0 = kein Fehler (1 auch bei einem Fehler ohne Nummer; -1 = nicht bekannt) | -1 … 10000 | ja |
| `stunden` | Betriebsstunden (-1 = nicht bekannt) | -1 … 100000 h | ja |
| `dauer` | Dauer des aktuellen Zustands (-1 = nicht bekannt, nach der Einrichtung bis zum ersten Wechsel) | -1 … 10000 min | ja |
| `messer_rest` | Restzeit bis zum Messerwechsel (-1 = nicht bekannt) | -1 … 10000 h | ja |
| `messer_warn` | Messerwechsel fällig (-1 = nicht bekannt) | -1 … 1 | ja |
| `temperatur` | Temperatur im Gehäuse (meldet der Landroid nicht, immer -999; Akkutemperatur siehe AKKUTEMP) | -999 … 80 °C | ja |
| `feuchte` | Luftfeuchte im Gehäuse (meldet der Landroid nicht, immer -1) | -1 … 100 % | ja |
| `wlan` | WLAN-Signal (-999 = nicht bekannt) | -999 … 0 dBm | ja |
| `timer` | Zeitplan aktiv (-1 = nicht bekannt) | -1 … 1 | ja |
| `regen` | Regensensor nass (-1 = nicht bekannt) | -1 … 1 | nein |
| `regenrest` | Rest der Regenverzögerung (-1 = nicht bekannt) | -1 … 1440 min | nein |
| `regenverz` | Eingestellte Regenverzögerung (-1 = nicht bekannt) | -1 … 1440 min | nein |
| `party` | Partymodus; bei Vision-Modellen auch Zeitplan aus (-1 = nicht bekannt) | -1 … 1 | nein |
| `partyrest` | Rest der Pause (-1 = nicht bekannt) | -1 … 10000 min | nein |
| `zone` | Zone (1 bis 4, 0 = keine Zonen eingerichtet, -1 = nicht bekannt) | -1 … 1000 | nein |
| `sperre` | Tastensperre aktiv (-1 = nicht bekannt) | -1 … 1 | nein |
| `mehrzeit` | Mehrzeit (-999 = nicht bekannt) | -999 … 100 % | nein |
| `naechster` | Nächster Start in (Minuten bis zum nächsten Start, -1 = keiner geplant oder Zeitplan aus) | -1 … 10080 min | nein |
| `akkutemp` | Akkutemperatur (-999 = nicht bekannt) | -999 … 100 °C | nein |
| `akkuvolt` | Akkuspannung (-1 = nicht bekannt) | -1 … 100 V | nein |
| `akkuzyk` | Ladezyklen (-1 = nicht bekannt) | -1 … 100000 | nein |
| `messerh` | Messerlaufzeit seit dem Wechsel (-1 = nicht bekannt) | -1 … 100000 h | nein |
| `strecke` | Gefahrene Strecke (-1 = nicht bekannt) | -1 … 100000 km | nein |
| `neigung` | Neigung (-999 = nicht bekannt) | -999 … 180 ° | nein |
| `roll` | Seitenneigung (-999 = nicht bekannt) | -999 … 180 ° | nein |
| `lcode` | Statuscode des Landroid (-1 = nicht bekannt) | -1 … 1000 | nein |
| `lfehler` | Fehlercode des Landroid (-1 = nicht bekannt) | -1 … 1000 | nein |
| `alter` | Alter der letzten Meldung (-1 = nicht bekannt) | -1 … 100000 min | nein |
| `online` | Laut Cloud online (-1 = nicht bekannt) | -1 … 1 | nein |
| `ann` | Meldefenster aktiv | 0 … 1 | ja |
| `audio` | Ansage freigegeben | 0 … 1 | ja |
| `push` | Push freigegeben | 0 … 1 | ja |
| `ptest` | Test-Push ausgelöst | 0 … 1 | ja |
| `ts` | Zeitstempel des letzten Laufs (Unix-Sekunden, nur zur Anzeige) | 0 … 2000000000 s | ja |
| `zaehler` | Laufzähler (0 bis 999, für die Ausfallerkennung) | 0 … 999 | ja |
| `fehleralter` | Alter des letzten Fehlers (-1 = keiner vermerkt) | -1 … 100000 h | ja |
| `einsheute` | Einsätze heute (-1 = Zählung aus) | -1 … 99 | ja |
| `minheute` | Mähdauer heute (-1 = Zählung aus) | -1 … 10000 min | ja |
| `einswoche` | Einsätze diese Woche (-1 = Zählung aus) | -1 … 999 | ja |
| `minwoche` | Mähdauer diese Woche (-1 = Zählung aus) | -1 … 100000 min | ja |
| `status/ts` | Zeitstempel des letzten Cron-Laufs, Unix-Sekunden | 0 … 2000000000 s | ja |
| `status/zaehler` | Laufzähler, läuft 0…999 um | 0 … 999 | ja |
| `status/ok` | 1 = der letzte Lauf hat von mindestens einem Mäher Werte bekommen | 0 … 1 | ja |
| `status/befehle` | Befehlsdienst: 1 läuft, 0 aus (Haken), -1 gestört; sendet der Befehlsdienst jede Minute, nie zurückbehalten | -1 … 1 | ja |
| `status/cloud` | 1 = der Dienst ist mit der Cloud verbunden, 0 = nicht | 0 … 1 | nein |
| `status/abrufe` | Abrufe der Web-Schnittstelle heute, gezählt gegen die Tagesgrenze | 0 … 1000 | nein |

Ein virtueller Eingang behält seinen letzten Wert, auch wenn nichts mehr kommt. `status/zaehler` zählt deshalb jede
Minute weiter: Steht er, arbeitet das Plugin nicht mehr. `ok` sagt, ob sich der Mäher über die Cloud meldet,
`status/cloud`, ob der Dienst verbunden ist.

## Sicherheit

- E-Mail und Passwort liegen in einer eigenen Datei mit den Rechten 0600, ebenso die laufende Anmeldung. Sie stehen nie
  auf einer Kommandozeile und nie in der Loxone-Projektdatei.
- Das Protokoll macht Passwort, E-Mail und Seriennummern unkenntlich.
- Die Verbindung prüft das Zertifikat der Cloud; ein fremdes wird abgewiesen.
- „Einstellungen sichern“ schreibt eine Datei **einschließlich Zugangsdaten und Aktionstoken**. Sie gehört behandelt
  wie ein Passwort.
- Bei der Deinstallation werden Sicherungen, Anmeldung und zurückbehaltene MQTT-Themen entfernt.

## Quellen der Schnittstelle

Endpunkte, Themen, Nachrichten, Codes und Grenzen stammen aus diesen offenen Projekten, gelesen am 28.12.2026:

| Projekt | Stand | Lizenz |
|---|---|---|
| [MTrab/pyworxcloud](https://github.com/MTrab/pyworxcloud) | `da93d02b91cabd11dffec80dd7a98429e60d1bd0` | GPL-3.0 |
| [MTrab/landroid_cloud](https://github.com/MTrab/landroid_cloud) | `988d67027bf974fd5e12dcd76dc8683dbf93021d` | GPL-3.0 |
| [iobroker-community-adapters/ioBroker.worx](https://github.com/iobroker-community-adapters/ioBroker.worx) | `593410aba218bfcd065d5db788abeb6bfc92cae3` | MIT |

Übernommen sind Tatsachen über die Schnittstelle (Adressen, Feldnamen, Zahlen und ihre Bedeutung), kein Programmcode.
Dank an die Autoren, die das zusammengetragen haben.

WORX und Landroid sind Marken ihrer Inhaber. Dieses Plugin steht in keiner Verbindung zum Hersteller.

## Lizenz

MIT, siehe [LICENSE](LICENSE).
