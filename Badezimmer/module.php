<?php

declare(strict_types=1);

/**
 * Badezimmer
 *
 * Zustandsmaschine für die Badbeleuchtung:
 *
 *  Leer     -> Belegt    irgendeine Zone meldet Präsenz: Grundhelligkeit
 *  Belegt   -> Duschen   Duschzone meldet Präsenz: Duschhelligkeit
 *  Duschen  -> Nachlauf  Duschzone frei: Helligkeit bleibt, Zeit läuft
 *  Nachlauf -> Belegt    Zeit abgelaufen: zurück auf Grundhelligkeit
 *  beliebig -> Leer      alle Zonen frei und Verzögerung abgelaufen: alles aus
 *
 * Taste "Hell": An = alle Lichter 100 %, Aus = zurück auf den Wert des
 * aktuellen Zustands. Beim Verlassen wird "Hell" zurückgesetzt.
 *
 * Tag/Nacht wird beim Betreten festgelegt und gilt bis zum Verlassen,
 * damit das Licht beim Umschalten nicht unter der Dusche ausgeht.
 *
 * Tageslicht: Ist es beim Betreten hell genug, bleibt das Licht aus. Wird es
 * währenddessen dunkel, geht es an. Gewertet werden nur Messwerte, bei denen
 * das Badlicht aus ist, sonst würde der Melder die eigenen Lampen messen.
 *
 * Gesendet wird nur beim Zustandswechsel. Von Hand geänderte Helligkeiten
 * bleiben deshalb bis zum nächsten Wechsel stehen.
 */
class Badezimmer extends IPSModule
{
    private const LEER = 0;
    private const BELEGT = 1;
    private const DUSCHEN = 2;
    private const NACHLAUF = 3;

    // So lange nach dem Ausschalten gelten Messwerte noch als verfälscht
    private const EINSCHWINGZEIT = 20;

    private const NAMEN = ['Leer', 'Belegt', 'Duschen', 'Nachlauf Dusche'];

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyInteger('ShowerVariable', 0);
        $this->RegisterPropertyString('Zones', '[]');
        $this->RegisterPropertyInteger('BrightVariable', 0);
        $this->RegisterPropertyInteger('DayNightVariable', 0);
        $this->RegisterPropertyBoolean('NightWithTrue', false);
        $this->RegisterPropertyInteger('BrightnessVariable', 0);
        $this->RegisterPropertyInteger('BrightnessLimit', 150);
        $this->RegisterAttributeInteger('OffSince', 0);
        $this->RegisterPropertyString('Lights', json_encode([
            ['Name' => 'Toilette', 'VariableID' => 0, 'Normal' => 80, 'Shower' => 80, 'Night' => 50, 'NightShower' => 50],
            ['Name' => 'Dusche', 'VariableID' => 0, 'Normal' => 70, 'Shower' => 100, 'Night' => 30, 'NightShower' => 100],
            ['Name' => 'Spiegel', 'VariableID' => 0, 'Normal' => 70, 'Shower' => 70, 'Night' => 50, 'NightShower' => 50],
            ['Name' => 'Waschtisch', 'VariableID' => 0, 'Normal' => 70, 'Shower' => 70, 'Night' => 0, 'NightShower' => 0],
            ['Name' => 'Decke', 'VariableID' => 0, 'Normal' => 50, 'Shower' => 50, 'Night' => 0, 'NightShower' => 0]
        ]));
        $this->RegisterPropertyInteger('ShowerDelay', 60);
        $this->RegisterPropertyInteger('EmptyDelay', 30);

        $this->RegisterTimer('ShowerDone', 0, 'BZ_ShowerDone($_IPS[\'TARGET\']);');
        $this->RegisterTimer('RoomEmpty', 0, 'BZ_RoomEmpty($_IPS[\'TARGET\']);');

