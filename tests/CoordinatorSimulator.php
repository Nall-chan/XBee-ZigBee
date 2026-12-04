<?php

declare(strict_types=1);

namespace XBeeZigBee\Tests;

use XBeeZigBee\Address;
use XBeeZigBee\AtStatus;
use XBeeZigBee\DeliveryStatus;
use XBeeZigBee\Frame;
use XBeeZigBee\FrameParser;
use XBeeZigBee\FrameType;
use XBeeZigBee\IOSample;
use XBeeZigBee\Node;

include_once __DIR__ . '/../libs/XBeeProtocol.php';

/**
 * Ein simulierter Node (Coordinator oder entfernter Node) mit seinen AT-Parametern.
 */
class SimulatedNode
{
    public string $Addr64;
    public string $Addr16;
    public int $DeviceType;
    public string $Parent;
    /** @var array<string, string> AT-Parameter als Byte-Strings. */
    public array $Parameters = [];
    /** @var array<string, bool> Pegel der digitalen Eingänge (Pin-Modus 3). */
    public array $DigitalInputs = [];
    /** @var array<string, int> Rohwerte der Analogeingänge (Pin-Modus 2), Schlüssel AD0–AD3. */
    public array $AnalogInputs = [];
    /** @var ?int Rohwert der Versorgungsspannung, null = nicht im Sample enthalten. */
    public ?int $Supply = null;
    /** @var string[] Per Transmit Request empfangene Nutzdaten. */
    public array $Received = [];
    /** @var string[] Ausgeführte Kommandos ohne Wert (WR, AC). */
    public array $Executed = [];
    /** @var bool false = Node antwortet nicht (ausgeschaltet oder außer Reichweite). */
    public bool $Online = true;

    public function __construct(string $Addr64, string $Addr16, string $Name, int $DeviceType = Node::Router, string $Parent = Address::Unknown16)
    {
        $this->Addr64 = $Addr64;
        $this->Addr16 = $Addr16;
        $this->DeviceType = $DeviceType;
        $this->Parent = $Parent;
        $this->Parameters = [
            'NI' => $Name,
            'SH' => substr($Addr64, 0, 4),
            'SL' => substr($Addr64, 4, 4),
            'MY' => $Addr16,
            'DB' => "\x28",
            '%V' => "\x0A\xD0"
        ];
    }

    public function Name(): string
    {
        return $this->Parameters['NI'];
    }

    /**
     * Baut das Sample aus der Pin-Konfiguration (wie Antwort auf IS, beginnend mit „Anzahl Samples“).
     *
     * @return ?string null, wenn kein Pin als Ein- oder Ausgang konfiguriert ist (der XBee meldet dann ERROR).
     */
    public function Sample(): ?string
    {
        $DigitalMask = 0;
        $DigitalValues = 0;
        foreach (IOSample::DigitalPins as $Bit => $Pin) {
            $Mode = ord($this->Parameters[$Pin] ?? "\x00");
            if (($Mode < 3) || ($Mode > 5)) {
                continue;
            }
            $DigitalMask |= 1 << $Bit;
            $High = ($Mode == 3) ? ($this->DigitalInputs[$Pin] ?? false) : ($Mode == 5);
            if ($High) {
                $DigitalValues |= 1 << $Bit;
            }
        }
        $AnalogMask = 0;
        $AnalogValues = '';
        foreach (IOSample::AnalogPins as $Bit => $Name) {
            if (ord($this->Parameters['D' . $Bit] ?? "\x00") == 2) {
                $AnalogMask |= 1 << $Bit;
                $AnalogValues .= pack('n', $this->AnalogInputs[$Name] ?? 0);
            }
        }
        if ($this->Supply !== null) {
            $AnalogMask |= 1 << IOSample::SupplyBit;
            $AnalogValues .= pack('n', $this->Supply);
        }
        if (($DigitalMask == 0) && ($AnalogMask == 0)) {
            return null;
        }
        return "\x01" . pack('n', $DigitalMask) . chr($AnalogMask) . (($DigitalMask != 0) ? pack('n', $DigitalValues) : '') . $AnalogValues;
    }
}

/**
 * Simuliert einen XBee-Coordinator im API-Modus samt Netzwerk an der seriellen Schnittstelle.
 * Bildet nur das Protokoll nach, kein Zeitverhalten, keinen Schlaf der EndDevices und keine Funkfehler.
 */
