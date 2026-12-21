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