        if (!IPS_VariableProfileExists('BZ.Zustand')) {
            IPS_CreateVariableProfile('BZ.Zustand', 1);
            foreach (self::NAMEN as $value => $name) {
                IPS_SetVariableProfileAssociation('BZ.Zustand', $value, $name, '', -1);
            }
        }
        $this->RegisterVariableInteger('State', 'Zustand', 'BZ.Zustand', 0);
        $this->RegisterVariableBoolean('Bright', 'Hell', '~Switch', 1);
        $this->RegisterVariableBoolean('Night', 'Nachtwerte aktiv', '~Switch', 2);
        $this->RegisterVariableBoolean('Daylight', 'Tageslicht reicht', '~Switch', 3);
        $this->RegisterVariableFloat('Ambient', 'Helligkeit ohne Badlicht', '~Illumination.F', 4);

        $this->RegisterMessage(0, IPS_KERNELSTARTED);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }

        foreach ($this->GetMessageList() as $senderID => $messages) {
            foreach ($messages as $message) {
                if ($message == VM_UPDATE) {
                    $this->UnregisterMessage($senderID, VM_UPDATE);
                }
            }
        }
        foreach ($this->GetReferenceList() as $referenceID) {
            $this->UnregisterReference($referenceID);
        }
        $this->SetTimerInterval('ShowerDone', 0);
        $this->SetTimerInterval('RoomEmpty', 0);

        $lights = array_column($this->GetLights(), 'VariableID');
        if (!$this->VariableExists($this->ReadPropertyInteger('ShowerVariable')) || count($lights) == 0) {
            $this->SetStatus(104);
            return;
        }

        foreach ($this->GetPresenceIDs() as $id) {
            $this->RegisterMessage($id, VM_UPDATE);
        }
        $bright = $this->ReadPropertyInteger('BrightVariable');
        if ($this->VariableExists($bright)) {
            $this->RegisterMessage($bright, VM_UPDATE);
            $lights[] = $bright;
        }
        $brightness = $this->ReadPropertyInteger('BrightnessVariable');
        if ($this->VariableExists($brightness)) {
            $this->RegisterMessage($brightness, VM_UPDATE);
            $lights[] = $brightness;
        }
        $dayNight = $this->ReadPropertyInteger('DayNightVariable');
        if ($this->VariableExists($dayNight)) {
            $lights[] = $dayNight;
        }
        foreach (array_unique(array_merge($this->GetPresenceIDs(), $lights)) as $id) {
            $this->RegisterReference($id);
        }

        $this->SetStatus(102);
        $this->Evaluate();
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->ApplyChanges();
            return;
        }
        if ($Message == VM_UPDATE) {
            if ($SenderID == $this->ReadPropertyInteger('BrightVariable')) {
                $this->SetBright((bool) $Data[0]);
            }
            if ($SenderID == $this->ReadPropertyInteger('BrightnessVariable')) {
                $this->UpdateBrightness((float) $Data[0]);
            }
            $this->Evaluate();
        }
    }

    /**
     * Timer: Nachlauf der Dusche ist abgelaufen.
     */
    public function ShowerDone()
    {
        $this->Locked(function () {
            $this->SetTimerInterval('ShowerDone', 0);
            if ($this->GetValue('State') == self::NACHLAUF) {
                $this->ChangeState(self::BELEGT);
            }
        });
    }

    /**
     * Timer: Bad ist lange genug leer, alles aus.
     */
    public function RoomEmpty()
    {
        $this->Locked(function () {
            $this->SetTimerInterval('RoomEmpty', 0);
            if (!$this->IsPresent()) {
                $this->SetTimerInterval('ShowerDone', 0);
                $this->ChangeState(self::LEER);
            }
        });
    }

    /**
     * Hell ein/aus. Auch per Skript: BZ_SetBright($InstanzID, true);
     */
    public function SetBright(bool $on)
    {
        $this->Locked(function () use ($on) {
            if ($this->GetValue('Bright') == $on) {
                return;
            }
            $this->SendDebug('Hell', $on ? 'An' : 'Aus', 0);
            $this->SetValue('Bright', $on);
            if (!$on && $this->GetValue('Daylight')) {
                $this->WriteAttributeInteger('OffSince', time());
            }

            if ($on && $this->GetValue('State') == self::LEER) {
                // Taste kam vor dem Melder: Bad gilt ab jetzt als belegt
                $this->ChangeState(self::BELEGT);
                if (!$this->IsPresent()) {
                    $this->StartTimer('RoomEmpty', $this->ReadPropertyInteger('EmptyDelay'));
                }
                return;
            }
            foreach ($this->GetLights() as $light) {
                $this->Send($light, $this->Level($light, $this->GetValue('State')));
            }
        });
    }

    /**
     * Test: Helligkeiten des aktuellen Zustands erneut senden.
     */
    public function Resend()
    {
        $this->Locked(function () {
            foreach ($this->GetLights() as $light) {
                $this->Send($light, $this->Level($light, $this->GetValue('State')));
            }
        });
    }

    private function UpdateBrightness(float $lux)
    {
        $this->Locked(function () use ($lux) {
            $state = $this->GetValue('State');
            $lightsOff = $state == self::LEER || ($this->GetValue('Daylight') && !$this->GetValue('Bright'));
            if (!$lightsOff || time() - $this->ReadAttributeInteger('OffSince') < self::EINSCHWINGZEIT) {
                return;
            }
            $this->SetValue('Ambient', $lux);

            if ($state != self::LEER && !$this->IsDaylight()) {
                $this->SendDebug('Tageslicht', 'Zu dunkel geworden, Licht an', 0);
                $this->SetValue('Daylight', false);
                foreach ($this->GetLights() as $light) {
                    $this->Send($light, $this->Level($light, $state));
                }
            }
        });
    }

    private function IsDaylight(): bool
    {
        return $this->VariableExists($this->ReadPropertyInteger('BrightnessVariable'))
            && $this->GetValue('Ambient') > $this->ReadPropertyInteger('BrightnessLimit');
    }

    private function Evaluate()
    {
        $this->Locked(function () {
            $state = $this->GetValue('State');

            if ($this->IsOn($this->ReadPropertyInteger('ShowerVariable'))) {
                $this->SetTimerInterval('ShowerDone', 0);
                $this->ChangeState(self::DUSCHEN);
            } elseif ($state == self::DUSCHEN || $state == self::NACHLAUF) {
                $this->ChangeState(self::NACHLAUF);
                // Zyklische Telegramme dürfen die laufende Zeit nicht verlängern
                $this->StartTimer('ShowerDone', $this->ReadPropertyInteger('ShowerDelay'));
            } elseif ($state == self::LEER && $this->IsPresent()) {
                $this->ChangeState(self::BELEGT);
            }

            if ($this->IsPresent()) {
                $this->SetTimerInterval('RoomEmpty', 0);
            } elseif ($this->GetValue('State') != self::LEER) {
                $this->StartTimer('RoomEmpty', $this->ReadPropertyInteger('EmptyDelay'));
            }
        });
    }

    private function ChangeState(int $new)
    {
        $old = $this->GetValue('State');
        if ($old == $new) {
            return;
        }
        $this->SendDebug('Zustand', self::NAMEN[$old] . ' -> ' . self::NAMEN[$new], 0);
        $this->SetValue('State', $new);
        if ($old == self::LEER) {
            $this->SetValue('Night', $this->IsNight());
            $this->SetValue('Daylight', $this->IsDaylight());
        }
        if ($new == self::LEER) {
            $this->WriteAttributeInteger('OffSince', time());
        }

        foreach ($this->GetLights() as $light) {
            $level = $this->Level($light, $new);
            // Bei Tageslicht nichts ausschalten, was gerade von Hand angemacht wurde
            if ($new != self::LEER && $level == 0 && $this->GetValue('Daylight')) {
                continue;
            }
            // Aus "Leer" heraus und nach "Leer" immer alles senden,
            // sonst nur Lichter, deren Sollwert sich ändert
            if ($old == self::LEER || $new == self::LEER || $level != $this->Level($light, $old)) {
                $this->Send($light, $level);
            }
        }

        if ($new == self::LEER && $this->GetValue('Bright')) {
            // Hell zurücksetzen, damit auch die Tasten-LED ausgeht
            $this->SetValue('Bright', false);
            $id = $this->ReadPropertyInteger('BrightVariable');
            if ($this->VariableExists($id)) {
                try {
                    RequestAction($id, false);
                } catch (Throwable $e) {
                    $this->LogMessage('Hell zurücksetzen fehlgeschlagen: ' . $e->getMessage(), KL_WARNING);
                }
            }
        }
    }

    private function Level(array $light, int $state): int
    {
        if ($state != self::LEER && $this->GetValue('Bright')) {
            return 100;
        }
        if ($this->GetValue('Daylight')) {
            return 0;
        }
        switch ($state) {
            case self::LEER:
                return 0;
            case self::BELEGT:
                return $this->GetValue('Night')
                    ? (int) ($light['Night'] ?? $light['Normal'])
                    : (int) $light['Normal'];
            default:
                return $this->GetValue('Night')
                    ? (int) ($light['NightShower'] ?? $light['Shower'])
                    : (int) $light['Shower'];
        }
    }

    private function IsNight(): bool
    {
        $id = $this->ReadPropertyInteger('DayNightVariable');
        // Noch nie ein Telegramm empfangen: als Tag behandeln
        if (!$this->VariableExists($id) || IPS_GetVariable($id)['VariableUpdated'] == 0) {
            return false;
        }
        return (bool) GetValue($id) === $this->ReadPropertyBoolean('NightWithTrue');
    }

    private function Send(array $light, int $level)
    {
        $id = (int) $light['VariableID'];
        $this->SendDebug($light['Name'], $id . ' = ' . $level . ' %', 0);
        // Variablentyp 0 = Boolean (nur schaltbar), 2 = Float, sonst Integer
        $type = IPS_GetVariable($id)['VariableType'];
        $value = $type == 0 ? $level > 0 : ($type == 2 ? (float) $level : $level);
        try {
            RequestAction($id, $value);
        } catch (Throwable $e) {
            $this->LogMessage($light['Name'] . ' fehlgeschlagen (' . $id . '): ' . $e->getMessage(), KL_WARNING);
        }
    }

    private function StartTimer(string $name, int $seconds)
    {
        if ($this->GetTimerInterval($name) == 0) {
            // 0 s würde den Timer ausschalten, deshalb mindestens 100 ms
            $this->SetTimerInterval($name, max(100, $seconds * 1000));
        }
    }

    private function Locked(callable $action)
    {
        $key = 'BZ_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($key, 5000)) {
            $this->LogMessage('Badezimmer ist blockiert, Auslöser verworfen', KL_WARNING);
            return;
        }
        try {
            $action();
        } finally {
            IPS_SemaphoreLeave($key);
        }
    }

    private function IsPresent(): bool
    {
        foreach ($this->GetPresenceIDs() as $id) {
            if ($this->IsOn($id)) {
                return true;
            }
        }
        return false;
    }

    private function IsOn(int $id): bool
    {
        return $this->VariableExists($id) && (bool) GetValue($id);
    }

    /** Duschzone plus alle übrigen Zonen */
    private function GetPresenceIDs(): array
    {
        $ids = [$this->ReadPropertyInteger('ShowerVariable')];
        foreach ($this->ReadList('Zones') as $row) {
            $ids[] = (int) ($row['VariableID'] ?? 0);
        }
        return array_values(array_unique(array_filter($ids, fn ($id) => $this->VariableExists($id))));
    }

    private function GetLights(): array
    {
        return array_values(array_filter(
            $this->ReadList('Lights'),
            fn ($row) => $this->VariableExists((int) ($row['VariableID'] ?? 0))
        ));
    }

    private function ReadList(string $property): array
    {
        $list = json_decode($this->ReadPropertyString($property), true);
        return is_array($list) ? $list : [];
    }

    private function VariableExists(int $id): bool
    {
        return $id > 0 && IPS_VariableExists($id);
    }
}
