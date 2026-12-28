#!/bin/bash

if [ "$(id -u)" = "0" ] && id loxberry >/dev/null 2>&1; then
    exec su -s /bin/bash loxberry -c "$(printf '%q ' "$0" "$@")"
fi

SELF=$(cd "$(dirname "$(readlink -f "$0")")" && pwd -P)   # <home>/bin/plugins/<ordner>
PNAME=$(basename "$SELF")

ld_wurzel_suchen() {
    ld_v="$SELF"
    ld_i=0
    while [ -n "$ld_v" ] && [ "$ld_v" != "/" ] && [ "$ld_i" -lt 8 ]; do
        if [ -d "$ld_v/config/plugins" ] && [ -d "$ld_v/data/plugins" ] \
           && [ -f "$ld_v/config/system/general.json" ]; then
            echo "$ld_v"
            return 0
        fi
        ld_v=$(dirname "$ld_v")
        ld_i=$((ld_i + 1))
    done
    return 1
}
if [ -n "${LBHOMEDIR:-}" ] && [ -d "$LBHOMEDIR/config/plugins" ] \
   && [ -d "$LBHOMEDIR/data/plugins" ] && [ -f "$LBHOMEDIR/config/system/general.json" ]; then
    LBHOMEDIR=$(cd "$LBHOMEDIR" && pwd -P)
else
    LBHOMEDIR=$(ld_wurzel_suchen) || LBHOMEDIR=$(cd "$SELF/../../.." && pwd -P)
fi

INSTALLIERT=0
[ "$SELF" = "$LBHOMEDIR/bin/plugins/$PNAME" ] && INSTALLIERT=1

PDATA="$LBHOMEDIR/data/plugins/$PNAME"
PLOG="$LBHOMEDIR/log/plugins/$PNAME"
PCONFIG="$LBHOMEDIR/config/plugins/$PNAME"
PID="$PDATA/dienst.pid"
SOLL="$PDATA/soll_laufen"
GESCHEITERT="$PDATA/start_gescheitert"
WARTET="$PDATA/wartet_auf_zugang"
MARKE="$LBHOMEDIR/data/plugins/$PNAME.upgrade_laeuft"
LD_TROTZ_MARKE=0
LOGDATEI="$PLOG/dienst.log"
STARTLOG="$PLOG/dienst_start.log"
PY=$(command -v python3 2>/dev/null)
SKRIPT="$SELF/landroid.py"
SKRIPT_R=$(readlink -f "$SKRIPT" 2>/dev/null)
[ -n "$SKRIPT_R" ] || SKRIPT_R="$SKRIPT"
DIENST_UID=$(id -u loxberry 2>/dev/null || id -u)

ist_dienst() {
    [ -r "/proc/$1/cmdline" ] || return 1
    {
        IFS= read -r -d '' ld_a0 || return 1
        IFS= read -r -d '' ld_a1 || return 1
        case "${ld_a0##*/}" in python|python3|python3.*) ;; *) return 1 ;; esac
        if [ "$ld_a1" != "$SKRIPT" ]; then
            [ "$(readlink -f "$ld_a1" 2>/dev/null)" = "$SKRIPT_R" ] || return 1
        fi
        IFS= read -r -d '' ld_a2 && return 1
        return 0
    } < "/proc/$1/cmdline"
}

dienste() {
    {
        for ld_d in /proc/[0-9]*; do
            ist_dienst "${ld_d#/proc/}" || continue
            [ "$(stat -c %u "$ld_d" 2>/dev/null)" = "$DIENST_UID" ] || continue
            echo "${ld_d#/proc/}"
        done
        ld_p=""
        [ -f "$PID" ] && IFS= read -r ld_p < "$PID" 2>/dev/null
        case "$ld_p" in
            ''|*[!0-9]*) ;;
            *) ist_dienst "$ld_p" && echo "$ld_p" ;;
        esac
    } | sort -un
}

laeuft() {
    [ -n "$(dienste)" ]
}