class CoordinatorSimulator
{
    public SimulatedNode $Local;
    /** @var SimulatedNode[] */
    public array $Nodes = [];
    /** @var Frame[] Alle empfangenen Anfragen. */
    public array $Requests = [];
    /** @var bool true = Empfangsdaten als Explicit Receive Indicator 0x91 (AO = 1). */
    public bool $Explicit = false;
    /** @var bool true = Anfragen werden gezählt, aber nicht beantwortet (Zeitüberschreitung). */
    public bool $Silent = false;

    private bool $Escaped;
    private string $Buffer = '';

    public function __construct(bool $Escaped = false, string $Addr64 = "\x00\x13\xA2\x00\x40\x00\x00\x01", string $Name = 'COORD')
    {
        $this->Escaped = $Escaped;
        $this->Local = new SimulatedNode($Addr64, "\x00\x00", $Name, Node::Coordinator);
        $this->Local->Parameters['AP'] = $Escaped ? "\x02" : "\x01";
    }

    public function AddNode(SimulatedNode $Node): SimulatedNode
    {
        $this->Nodes[] = $Node;
        return $Node;
    }

    /**
     * Nimmt Bytes der seriellen Schnittstelle entgegen und liefert die Antwort-Bytes.
     */
    public function Write(string $Bytes): string
    {
        $Result = FrameParser::Parse($this->Buffer . $Bytes, $this->Escaped);
        $this->Buffer = $Result->Rest;
        $Reply = '';
        foreach ($Result->Frames as $Frame) {
            $this->Requests[] = $Frame;
            if ($this->Silent) {
                continue;
            }
            foreach ($this->Handle($Frame) as $Answer) {
                $Reply .= $Answer->ToBytes($this->Escaped);
            }
        }
        return $Reply;
    }

    /** Unaufgeforderter Frame: Modem-Status. */
    public function ModemStatus(int $Status): string
    {
        return (new Frame(FrameType::ModemStatus, chr($Status)))->ToBytes($this->Escaped);
    }

    /** Unaufgeforderter Frame: Nutzdaten von der seriellen Schnittstelle eines Node. */
    public function ReceivePacket(SimulatedNode $Node, string $Payload, int $Options = 0x01): string
    {
        if ($this->Explicit) {
            return $this->ExplicitFrame($Node, 0x0011, $Options, $Payload);
        }
        return (new Frame(FrameType::ReceivePacket, $Node->Addr64 . $Node->Addr16 . chr($Options) . $Payload))->ToBytes($this->Escaped);
    }

    /** Unaufgeforderter Frame: IO-Sample eines Node (IR oder IC). */
    public function IOSample(SimulatedNode $Node): string
    {
        if ($this->Explicit) {
            return $this->ExplicitFrame($Node, 0x0092, 0x01, (string) $Node->Sample());
        }
        return (new Frame(FrameType::IOSample, $Node->Addr64 . $Node->Addr16 . "\x01" . (string) $Node->Sample()))->ToBytes($this->Escaped);
    }

    /** Unaufgeforderter Frame: Node meldet sich (Beitritt, Taster). */
    public function NodeIdentification(SimulatedNode $Node, int $Event = 2): string
    {
        $Info = $Node->Addr16 . $Node->Addr64 . $Node->Name() . "\x00"
            . $Node->Parent . chr($Node->DeviceType) . chr($Event) . "\xC1\x05\x10\x1E";
        if ($this->Explicit) {
            // Annahme: Die Nutzdaten entsprechen dem Frame 0x95 ab der Adresse des gemeldeten Node.
            return $this->ExplicitFrame($Node, 0x0095, 0x02, $Info);
        }
        return (new Frame(FrameType::NodeIdentification, $Node->Addr64 . $Node->Addr16 . "\x02" . $Info))->ToBytes($this->Escaped);
    }

    /** Unaufgeforderter Frame: Explicit Receive Indicator mit beliebigem Profil, Cluster und Endpunkt. */
    public function ExplicitFrame(SimulatedNode $Node, int $Cluster, int $Options, string $Payload, int $Profile = 0xC105, int $Endpoint = 0xE8): string
    {
        $Data = $Node->Addr64 . $Node->Addr16 . chr($Endpoint) . chr($Endpoint) . pack('n', $Cluster) . pack('n', $Profile) . chr($Options) . $Payload;
        return (new Frame(FrameType::ExplicitReceivePacket, $Data))->ToBytes($this->Escaped);
    }

