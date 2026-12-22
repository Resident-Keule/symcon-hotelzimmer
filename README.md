# symcon-hotelzimmer

Symcon-Modul für Hotelzimmer mit KNX. Eine Instanz pro Zimmer ersetzt die
Skripte „Gute Nacht“ und „BWM Entsperren“ samt Ereignissen.

## Was das Modul macht

| Auslöser | Aktion |
|---|---|
| Gute-Nacht-Taste = An | Melder sofort sperren, Jalousien sofort ab, nach 20 s alle Lichter aus |
| Licht-Taste = An | Melder entsperren (nur wenn gesperrt), laufendes Ausschalten abbrechen |
| Präsenz (HLK-Kanal) = Abwesend | Melder entsperren (nur wenn gesperrt) |

Die Verzögerung läuft über einen Timer der Instanz, es wird kein Skript-Thread
blockiert.

## Installation

1. In Symcon: **Kern Instanzen → Modules** (Modulverwaltung) öffnen.
2. Auf **Hinzufügen** klicken und diese URL eintragen:
   `https://github.com/Resident-Keule/symcon-hotelzimmer`
3. Das Repository muss dafür auf GitHub **öffentlich** sein.

Updates: In der Modulverwaltung beim Modul auf **Aktualisieren** klicken.

## Zimmer anlegen

1. Im Ordner des Zimmers: **Objekt hinzufügen → Instanz → Hotelzimmer**.
2. Im Formular auswählen:
   - **Gute-Nacht-Taste**: Value der KNX-Instanz (DPT 1), z. B. 6/0/2
   - **Licht-Tasten zum Entsperren**: z. B. Deckenlicht schalten, Durchgangsbeleuchtung schalten
   - **Präsenz HLK-Kanal**: optional
   - **Sperrobjekt Lichtkanal**: z. B. BWM Sperren Zimmer 3
   - **Lichter**: alle Schalt-Variablen, die bei Gute Nacht ausgehen sollen
   - **Jalousien**: Auf/Ab-Variablen (An = Ab)
3. Übernehmen. Status muss **Aktiv** zeigen.

Unten im Formular gibt es Knöpfe zum Testen: „Gute Nacht jetzt auslösen“ und
„Melder jetzt entsperren“.

## Umstieg von den alten Skripten

Bevor die Instanz aktiv ist, die **alten Ereignisse deaktivieren oder löschen**
(unter „Gute Nacht Zimmer X“ und „BWM Entsperren Zimmer X“). Sonst löst alles
doppelt aus.

## Polarität Sperrobjekt

Standard: **1 = sperren**. Steht das Sperrobjekt im Melder auf Freigabe
(1 = frei, 0 = gesperrt), den Haken bei „Sperren mit 1“ entfernen.

## Fehlersuche

Rechtsklick auf die Instanz → **Debug**. Dort steht jeder Auslöser und jeder
gesendete Wert.

# Modul Badezimmer

Badbeleuchtung als Zustandsmaschine. Eine Instanz pro Bad.

| Zustand | Toilette | Dusche | Spiegel | Waschtisch | Decke |
|---|---|---|---|---|---|
| Leer | aus | aus | aus | aus | aus |
| Belegt | 80 % | 70 % | 70 % | 70 % | 50 % |
| Duschen | 80 % | 100 % | 70 % | 70 % | 50 % |
| Nachlauf Dusche (60 s) | 80 % | 100 % | 70 % | 70 % | 50 % |

Alle Werte und Zeiten sind im Formular einstellbar. Gesendet wird nur beim
Zustandswechsel, von Hand geänderte Werte bleiben bis dahin stehen.

**Nachts** (optional, Tag/Nacht-Objekt): Toilette 50 %, Spiegel 50 %, Dusche 30 %,
beim Duschen 100 %, alles andere aus. Standard: 1 = Tag, 0 = Nacht. Tag oder Nacht wird beim
Betreten festgelegt und gilt, bis das Bad wieder leer ist.

**Tageslicht** (optional, Helligkeit in Lux, DPT 9.004): Ist es beim Betreten
heller als der Grenzwert (Standard 150 lx), bleibt das Licht aus, auch beim
Duschen. Wird es dunkel, während jemand im Bad ist, geht es an. Tasten und
„Hell“ funktionieren immer. Die Variable „Helligkeit ohne Badlicht“ hilft beim
Einstellen des Grenzwerts.

**Taste Hell** (optional): An = alle Lichter 100 %, Aus = zurück auf die Werte
des aktuellen Zustands. Beim Verlassen setzt das Modul die Taste auf Aus.
Am Glastaster Schalten und Status auf dieselbe Gruppenadresse (DPT 1) legen.

## Einrichten

1. **Objekt hinzufügen → Instanz → Badezimmer**.
2. **Zone Dusche** und die **übrigen Zonen** des Präsenzmelders auswählen
   (DPT 1, An = Präsenz).
3. Bei jedem Licht die Variable für den **Dimmwert** auswählen (DPT 5.001,
   0 bis 100 %). Nur wenn ein Licht nicht dimmbar ist, die Schalt-Variable.
4. Übernehmen. Status muss **Aktiv** zeigen.

Der Präsenzmelder darf die Lichter nicht zusätzlich direkt schalten. Seine
eigene Nachlaufzeit kommt zu den Zeiten im Modul dazu, also dort kurz halten.