marke_gilt() {
    [ -f "$MARKE" ] || return 1
    ld_seit=$(cat "$MARKE" 2>/dev/null)
    case "$ld_seit" in ''|*[!0-9]*) ld_seit=0 ;; esac
    ld_jetzt=$(date +%s 2>/dev/null)
    case "$ld_jetzt" in ''|*[!0-9]*) ld_jetzt="" ;; esac
    [ -z "$ld_jetzt" ] && return 0
    ld_alter=$(( ld_jetzt - ld_seit ))
    [ "$ld_alter" -ge -300 ] && [ "$ld_alter" -lt 3600 ]
}

start_gescheitert() {
    mkdir -p "$(dirname "$GESCHEITERT")" 2>/dev/null
    { date +%s > "$GESCHEITERT"; } 2>/dev/null
}

paho_da() {
    [ -n "$PY" ] && "$PY" -c 'import paho.mqtt.client' >/dev/null 2>&1
}

starten() {
    if command -v flock >/dev/null 2>&1; then
        exec 8<"$0"
        if ! flock -w 15 8; then
            echo "FEHLER: Ein anderer Start laeuft noch - abgebrochen."
            return 1
        fi
    fi
    if [ "$LD_TROTZ_MARKE" != "1" ] && marke_gilt; then
        echo "Eine Aktualisierung dieses Plugins laeuft - jetzt wird nichts gestartet. Lief der Dienst vorher und wurde er seitdem nicht angehalten, startet ihn die Installation am Ende selbst; sonst danach erneut starten."
        return 0
    fi
    LAUFEND=$(dienste)
    if [ -n "$LAUFEND" ]; then
        ERSTE=$(printf '%s\n' "$LAUFEND" | head -n 1)
        echo "$ERSTE" > "$PID" 2>/dev/null
        rm -f "$GESCHEITERT" "$PDATA.upgrade_anfang/merker/"*
        echo "laeuft bereits (PID $ERSTE)"
        return 0
    fi
    if ! paho_da; then
        echo "FEHLER: Das Paket python3-paho-mqtt fehlt. Abhilfe: sudo apt-get install python3-paho-mqtt"
        start_gescheitert
        return 1
    fi
    if [ ! -f "$PCONFIG/zugang.json" ]; then
        echo "FEHLER: Zugangsdaten fehlen ($PCONFIG/zugang.json). Erst in der Oberflaeche eintragen."
        [ -f "$SOLL" ] && { : > "$WARTET"; rm -f "$GESCHEITERT"; }
        rm -f "$SOLL"
        return 1
    fi
    if ! "$PY" -c 'import json, sys
try:
    with open(sys.argv[1], encoding="utf-8") as f:
        z = json.load(f)
except Exception:
    sys.exit(2)
ok = isinstance(z, dict) and str(z.get("email") or "").strip() != "" and str(z.get("passwort") or "") != ""
sys.exit(0 if ok else 1)' "$PCONFIG/zugang.json" >/dev/null 2>&1; then
        echo "FEHLER: Zugangsdaten unvollstaendig - E-Mail oder Passwort leer ($PCONFIG/zugang.json). Erst in der Oberflaeche eintragen."
        [ -f "$SOLL" ] && { : > "$WARTET"; rm -f "$GESCHEITERT"; }
        rm -f "$SOLL"
        return 1
    fi
    mkdir -p "$PDATA" "$PLOG" 2>/dev/null
    : > "$STARTLOG"
    nohup "$PY" "$SKRIPT" >> "$STARTLOG" 2>&1 8<&- &
    echo $! > "$PID"
    sleep 1
    if laeuft; then
        touch "$SOLL"
        rm -f "$GESCHEITERT" "$WARTET" "$PDATA.upgrade_anfang/merker/"*
        echo "gestartet (PID $(cat "$PID"))"
        return 0
    fi
    echo "FEHLER: Start fehlgeschlagen - siehe $STARTLOG und $LOGDATEI"
    if [ -s "$STARTLOG" ]; then
        echo "--- $STARTLOG ---"
        head -n 12 "$STARTLOG"
    fi
    rm -f "$PID"
    start_gescheitert
    return 1
}