    /**
     * @return Frame[]
     */
    private function Handle(Frame $Frame): array
    {
        $FrameID = ord($Frame->Data[0] ?? "\x00");
        switch ($Frame->Type) {
            case FrameType::AtCommand:
                $Command = substr($Frame->Data, 1, 2);
                $Value = substr($Frame->Data, 3);
                if ($Command == 'ND') {
                    $Answers = [];
                    foreach ($this->Nodes as $Node) {
                        // Mit einem Namen als Wert antwortet nur der Node mit diesem Node Identifier.
                        if ($Node->Online && (($Value === '') || ($Value === $Node->Name()))) {
                            $Data = $Node->Addr16 . $Node->Addr64 . $Node->Name() . "\x00" . $Node->Parent . chr($Node->DeviceType) . "\x00\xC1\x05\x10\x1E";
                            $Answers[] = new Frame(FrameType::AtCommandResponse, chr($FrameID) . 'ND' . chr(AtStatus::Ok) . $Data);
                        }
                    }
                    return ($FrameID == 0) ? [] : $Answers;
                }
                [$Status, $Result] = $this->Execute($this->Local, $Command, $Value);
                return ($FrameID == 0) ? [] : [new Frame(FrameType::AtCommandResponse, chr($FrameID) . $Command . chr($Status) . $Result)];
            case FrameType::RemoteAtCommand:
                $Addr64 = substr($Frame->Data, 1, 8);
                $Command = substr($Frame->Data, 12, 2);
                $Node = $this->Find($Addr64);
                if ($Node === null) {
                    $Head = chr($FrameID) . $Addr64 . Address::Unknown16 . $Command;
                    return ($FrameID == 0) ? [] : [new Frame(FrameType::RemoteAtCommandResponse, $Head . chr(AtStatus::TransmissionFailure))];
                }
                [$Status, $Result] = $this->Execute($Node, $Command, substr($Frame->Data, 14));
                return ($FrameID == 0) ? [] : [new Frame(FrameType::RemoteAtCommandResponse, chr($FrameID) . $Node->Addr64 . $Node->Addr16 . $Command . chr($Status) . $Result)];
            case FrameType::TransmitRequest:
                if (substr($Frame->Data, 1, 8) === Address::Broadcast64) {
                    // Ein Broadcast erreicht alle Nodes, der Status nennt keine 16-Bit-Adresse.
                    foreach ($this->Nodes as $Node) {
                        $Node->Received[] = substr($Frame->Data, 13);
                    }
                    return ($FrameID == 0) ? [] : [new Frame(FrameType::TransmitStatus, chr($FrameID) . Address::Unknown16 . "\x00" . chr(DeliveryStatus::Success) . "\x00")];
                }
                $Node = $this->Find(substr($Frame->Data, 1, 8));
                if ($Node === null) {
                    return ($FrameID == 0) ? [] : [new Frame(FrameType::TransmitStatus, chr($FrameID) . Address::Failed16 . "\x00" . chr(DeliveryStatus::AddressNotFound) . "\x01")];
                }
                $Node->Received[] = substr($Frame->Data, 13);
                return ($FrameID == 0) ? [] : [new Frame(FrameType::TransmitStatus, chr($FrameID) . $Node->Addr16 . "\x00" . chr(DeliveryStatus::Success) . "\x00")];
        }
        return [];
    }

    /**
     * Führt ein AT-Kommando auf einem Node aus.
     *
     * @return array{0: int, 1: string} Status und Wert.
     */
    private function Execute(SimulatedNode $Node, string $Command, string $Value): array
    {
        if ($Command == 'IS') {
            $Sample = $Node->Sample();
            return ($Sample === null) ? [AtStatus::Error, ''] : [AtStatus::Ok, $Sample];
        }
        if (in_array($Command, ['WR', 'AC'])) {
            $Node->Executed[] = $Command;
            return [($Value === '') ? AtStatus::Ok : AtStatus::InvalidParameter, ''];
        }
        if ($Value !== '') {
            $Node->Parameters[$Command] = $Value;
            return [AtStatus::Ok, ''];
        }
        if (isset($Node->Parameters[$Command])) {
            return [AtStatus::Ok, $Node->Parameters[$Command]];
        }
        if (isset(array_flip(IOSample::DigitalPins)[$Command])) {
            return [AtStatus::Ok, "\x00"];
        }
        return [AtStatus::InvalidCommand, ''];
    }

    private function Find(string $Addr64): ?SimulatedNode
    {
        foreach ($this->Nodes as $Node) {
            if (($Node->Addr64 === $Addr64) && $Node->Online) {
                return $Node;
            }
        }
        return null;
    }
}
