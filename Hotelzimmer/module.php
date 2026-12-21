<?php

declare(strict_types=1);

/**
 * Hotelzimmer
 *
 * Eine Instanz pro Zimmer. Ersetzt die Skripte "Gute Nacht" und
 * "BWM Entsperren" samt Ereignissen:
 *
 *  - Gute-Nacht-Taste (true): Melder sofort sperren, Jalousien sofort ab,
 *    nach der Verzögerung (Standard 20 s) alle Lichter aus.
 *  - Licht-Taste (true) oder Präsenz (false): Melder entsperren und
 *    ein noch laufendes Gute-Nacht-Ausschalten abbrechen.
 */
class Hotelzimmer extends IPSModule
{
    public function Create()
    {
        parent::Create();

        // Auslöser
        $this->RegisterPropertyInteger('GoodNightVariable', 0);
        $this->RegisterPropertyString('UnlockTriggers', '[]');
        $this->RegisterPropertyInteger('PresenceVariable', 0);

        // Präsenzmelder
        $this->RegisterPropertyInteger('LockVariable', 0);
        $this->RegisterPropertyBoolean('LockWithTrue', true);
        $this->RegisterPropertyBoolean('OnlyUnlockWhenLocked', true);

        // Aktoren
        $this->RegisterPropertyString('Lights', '[]');
        $this->RegisterPropertyString('Blinds', '[]');
        $this->RegisterPropertyInteger('LightsOffDelay', 20);

        $this->RegisterTimer('LightsOff', 0, 'HZ_LightsOff($_IPS[\'TARGET\']);');

        $this->RegisterMessage(0, IPS_KERNELSTARTED);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }

        // Alte Registrierungen aufräumen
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
        $this->SetTimerInterval('LightsOff', 0);

        // Pflichtangaben prüfen
        $goodNight = $this->ReadPropertyInteger('GoodNightVariable');
        $lock = $this->ReadPropertyInteger('LockVariable');
        if (!$this->VariableExists($goodNight) || !$this->VariableExists($lock)) {
            $this->SetStatus(104);
            return;
        }

        // Auf Aktualisierungen der Auslöser hören
        $this->RegisterMessage($goodNight, VM_UPDATE);
        foreach ($this->GetUnlockTriggerIDs() as $id) {
            $this->RegisterMessage($id, VM_UPDATE);
        }
        $presence = $this->ReadPropertyInteger('PresenceVariable');
        if ($this->VariableExists($presence)) {
            $this->RegisterMessage($presence, VM_UPDATE);
        }

        // Referenzen, damit Symcon die Verwendung der Variablen kennt
        $references = array_merge(
            [$goodNight, $lock, $presence],
            $this->GetUnlockTriggerIDs(),
            $this->GetListIDs('Lights'),
            $this->GetListIDs('Blinds')
        );
        foreach (array_unique($references) as $id) {
            if ($this->VariableExists($id)) {
                $this->RegisterReference($id);
            }
        }

        $this->SetStatus(102);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->ApplyChanges();
            return;
        }
        if ($Message != VM_UPDATE) {
            return;
        }

        $value = (bool) $Data[0];

        if ($SenderID == $this->ReadPropertyInteger('GoodNightVariable')) {
            if ($value) {
                $this->SendDebug('Auslöser', 'Gute-Nacht-Taste', 0);
                $this->GoodNight();
            }
            return;
        }

        if (in_array($SenderID, $this->GetUnlockTriggerIDs())) {
            if ($value) {
                $this->SendDebug('Auslöser', 'Licht-Taste ' . $SenderID . ' = An', 0);
                $this->UnlockIfNeeded();
            }
            return;
        }

        if ($SenderID == $this->ReadPropertyInteger('PresenceVariable')) {
            if (!$value) {
                $this->SendDebug('Auslöser', 'Präsenz = Abwesend', 0);
                $this->UnlockIfNeeded();
            }
            return;
        }
    }

    /**
     * Gute Nacht: Melder sperren, Jalousien ab, Lichter verzögert aus.
     * Auch per Skript aufrufbar: HZ_GoodNight($InstanzID);
     */
    public function GoodNight()
    {
        $this->Lock();

        foreach ($this->GetListIDs('Blinds') as $id) {
            $this->Send($id, true, 'Jalousie ab');
        }

        $delay = max(0, $this->ReadPropertyInteger('LightsOffDelay'));
        if ($delay == 0) {
            $this->LightsOff();
        } else {
            $this->SetTimerInterval('LightsOff', $delay * 1000);
            $this->SendDebug('Gute Nacht', 'Lichter aus in ' . $delay . ' s', 0);
        }
    }

    /**
     * Alle eingetragenen Lichter ausschalten (wird vom Timer aufgerufen).
     */
    public function LightsOff()
    {
        $this->SetTimerInterval('LightsOff', 0);
        foreach ($this->GetListIDs('Lights') as $id) {
            $this->Send($id, false, 'Licht aus');
        }
    }

    /**
     * Melder sperren. Auch per Skript: HZ_Lock($InstanzID);
     */
    public function Lock()
    {
        $this->Send(
            $this->ReadPropertyInteger('LockVariable'),
            $this->ReadPropertyBoolean('LockWithTrue'),
            'Melder sperren'
        );
    }

    /**
     * Melder entsperren und laufendes Gute-Nacht-Ausschalten abbrechen.
     * Auch per Skript: HZ_Unlock($InstanzID);
     */
    public function Unlock()
    {
        $this->SetTimerInterval('LightsOff', 0);
        $this->Send(
            $this->ReadPropertyInteger('LockVariable'),
            !$this->ReadPropertyBoolean('LockWithTrue'),
            'Melder entsperren'
        );
    }

    private function UnlockIfNeeded()
    {
        if ($this->ReadPropertyBoolean('OnlyUnlockWhenLocked') && !$this->IsLocked()) {
            $this->SendDebug('Entsperren', 'Melder ist nicht gesperrt, nichts zu tun', 0);
            return;
        }
        $this->Unlock();
    }

    private function IsLocked(): bool
    {
        $lock = $this->ReadPropertyInteger('LockVariable');
        if (!$this->VariableExists($lock)) {
            return false;
        }
        return (bool) GetValue($lock) === $this->ReadPropertyBoolean('LockWithTrue');
    }

    private function Send(int $id, bool $value, string $what)
    {
        if (!$this->VariableExists($id)) {
            $this->SendDebug($what, 'Variable ' . $id . ' fehlt', 0);
            return;
        }
        $this->SendDebug($what, $id . ' = ' . ($value ? 'true' : 'false'), 0);
        try {
            RequestAction($id, $value);
        } catch (Throwable $e) {
            $this->LogMessage($what . ' fehlgeschlagen (' . $id . '): ' . $e->getMessage(), KL_WARNING);
        }
    }

    private function GetUnlockTriggerIDs(): array
    {
        return $this->GetListIDs('UnlockTriggers');
    }

    private function GetListIDs(string $property): array
    {
        $list = json_decode($this->ReadPropertyString($property), true);
        if (!is_array($list)) {
            return [];
        }
        $ids = [];
        foreach ($list as $row) {
            $id = (int) ($row['VariableID'] ?? 0);
            if ($this->VariableExists($id)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    private function VariableExists(int $id): bool
    {
        return $id > 0 && IPS_VariableExists($id);
    }
}