anhalten() {
    rm -f "$SOLL" "$GESCHEITERT" "$WARTET"
    [ -n "${UPGD_LAEUFT:-}" ] || rm -f "$PDATA.upgrade_anfang/merker/"* "$PDATA.upgrade_daten/daten/soll_laufen" "$PCONFIG.backup.lief"
    ZIEL=$(dienste)
    if [ -z "$ZIEL" ]; then
        rm -f "$PID"
        echo "laeuft nicht"
        return 0
    fi
    kill $ZIEL 2>/dev/null
    for i in 1 2 3 4 5 6 7 8 9 10; do
        [ -n "$(dienste)" ] || break
        sleep 1
    done
    REST=$(dienste)
    if [ -n "$REST" ]; then
        kill -9 $REST 2>/dev/null
        sleep 1
    fi
    rm -f "$PID"
    UEBRIG=$(dienste)
    if [ -n "$UEBRIG" ]; then
        echo "FEHLER: Dienst laeuft weiter (PID $(printf '%s' "$UEBRIG" | tr '\n' ' '))"
        return 1
    fi
    echo "angehalten"
    return 0
}

case "$1" in
    start|stop|restart|waechter)
        if [ "$INSTALLIERT" != "1" ]; then
            echo "FEHLER: dieses Skript liegt nicht unter $LBHOMEDIR/bin/plugins/$PNAME."
            echo "FEHLER: Aus einem Pruefarchiv, einem ausgepackten Archiv oder einer Kopie"
            echo "FEHLER: wird nichts angelegt, gestartet oder angehalten."
            exit 1
        fi
        ;;
esac

case "$1" in
    start)
        if [ "${2:-}" = "--trotz-marke" ]; then
            LD_TROTZ_MARKE=1
        fi
        starten
        ;;
    stop)    anhalten ;;
    restart)
        if [ "$LD_TROTZ_MARKE" != "1" ] && marke_gilt; then
            echo "Eine Aktualisierung dieses Plugins laeuft - der Dienst wurde nicht angefasst. Lief er vorher und wurde er seitdem nicht angehalten, startet ihn die Installation am Ende selbst; sonst danach erneut starten."
            exit 0
        fi
        anhalten; sleep 1; starten ;;
    status)
        LAUFEND=$(dienste)
        if [ -n "$LAUFEND" ]; then
            echo "laeuft $(printf '%s' "$LAUFEND" | tr '\n' ' ')"
            exit 0
        fi
        echo "gestoppt"
        exit 1
        ;;
    waechter)
        if [ -f "$SOLL" ] && ! laeuft; then
            if ! paho_da; then
                mkdir -p "$PLOG" 2>/dev/null
                [ -f "$GESCHEITERT" ] || echo "[$(date '+%Y-%m-%d %H:%M:%S')] Waechter: python3-paho-mqtt fehlt - der Dienst startet, sobald es installiert ist." >> "$LOGDATEI"
                starten > "$STARTLOG" 2>&1
                exit 1
            fi
            LD_WARTETE=0
            [ -f "$WARTET" ] && LD_WARTETE=1
            mkdir -p "$PLOG" 2>/dev/null
            echo "[$(date '+%Y-%m-%d %H:%M:%S')] Waechter: Dienst lief nicht, wird neu gestartet." >> "$LOGDATEI"
            starten >> "$STARTLOG" 2>&1
            LD_RC=$?
            if [ "$LD_WARTETE" = 0 ] && [ ! -f "$WARTET" ]; then
                ZAEHLER="$PDATA/waechter.txt"
                N=$(cat "$ZAEHLER" 2>/dev/null | head -n 1)
                case "$N" in ''|*[!0-9]*) N=0 ;; esac
                printf '%s
%s
' "$((N + 1))" "$(date '+%Y-%m-%d %H:%M:%S')" > "$ZAEHLER"
            fi
            exit "$LD_RC"
        fi
        ;;
    *)
        echo "Aufruf: $0 {start [--trotz-marke]|stop|restart|status|waechter}"
        exit 2
        ;;
esac
