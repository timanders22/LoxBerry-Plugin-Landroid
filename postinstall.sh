#!/bin/bash

# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): vor allem anderen den Datenordner
# [upgrade_daten] aus der Sicherung von preupgrade.sh zurueckspielen, ohne eine Datei der neuen Installation zu
# [upgrade_daten] ueberschreiben. Ohne Sicherung (Neuinstallation) geschieht still nichts.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_zurueck "$3" "$5" "$(dirname "$0")" || :
else
    echo "<WARNING> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - der Datenordner wurde nicht zurueckgespielt."
fi

PFOLDER="${3:-worxlandroid}"
BASE="${5:-$LBHOMEDIR}"
case "$PFOLDER" in
    ''|.|..|*/*) echo "<FAIL> Unbrauchbarer Ordnername '$PFOLDER' - nichts angefasst."; exit 1 ;;
esac
if [ -z "$BASE" ] || [ ! -d "$BASE/config/plugins" ] || [ ! -d "$BASE/data/plugins" ] \
   || [ ! -f "$BASE/config/system/general.json" ]; then
    echo "<WARNING> Kein LoxBerry-Wurzelverzeichnis erkannt ('$BASE') - nichts angelegt oder zurueckgespielt."
    exit 1
fi
PBIN="$BASE/bin/plugins/$PFOLDER"
PDATA="$BASE/data/plugins/$PFOLDER"
PLOG="$BASE/log/plugins/$PFOLDER"
PCONFIG="$BASE/config/plugins/$PFOLDER"
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
LIEF="$BASE/config/plugins/$PFOLDER.backup.lief"
AKT=0
[ -f "$MARKE" ] && AKT=1
ld_marke_weg() {
    ld_rc=$?
    rm -f "$MARKE" 2>/dev/null
    return "$ld_rc"
}
trap ld_marke_weg EXIT

mkdir -p "$PDATA" "$PLOG" "$PCONFIG" "$PDATA/auftraege" "$PDATA/antworten" || {
    echo "<FAIL> Ordner konnten nicht angelegt werden."
    exit 1
}
chmod 755 "$PDATA" "$PLOG" "$PCONFIG" 2>/dev/null
chmod 700 "$PDATA/auftraege" "$PDATA/antworten" 2>/dev/null
for f in landroid.json zugang.json; do
    [ -f "$PCONFIG/$f" ] || ( umask 077 && echo '{}' > "$PCONFIG/$f" )
    chmod 600 "$PCONFIG/$f" 2>/dev/null
done
chmod 755 "$PBIN/landroid.py" "$PBIN/uhrabgleich.py" "$PBIN/dienst.sh" "$PBIN/befehlsbruecke.sh" "$PBIN/healthcheck" 2>/dev/null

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
BEISEITE=""
for f in landroid.json zugang.json; do
    CF="$PCONFIG/$f"
    case "$f" in
        zugang.json) ART=zugang; WORT=Passwort; BK="$BASE/config/plugins/$PFOLDER.backup.zugang.json" ;;
        *) ART=konf; WORT=Aktionstoken; BK="$BASE/config/plugins/$PFOLDER.backup.json" ;;
    esac
    [ -f "$BK" ] || continue
    ld_inhalt "$CF" "$ART"; CF_RC=$?
    [ "$CF_RC" = 0 ] && continue
    if [ "$AKT" = 0 ]; then
        if mv -f "$BK" "$BK.alt" 2>/dev/null; then
            chmod 600 "$BK.alt" 2>/dev/null
            BEISEITE="$BEISEITE $BK.alt"
        else
            echo "<WARNING> $BK liess sich nicht beiseitelegen und wurde NICHT eingespielt."
        fi
        continue
    fi
    if [ "$CF_RC" = 2 ]; then
        if [ ! -s "$CF" ] || [ "$(tr -d ' \t\r\n' < "$CF" 2>/dev/null)" = "{}" ]; then
            cp -p "$BK" "$CF" 2>/dev/null
            echo "<WARNING> php fehlt - $f wurde UNGEPRUEFT aus der Sicherung kopiert."
        else
            echo "<WARNING> php fehlt - ob $f oder die Sicherung brauchbar ist, liess sich nicht pruefen."
            echo "<WARNING> Nichts eingespielt; die Sicherung liegt unter $BK."
        fi
        continue
    fi
    ld_inhalt "$BK" "$ART"
    if [ "$?" != 0 ]; then
        echo "<WARNING> Die Sicherung $BK traegt selbst keinen Inhalt (kein gueltiges JSON mit $WORT)."
        echo "<WARNING> $f wurde deshalb NICHT daraus zurueckgespielt."
        continue
    fi
    if [ "$CF_RC" = 3 ] && [ ! -e "$CF.kaputt" ]; then
        ( umask 077 && cp "$CF" "$CF.kaputt" ) 2>/dev/null && chmod 600 "$CF.kaputt" 2>/dev/null
    fi
    NEU="$CF.neu.$$"
    if ( umask 077; cp -p "$BK" "$NEU" ) 2>/dev/null && cmp -s "$BK" "$NEU" && mv -f "$NEU" "$CF" 2>/dev/null; then
        echo "<INFO> $f zurueckgespielt."
    else
        rm -f "$NEU" 2>/dev/null
        echo "<WARNING> $f liess sich NICHT aus der Sicherung zurueckspielen. Sie liegt unveraendert unter $BK."
    fi
done
if [ -n "$BEISEITE" ]; then
    echo "<WARNING> Einstellungen einer frueheren Installation wurden nicht uebernommen (keine Aktualisierung), sondern beiseitegelegt:$BEISEITE"
fi
for f in "$PCONFIG/landroid.json" "$PCONFIG/zugang.json" "$BASE/config/plugins/$PFOLDER.backup.json" "$BASE/config/plugins/$PFOLDER.backup.zugang.json"; do
    [ -f "$f" ] && chmod 600 "$f" 2>/dev/null
done

if ! command -v python3 >/dev/null 2>&1; then
    echo "<WARNING> python3 fehlt - der Dienst kann nicht starten."
elif ! python3 -c 'import paho.mqtt.client' >/dev/null 2>&1; then
    echo "<WARNING> Das Paket python3-paho-mqtt fehlt - der Dienst kann nicht starten. Es steht in dpkg/apt;"
    echo "<WARNING> war die Paketquelle nicht erreichbar, hilft: sudo apt-get update && sudo apt-get install python3-paho-mqtt"
fi

for f in landroid-ng landroid; do
    [ -d "$BASE/bin/plugins/$f" ] || [ -d "$BASE/webfrontend/htmlauth/plugins/$f" ] || continue
    echo "<INFO> Auf diesem LoxBerry liegt auch das Plugin '$f'. Beide melden sich am selben Hersteller-Konto an;"
    echo "<INFO> bitte nur eines davon laufen lassen, sonst sperrt der Hersteller das Konto womoeglich fuer 24 Stunden."
done

DIENST_LIEF=0
if [ -f "$LIEF" ] && [ "$AKT" = 0 ]; then
    rm -f "$LIEF"
    echo "<INFO> Ein alter Merker \"Dienst lief\" einer frueheren Installation wurde entfernt; der Dienst wird nicht von selbst gestartet."
fi
if [ -f "$LIEF" ]; then
    DIENST_LIEF=1
    : > "$PDATA/soll_laufen"
    if [ -f "$PBIN/dienst.sh" ] && START_AUS=$(bash "$PBIN/dienst.sh" start --trotz-marke 2>&1); then
        echo "<OK> Der Dienst wurde wieder gestartet."
    else
        echo "<WARNING> Der Dienst lief vor der Aktualisierung, liess sich aber nicht starten:"
        printf '%s\n' "${START_AUS:-dienst.sh fehlt}" | head -n 3 | sed 's/^/<WARNING>   /'
    fi
    rm -f "$LIEF"
fi
if [ "$AKT" = 0 ] && [ -f "$PBIN/befehlsbruecke.sh" ] && [ "$(id -u)" != "0" ]; then
    echo "<INFO> Befehlsbruecke: $(timeout 40 bash "$PBIN/befehlsbruecke.sh" start 2>&1 | head -n 1)"
fi

ld_inhalt "$PCONFIG/zugang.json" zugang; ZG_RC=$?
ld_inhalt "$PCONFIG/landroid.json" konf; KF_RC=$?
if [ "$AKT" = 0 ]; then
    echo "<OK> Installation abgeschlossen."
    echo "<INFO> Bitte die Plugin-Oberflaeche oeffnen, den Zugang der Landroid-App eintragen und den Dienst im Reiter Einstellungen starten."
elif [ "$ZG_RC" = 0 ] && [ "$KF_RC" = 0 ]; then
    echo "<OK> Aktualisierung abgeschlossen, Einstellungen und Zugang uebernommen."
elif [ "$KF_RC" = 0 ]; then
    echo "<OK> Aktualisierung abgeschlossen, Einstellungen uebernommen. Ein Zugang ist nicht eingetragen."
elif [ "$KF_RC" = 1 ]; then
    echo "<INFO> Aktualisierung abgeschlossen. Es lagen keine Einstellungen vor - bitte die Plugin-Oberflaeche oeffnen."
else
    echo "<WARNING> Aktualisierung abgeschlossen, aber die Einstellungen wurden NICHT uebernommen (kein Aktionstoken)."
    echo "<WARNING> Beim naechsten Oeffnen der Oberflaeche entsteht ein neues Aktionstoken - die Adressen im Miniserver muessen dann neu eingetragen werden."
fi
if [ "$AKT" = 1 ] && [ "$DIENST_LIEF" = 0 ]; then
    echo "<INFO> Der Dienst lief vor der Aktualisierung nicht und wurde nicht gestartet (Reiter Einstellungen)."
fi
exit 0
