#!/bin/bash

# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

PFOLDER="${3:-worxlandroid}"
BASE="${5:-$LBHOMEDIR}"
case "$PFOLDER" in
    ''|.|..|*/*) echo "<FAIL> Unbrauchbarer Ordnername '$PFOLDER' - nichts angefasst."; exit 2 ;;
esac
if [ -z "$BASE" ] || [ ! -d "$BASE/config/plugins" ] || [ ! -d "$BASE/data/plugins" ] \
   || [ ! -f "$BASE/config/system/general.json" ]; then
    echo "<FAIL> Kein LoxBerry-Wurzelverzeichnis erkannt ('$BASE') - nichts gesichert, die Aktualisierung wird abgebrochen."
    exit 2
fi
PBIN="$BASE/bin/plugins/$PFOLDER"
PDATA="$BASE/data/plugins/$PFOLDER"
CFGDIR="$BASE/config/plugins/$PFOLDER"
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
LIEF="$BASE/config/plugins/$PFOLDER.backup.lief"

date +%s > "$MARKE" 2>/dev/null
case "$(cat "$MARKE" 2>/dev/null)" in
    ''|*[!0-9]*)
        rm -f "$MARKE" 2>/dev/null
        echo "<FAIL> Die Marke $MARKE liess sich nicht anlegen - die Aktualisierung wird abgebrochen,"
        echo "<FAIL> die bisherige Fassung bleibt unveraendert installiert."
        exit 2
        ;;
    *) echo "<INFO> Dienststart und Minutentakt bis zum Ende der Installation ausgesetzt." ;;
esac

LD_WARN=0
ZS_FEHL=""
zs_hinlegen() {
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if { : > "$zs_neu"; } 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}
zs_schluss() {
    [ -n "$ZS_FEHL" ] || return 0
    echo "<FAIL> Nicht gesichert:$ZS_FEHL - die Aktualisierung wird abgebrochen, damit die Originale erhalten bleiben."
    echo "<FAIL> Die bisherige Fassung bleibt installiert. Bitte Platz und Rechte unter config/plugins und data/plugins pruefen."
    rm -f "$MARKE" 2>/dev/null
    [ -f "$LIEF" ] && : > "$PDATA/soll_laufen"
    exit 2
}

if [ -f "$PBIN/befehlsbruecke.sh" ]; then
    echo "<INFO> Befehlsbruecke: $(timeout 40 bash "$PBIN/befehlsbruecke.sh" stop 2>&1 | head -n 1)"
fi

rm -f "$LIEF"
if [ -f "$PDATA/soll_laufen" ] || [ -f "$PDATA/wartet_auf_zugang" ]; then
    if : 2>/dev/null > "$LIEF" && [ -f "$LIEF" ]; then
        echo "<INFO> Der Dienst lief - er wird nach der Aktualisierung wieder gestartet."
    else
        LD_WARN=1
        echo "<WARNING> Der Dienst lief, aber der Merker $LIEF liess sich nicht anlegen."
        echo "<WARNING> Nach der Aktualisierung bitte im Reiter Einstellungen von Hand starten."
    fi
fi
if [ -f "$PBIN/dienst.sh" ]; then
    GESCHEITERT=$(cat "$PDATA/start_gescheitert" 2>/dev/null)
    STOP_AUS=$(UPGD_LAEUFT=1 bash "$PBIN/dienst.sh" stop 2>&1)
    STOP_RC=$?
    [ -n "$GESCHEITERT" ] && echo "$GESCHEITERT" 2>/dev/null > "$PDATA/start_gescheitert"
    STOP_LETZTE=$(printf '%s\n' "$STOP_AUS" | tail -n 1)
    if [ "$STOP_RC" = 0 ] && [ "$STOP_LETZTE" = "angehalten" ]; then
        echo "<INFO> Laufender Dienst angehalten."
    elif [ "$STOP_RC" = 0 ] && [ "$STOP_LETZTE" = "laeuft nicht" ]; then
        echo "<INFO> Der Dienst lief nicht - es war nichts anzuhalten."
    else
        LD_WARN=1
        echo "<WARNING> Der Dienst liess sich nicht anhalten (Rueckgabewert $STOP_RC):"
        printf '%s\n' "$STOP_AUS" | head -n 3 | sed 's/^/<WARNING>   /'
    fi
fi

ld_inhalt() {
    [ -f "$1" ] || return 1
    command -v php >/dev/null 2>&1 || return 2
    php -r '
        $roh = @file_get_contents($argv[1]);
        if ($roh === false) { exit(3); }
        $t = trim($roh);
        if ($t === "" || $t === "{}") { exit(1); }
        $d = json_decode($t, true);
        if (!is_array($d) || count($d) === 0) { exit(3); }
        $k = $argv[2] === "zugang" ? "passwort" : "aktionstoken";
        exit(isset($d[$k]) && is_string($d[$k]) && trim($d[$k]) !== "" ? 0 : 3);
    ' -- "$1" "$2" 2>/dev/null
    ld_ir=$?
    case "$ld_ir" in 0|1|3) return "$ld_ir" ;; esac
    return 2
}
for f in landroid.json zugang.json; do
    CF="$CFGDIR/$f"
    case "$f" in
        zugang.json) ART=zugang; WORT=Passwort; BK="$BASE/config/plugins/$PFOLDER.backup.zugang.json" ;;
        *) ART=konf; WORT=Aktionstoken; BK="$BASE/config/plugins/$PFOLDER.backup.json" ;;
    esac
    [ -e "$CF" ] || continue
    ld_inhalt "$CF" "$ART"; CF_RC=$?
    if [ "$CF_RC" = 1 ]; then
        [ -e "$BK" ] && echo "<INFO> $f ist leer - die vorhandene Sicherung bleibt unveraendert."
        continue
    fi
    if [ "$CF_RC" = 3 ]; then
        LD_WARN=1
        echo "<WARNING> $f ist unlesbar oder traegt kein $WORT."
        if [ -e "$BK" ]; then
            echo "<WARNING> Die vorhandene Sicherung bleibt unveraendert: $BK"
        else
            echo "<WARNING> Es gibt keine Sicherung; $f wird NICHT gesichert."
        fi
        continue
    fi
    if [ "$CF_RC" = 2 ] && [ -e "$BK" ]; then
        LD_WARN=1
        echo "<WARNING> $f liess sich nicht pruefen (fehlt php?). Die vorhandene Sicherung bleibt unveraendert: $BK"
        continue
    fi
    if zs_hinlegen "$CF" "$BK"; then
        echo "<INFO> $f gesichert."
    else
        LD_WARN=1
        echo "<WARNING> $f liess sich NICHT sichern; eine vorhandene Sicherung bleibt unveraendert."
        ZS_FEHL="$ZS_FEHL $f"
    fi
done
zs_schluss
if [ "$LD_WARN" = 0 ]; then
    echo "<OK> Einstellungen gesichert, Dienst angehalten."
else
    echo "<WARNING> Vorbereitung mit Warnungen abgeschlossen - siehe die Zeilen oben."
fi

UPGD_OHNE="auftraege antworten befehle"
upgd_bei_fehler() {
    [ -f "$LIEF" ] || return 0
    if : 2>/dev/null > "$PDATA/soll_laufen"; then
        echo "<INFO> Der Dienst lief vorher - der Merker soll_laufen ist wieder angelegt, der Waechter startet ihn."
        return 0
    fi
    echo "<WARNING> Der Merker soll_laufen liess sich nicht wieder anlegen - den Dienst bitte im Reiter Einstellungen starten."
    return 1
}
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
