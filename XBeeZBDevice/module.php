<?php

declare(strict_types=1);

/**
 * @addtogroup xbeezigbee
 * @{
 *
 * @package       XBeeZigBee
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2015-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       3.0
 */
require_once __DIR__ . '/../libs/XBeeModule.php';

eval('declare(strict_types=1);namespace XBeeZigBeeDevice {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');

use XBeeZigBee\AtCommands;
use XBeeZigBee\AtStatus;
use XBeeZigBee\Attribute;
use XBeeZigBee\GUID;
use XBeeZigBee\IOSample;
use XBeeZigBee\PinMode;
use XBeeZigBee\Property;
use XBeeZigBee\ProtocolException;
use XBeeZigBee\Reply;
use XBeeZigBee\Timer;
use XBeeZigBee\Variables;

/**
 * XBeeZigBeeDevice ist die Klasse für die IO-Pins und die Konfiguration eines XBee-Node.
 */
class XBeeZigBeeDevice extends IPSModuleStrict
{
    use \XBeeZigBeeDevice\DebugHelper;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyBoolean(Property::EmulateStatus, false);
        $this->RegisterPropertyInteger(Property::Interval, 0);
        $this->RegisterAttributeString(Attribute::PinModes, '[]');
        $this->RegisterTimer(Timer::RequestPinState, 0, 'XBEE_RequestState($_IPS[\'TARGET\']);');
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetTimerInterval(Timer::RequestPinState, max($this->ReadPropertyInteger(Property::Interval), 0) * 1000);
        $PinModes = $this->GetPinModes();
        $this->MaintainPinVariables($PinModes, false);
        $this->RegisterVariableBoolean(Variables::Reachable, $this->Translate('Reachable'), $this->ReachablePresentation(), 100);
        $this->RegisterVariableInteger(Variables::SignalStrength, $this->Translate('Signal strength'), self::SignalPresentation(), 101);

        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        // Die Pin-Konfiguration wird nur gelesen, solange sie unbekannt ist; danach über XBEE_ReadConfig.
        if ((count($PinModes) == 0) && $this->HasActiveParent()) {
            $this->ReadConfig();
        }
    }

    /**
     * Interne Funktion des SDK. Schaltet einen als Ausgang konfigurierten Pin.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->WriteBoolean($Ident, (bool) $Value);
    }

    //################# PUBLIC

    /**
     * IPS-Instanzfunktion XBEE_RequestState.
     * Fragt Erreichbarkeit, Signalstärke und Versorgungsspannung ab und fordert den aktuellen Zustand der IO-Pins an.
     *
     * @return bool true bei Erfolg, false im Fehlerfall.
     */
    public function RequestState(): bool
    {
        // Die Signalstärke kennt jeder XBee; bleibt die Antwort aus, ist der Node nicht erreichbar.
        $Signal = $this->SendAtCommand(AtCommands::SignalStrength);
        $this->SetValue(Variables::Reachable, $Signal !== null);
        if ($Signal === null) {
            // Nach dem ersten Fehler folgen keine weiteren Anfragen.
            return false;
        }
        // 0 bedeutet: seit dem Start noch kein Paket empfangen.
        if (($Signal !== '') && (ord($Signal[-1]) > 0)) {
            $this->SetValue(Variables::SignalStrength, -ord($Signal[-1]));
        }
        // Optionale Zusatzabfrage, Fehler erscheinen nur im Debug.
        $Supply = $this->SendAtCommand(AtCommands::SupplyVoltage, '', true);
        if (($Supply !== null) && (strlen($Supply) == 2)) {
            $this->SetSupply(unpack('n', $Supply)[1]);
        }
        // Ohne Ein- oder Ausgang liefert der XBee kein Sample und beantwortet IS mit einem Fehler.
        $PinModes = $this->GetPinModes();
        $Sampled = [PinMode::Analog, PinMode::DigitalInput, PinMode::OutputLow, PinMode::OutputHigh];
        if ((count($PinModes) > 0) && (count(array_intersect($PinModes, $Sampled)) == 0)) {
            return true;
        }
        $Value = $this->SendAtCommand(AtCommands::Sample);
        if ($Value === null) {
            return false;
        }
        return $this->ApplySample($Value);
    }

    /**
     * IPS-Instanzfunktion XBEE_ReadConfig.
     * Liest die Konfiguration der IO-Pins und richtet die Statusvariablen danach ein.
     *
     * @return bool true bei Erfolg, false im Fehlerfall.
     */
    public function ReadConfig(): bool
    {
        $PinModes = [];
        foreach (PinMode::Pins as $Pin) {
            $Value = $this->SendAtCommand($Pin);
            if ($Value === null) {
                // Nach dem ersten Fehler folgen keine weiteren Anfragen.
                return false;
            }
            if (strlen($Value) != 1) {
                echo sprintf($this->Translate('Unexpected response for pin %s.'), $Pin) . PHP_EOL;
                return false;
            }
            $PinModes[$Pin] = ord($Value);
        }
        $this->WriteAttributeString(Attribute::PinModes, json_encode($PinModes));
        $this->MaintainPinVariables($PinModes, true);
        return true;
    }

    /**
     * IPS-Instanzfunktion XBEE_WriteBoolean.
     * Schaltet einen als digitalen Ausgang konfigurierten Pin.
     *
     * @param string $Pin   Name des Pins (D0–D7, P0–P2).
     * @param bool   $Value Neuer Zustand.
     *
     * @return bool true bei Erfolg, false im Fehlerfall.
     */
    public function WriteBoolean(string $Pin, bool $Value): bool
    {
        if (!in_array($Pin, PinMode::Pins)) {
            echo sprintf($this->Translate('Pin %s does not exist.'), $Pin) . PHP_EOL;
            return false;
        }
        $PinModes = $this->GetPinModes();
        if (!in_array($PinModes[$Pin] ?? PinMode::Disabled, [PinMode::OutputLow, PinMode::OutputHigh])) {
            echo sprintf($this->Translate('Pin %s is not configured as output.'), $Pin) . PHP_EOL;
            return false;
        }
        $Mode = $Value ? PinMode::OutputHigh : PinMode::OutputLow;
        if ($this->SendAtCommand($Pin, chr($Mode)) === null) {
            return false;
        }
        $PinModes[$Pin] = $Mode;
        $this->WriteAttributeString(Attribute::PinModes, json_encode($PinModes));
        if ($this->ReadPropertyBoolean(Property::EmulateStatus)) {
            $this->SetValue($Pin, $Value);
        }
        return true;
    }

    /**
     * IPS-Instanzfunktion XBEE_WriteParameterHex.
     * Schreibt einen Parameter in den Node oder führt ein Kommando ohne Wert aus (WR, AC).
     *
     * @param string $Parameter AT-Kommando des Parameters.
     * @param string $Value     Wert hex-kodiert, z. B. '2710'. Leer bei WR und AC.
     *
     * @return bool true bei Erfolg, false im Fehlerfall.
     */
    public function WriteParameterHex(string $Parameter, string $Value): bool
    {
        if (in_array($Parameter, AtCommands::Executable)) {
            if ($Value !== '') {
                echo sprintf($this->Translate('Command %s does not take a value.'), $Parameter) . PHP_EOL;
                return false;
            }
            return $this->SendAtCommand($Parameter) !== null;
        }
        if ($Value === '') {
            echo $this->Translate('Value is empty.') . PHP_EOL;
            return false;
        }
        if (!ctype_xdigit($Value) || (strlen($Value) % 2 != 0)) {
            echo $this->Translate('Value is not a valid hex string.') . PHP_EOL;
            return false;
        }
        if (!in_array($Parameter, AtCommands::Writable)) {
            echo sprintf($this->Translate('Unknown parameter: %s'), $Parameter) . PHP_EOL;
            return false;
        }
        $Bytes = (string) hex2bin($Value);
        if ($this->SendAtCommand($Parameter, $Bytes) === null) {
            return false;
        }
        if (in_array($Parameter, PinMode::Pins) && (strlen($Bytes) == 1)) {
            // Geänderte Pin-Konfiguration übernehmen.
            $PinModes = $this->GetPinModes();
            $PinModes[$Parameter] = ord($Bytes);
            $this->WriteAttributeString(Attribute::PinModes, json_encode($PinModes));
            $this->MaintainPinVariables($PinModes, true);
        }
        return true;
    }

    /**
     * IPS-Instanzfunktion XBEE_ReadParameterHex.
     * Liest einen Parameter des Node.
     *
     * @param string $Parameter AT-Kommando des Parameters.
     *
     * @return string Wert hex-kodiert in Großbuchstaben, z. B. '21A7'. Im Fehlerfall erhält der Aufrufer false (Fehlermeldung).
     */
    public function ReadParameterHex(string $Parameter): string
    {
        if (!in_array($Parameter, AtCommands::Readable)) {
            echo sprintf($this->Translate('Unknown parameter: %s'), $Parameter) . PHP_EOL;
            return '';
        }
        $Value = $this->SendAtCommand($Parameter);
        return ($Value === null) ? '' : strtoupper(bin2hex($Value));
    }

    /**
     * IPS-Instanzfunktion XBEE_WriteParameter.
     *
     * @deprecated Wird mit Version 3.10 entfernt, ersetzt durch XBEE_WriteParameterHex.
     *             Zeichenketten müssen gültiges UTF-8 sein, Byte-Strings mit Werten ab 0x80 lassen sich nicht übertragen.
     *
     * @param string $Parameter AT-Kommando des Parameters.
     * @param string $Value     Wert als Byte-String.
     *
     * @return bool true bei Erfolg, false im Fehlerfall.
     */
    public function WriteParameter(string $Parameter, string $Value): bool
    {
        $this->LogMessage(sprintf($this->Translate('%s is deprecated and will be removed in version 3.10. Use %s instead.'), 'XBEE_WriteParameter', 'XBEE_WriteParameterHex'), KL_WARNING);
        return $this->WriteParameterHex($Parameter, bin2hex($Value));
    }

    /**
     * IPS-Instanzfunktion XBEE_ReadParameter.
     *
     * @deprecated Wird mit Version 3.10 entfernt, ersetzt durch XBEE_ReadParameterHex.
     *             Zeichenketten müssen gültiges UTF-8 sein, Byte-Strings mit Werten ab 0x80 lassen sich nicht übertragen.
     *
     * @param string $Parameter AT-Kommando des Parameters.
     *
     * @return string Wert als Byte-String. Im Fehlerfall erhält der Aufrufer false (Fehlermeldung).
     */
    public function ReadParameter(string $Parameter): string
    {
        $this->LogMessage(sprintf($this->Translate('%s is deprecated and will be removed in version 3.10. Use %s instead.'), 'XBEE_ReadParameter', 'XBEE_ReadParameterHex'), KL_WARNING);
        return (string) hex2bin($this->ReadParameterHex($Parameter));
    }

    //################# DATENAUSTAUSCH

    /**
     * Empfängt ein IO-Sample vom Splitter.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        if (isset($Data['Sample'])) {
            $this->ApplySample((string) hex2bin($Data['Sample']));
        }
        return '';
    }

    //################# PRIVATE

    /**
     * Liefert die gespeicherte Pin-Konfiguration.
     *
     * @return array<string, int> Pin => Modus, leer wenn sie noch nie gelesen wurde.
     */
    private function GetPinModes(): array
    {
        $PinModes = json_decode($this->ReadAttributeString(Attribute::PinModes), true);
        return is_array($PinModes) ? $PinModes : [];
    }

    /**
     * Richtet die Statusvariablen nach der Pin-Konfiguration ein. Es werden keine Variablen gelöscht.
     *
     * @param array<string, int> $PinModes  Pin => Modus.
     * @param bool               $SetValues true: Zustand der Ausgänge aus dem Modus übernehmen.
     */
    private function MaintainPinVariables(array $PinModes, bool $SetValues): void
    {
        foreach ($PinModes as $Pin => $Mode) {
            $Pin = (string) $Pin;
            switch ($Mode) {
                case PinMode::Analog:
                    // Analogeingänge gibt es nur an D0–D3, im Sample heißen sie AD0–AD3.
                    if (in_array('A' . $Pin, IOSample::AnalogPins)) {
                        $this->RegisterVariableInteger('A' . $Pin, 'A' . $Pin, self::AnalogPresentation());
                    }
                    break;
                case PinMode::DigitalInput:
                    $this->RegisterVariableBoolean($Pin, $Pin, self::InputPresentation());
                    $this->DisableAction($Pin);
                    break;
                case PinMode::OutputLow:
                case PinMode::OutputHigh:
                    $this->RegisterVariableBoolean($Pin, $Pin, self::OutputPresentation());
                    $this->EnableAction($Pin);
                    if ($SetValues) {
                        $this->SetValue($Pin, $Mode == PinMode::OutputHigh);
                    }
                    break;
                default:
                    // Deaktivierter Pin: Eine vorhandene Variable bleibt, lässt sich aber nicht mehr schalten.
                    if ($this->VariableExists($Pin)) {
                        $this->DisableAction($Pin);
                    }
                    break;
            }
        }
        if ($this->VariableExists(Variables::Supply)) {
            $this->RegisterVariableFloat(Variables::Supply, $this->Translate('Supply voltage'), self::SupplyPresentation());
        }
    }

    /**
     * Übernimmt ein IO-Sample (beginnend mit „Anzahl Samples“) in die Statusvariablen.
     * Fehlende Variablen werden angelegt, vorhandene nicht verändert.
     */
    private function ApplySample(string $Data): bool
    {
        try {
            $Sample = IOSample::Decode($Data);
        } catch (ProtocolException $Exception) {
            $this->SendDebug('Sample error', $Exception->getMessage(), 0);
            return false;
        }
        $this->SendDebug('Sample', json_encode($Sample), 0);
        foreach ($Sample['Digital'] as $Pin => $State) {
            if (!$this->VariableExists($Pin)) {
                $this->RegisterVariableBoolean($Pin, $Pin, self::InputPresentation());
            }
            $this->SetValue($Pin, $State);
        }
        foreach ($Sample['Analog'] as $Pin => $Raw) {
            if (!$this->VariableExists($Pin)) {
                $this->RegisterVariableInteger($Pin, $Pin, self::AnalogPresentation());
            }
            $this->SetValue($Pin, (int) round(IOSample::ToMillivolt($Raw)));
        }
        if ($Sample['Supply'] !== null) {
            $this->SetSupply($Sample['Supply']);
        }
        return true;
    }

    /**
     * Übernimmt die Versorgungsspannung (Rohwert aus IO-Sample oder %V) und legt die Variable bei Bedarf an.
     */
    private function SetSupply(int $Raw): void
    {
        if (!$this->VariableExists(Variables::Supply)) {
            $this->RegisterVariableFloat(Variables::Supply, $this->Translate('Supply voltage'), self::SupplyPresentation());
        }
        $this->SetValue(Variables::Supply, round(IOSample::ToMillivolt($Raw) / 1000, 3));
    }

    /**
     * Prüft, ob die Instanz eine Statusvariable mit diesem Ident hat.
     */
    private function VariableExists(string $Ident): bool
    {
        return (int) @$this->GetIDForIdent($Ident) > 0;
    }

    /**
     * Sendet ein AT-Kommando an den Node und gibt Fehler an den Aufrufer aus.
     *
     * @param bool $Optional true: Fehler erscheinen nur im Debug (Zusatzabfrage, die nicht jeder XBee unterstützt).
     *
     * @return ?string Wert der Antwort, null im Fehlerfall.
     */
    private function SendAtCommand(string $Command, string $Value = '', bool $Optional = false): ?string
    {
        $Fail = function (string $Text) use ($Command, $Optional): void
        {
            if ($Optional) {
                $this->SendDebug('Error ' . $Command, $Text, 0);
            } else {
                echo $Text . PHP_EOL;
            }
        };
        if (!$this->HasActiveParent()) {
            $Fail($this->Translate('Instance has no active parent.'));
            return null;
        }
        // Netzwerkschlüssel erscheinen nicht im Debug.
        $Secret = in_array($Command, AtCommands::Secret);
        $this->SendDebug('Send ' . $Command, $Secret ? '' : $Value, 1);
        $Reply = Reply::Decode($this->SendDataToParent(json_encode([
            'DataID'  => GUID::DeviceToParent,
            'Command' => $Command,
            'Value'   => bin2hex($Value)
        ])));
        if ($Reply === null) {
            $Fail($this->Translate('No response from parent.'));
            return null;
        }
        if (isset($Reply['Error'])) {
            $Fail($Reply['Error']);
            return null;
        }
        if ($Reply['Status'] != AtStatus::Ok) {
            $Fail(sprintf($this->Translate('Command %s failed: %s'), $Command, $this->Translate(AtStatus::ToString($Reply['Status']))));
            return null;
        }
        $this->SendDebug('Response ' . $Command, $Secret ? '' : $Reply['Value'], 1);
        return $Reply['Value'];
    }

    /** Darstellung eines digitalen Eingangs. */
    private static function InputPresentation(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION];
    }

    /** Darstellung eines digitalen Ausgangs. */
    private static function OutputPresentation(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH];
    }

    /** Darstellung eines Analogeingangs (mV). */
    private static function AnalogPresentation(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' mV'];
    }

    /** Darstellung der Erreichbarkeit: Ja (grün) und Nein (rot). */
    private function ReachablePresentation(): array
    {
        $Options = [];
        foreach ([[false, 'No', 0xF55151], [true, 'Yes', 0x19D400]] as [$Value, $Caption, $Color]) {
            $Options[] = [
                'Value'              => $Value,
                'Caption'            => $this->Translate($Caption),
                'IconActive'         => false,
                'IconValue'          => '',
                'ColorActive'        => true,
                'ColorValue'         => $Color,
                'ContentColorActive' => false,
                'ContentColorValue'  => -1
            ];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'OPTIONS' => json_encode($Options)];
    }

    /** Darstellung der Signalstärke (dBm). */
    private static function SignalPresentation(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' dBm'];
    }

    /** Darstellung der Versorgungsspannung (V). */
    private static function SupplyPresentation(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' V', 'DIGITS' => 2];
    }
}

/** @} */
