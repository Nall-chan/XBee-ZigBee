<?php

declare(strict_types=1);

/**
 * @addtogroup xbeezigbee
 * @{
 *
 * @package       XBeeZigBee
 * @file          XBeeProtocol.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2015-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       3.0
 *
 * Protokoll der XBee ZigBee API (Digi 90002002) ohne Abhängigkeit zu Symcon.
 * Alle Adressen und Nutzdaten sind Byte-Strings.
 */

namespace XBeeZigBee;

/**
 * Typen der API-Frames.
 */
class FrameType
{
    public const AtCommand = 0x08;
    public const TransmitRequest = 0x10;
    public const ExplicitTransmitRequest = 0x11;
    public const RemoteAtCommand = 0x17;
    public const AtCommandResponse = 0x88;
    public const ModemStatus = 0x8A;
    public const TransmitStatus = 0x8B;
    public const ReceivePacket = 0x90;
    public const ExplicitReceivePacket = 0x91;
    public const IOSample = 0x92;
    public const NodeIdentification = 0x95;
    public const RemoteAtCommandResponse = 0x97;

    private const Names = [
        self::AtCommand                => 'AT Command',
        self::TransmitRequest          => 'Transmit Request',
        self::ExplicitTransmitRequest  => 'Explicit Transmit Request',
        self::RemoteAtCommand          => 'Remote AT Command',
        self::AtCommandResponse        => 'AT Command Response',
        self::ModemStatus              => 'Modem Status',
        self::TransmitStatus           => 'Transmit Status',
        self::ReceivePacket            => 'Receive Packet',
        self::ExplicitReceivePacket    => 'Explicit Receive Packet',
        self::IOSample                 => 'IO Sample',
        self::NodeIdentification       => 'Node Identification',
        self::RemoteAtCommandResponse  => 'Remote AT Command Response'
    ];

    /**
     * Liefert den Klartext zu einem Frame-Typ.
     */
    public static function ToString(int $Type): string
    {
        return self::Names[$Type] ?? sprintf('0x%02X', $Type);
    }
}

/**
 * Status einer Antwort auf ein (Remote) AT-Kommando.
 */
class AtStatus
{
    public const Ok = 0x00;
    public const Error = 0x01;
    public const InvalidCommand = 0x02;
    public const InvalidParameter = 0x03;
    public const TransmissionFailure = 0x04;

    private const Names = [
        self::Ok                  => 'OK',
        self::Error               => 'Error',
        self::InvalidCommand      => 'Invalid command',
        self::InvalidParameter    => 'Invalid parameter',
        self::TransmissionFailure => 'Transmission failure',
        0x0B                      => 'No secure session',
        0x0C                      => 'Encryption error',
        0x0D                      => 'Command was sent insecurely'
    ];

    public static function ToString(int $Status): string
    {
        return self::Names[$Status] ?? sprintf('0x%02X', $Status);
    }
}

/**
 * Zustellstatus eines Transmit Request (Frame 0x8B).
 */
class DeliveryStatus
{
    public const Success = 0x00;
    public const AddressNotFound = 0x24;

    private const Names = [
        0x00 => 'Success',
        0x01 => 'MAC ACK failure',
        0x02 => 'CCA failure',
        0x03 => 'Indirect message unrequested',
        0x15 => 'Invalid destination endpoint',
        0x21 => 'Network ACK failure',
        0x22 => 'Not joined to network',
        0x23 => 'Self-addressed',
        0x24 => 'Address not found',
        0x25 => 'Route not found',
        0x26 => 'Broadcast source failed to hear a neighbor relay the message',
        0x2B => 'Invalid binding table index',
        0x2C => 'Resource error',
        0x2D => 'Attempted broadcast with APS transmission',
        0x2E => 'Attempted unicast with APS transmission, but EE=0',
        0x31 => 'Internal resource error',
        0x32 => 'Resource error',
        0x34 => 'No secure session connection',
        0x35 => 'Encryption failure',
        0x74 => 'Data payload too large',
        0x75 => 'Indirect message unrequested'
    ];

    public static function ToString(int $Status): string
    {
        return self::Names[$Status] ?? sprintf('0x%02X', $Status);
    }
}

/**
 * Modem-Status (Frame 0x8A).
 */
class ModemStatus
{
    public const Names = [
        0x00 => 'Hardware reset',
        0x01 => 'Watchdog timer reset',
        0x02 => 'Joined network',
        0x03 => 'Disassociated',
        0x04 => 'Config error / sync lost',
        0x05 => 'Coordinator realignment',
        0x06 => 'Coordinator started',
        0x07 => 'Network security key was updated',
        0x0B => 'Network woke up',
        0x0C => 'Network went to sleep',
        0x0D => 'Voltage supply limit exceeded',
        0x11 => 'Modem configuration changed while join in progress',
        0x80 => 'Stack error'
    ];

    public static function ToString(int $Status): string
    {
        return self::Names[$Status] ?? sprintf('0x%02X', $Status);
    }
}

/**
 * Bits der Empfangsoptionen (Frames 0x90, 0x92, 0x95).
 */
class ReceiveOption
{
    public const Acknowledged = 0x01;
    public const Broadcast = 0x02;
    public const ApsEncrypted = 0x20;
    public const FromEndDevice = 0x40;
}

/**
 * Feste Adressen.
 */
class Address
{
    /** 16-Bit-Adresse unbekannt bzw. nicht verwendet. */
    public const Unknown16 = "\xFF\xFE";
    /** 16-Bit-Adresse im Transmit Status, wenn die Zustellung fehlschlug. */
    public const Failed16 = "\xFF\xFD";
    /** 64-Bit-Adresse für Broadcast. */
    public const Broadcast64 = "\x00\x00\x00\x00\x00\x00\xFF\xFF";
}

/**
 * Fehler beim Dekodieren eines Frames.
 */
class ProtocolException extends \RuntimeException
{
}

/**
 * Ein API-Frame: Typ und Daten (alles nach dem Typ-Byte, ohne Prüfsumme).
 */
class Frame
{
    public const Delimiter = "\x7E";

    private const Unescaped = ["\x7D", "\x7E", "\x11", "\x13"];
    private const Escaped = ["\x7D\x5D", "\x7D\x5E", "\x7D\x31", "\x7D\x33"];

    public int $Type;
    public string $Data;

    public function __construct(int $Type, string $Data = '')
    {
        $this->Type = $Type;
        $this->Data = $Data;
    }

    /**
     * Liefert den Byte-String für die serielle Schnittstelle.
     *
     * @param bool $Escape true für API-Modus 2 (AP=2, maskierte Zeichen).
     */
    public function ToBytes(bool $Escape): string
    {
        $Payload = chr($this->Type) . $this->Data;
        $Length = strlen($Payload);
        $Body = chr($Length >> 8) . chr($Length & 0xFF) . $Payload . chr(self::Checksum($Payload));
        if ($Escape) {
            // 0x7D zuerst, damit die eingefügten Maskierungszeichen nicht erneut maskiert werden.
            $Body = str_replace(self::Unescaped, self::Escaped, $Body);
        }
        return self::Delimiter . $Body;
    }

    /**
     * Prüfsumme über Typ und Daten.
     */
    public static function Checksum(string $Payload): int
    {
        return 0xFF - (array_sum(unpack('C*', $Payload) ?: []) & 0xFF);
    }

    /**
     * Entfernt die Maskierung des API-Modus 2. Ein einzelnes 0x7D am Ende bleibt unverarbeitet.
     *
     * @param bool $Incomplete Wird true, wenn die Daten mit einem offenen Maskierungszeichen enden.
     */
    public static function Unescape(string $Data, ?bool &$Incomplete = null): string
    {
        $Incomplete = false;
        $Result = '';
        $Length = strlen($Data);
        for ($i = 0; $i < $Length; $i++) {
            if ($Data[$i] === "\x7D") {
                if ($i + 1 >= $Length) {
                    $Incomplete = true;
                    break;
                }
                $Result .= chr(ord($Data[++$i]) ^ 0x20);
                continue;
            }
            $Result .= $Data[$i];
        }
        return $Result;
    }
}

/**
 * Ergebnis von FrameParser::Parse.
 */
class ParseResult
{
    /** @var Frame[] Vollständig empfangene Frames. */
    public array $Frames = [];
    /** @var string Unvollständiger Rest, der mit den nächsten Daten erneut übergeben wird. */
    public string $Rest = '';
    /** @var string[] Fehler (verworfene Daten), nur zur Diagnose. */
    public array $Errors = [];
}

/**
 * Zerlegt den Datenstrom der seriellen Schnittstelle in Frames.
 */
class FrameParser
{
    /** Größte angenommene Länge (Typ + Daten). Größere Werte gelten als verlorene Synchronisation. */
    public const MaxLength = 512;

    /**
     * @param string $Stream  Rest des letzten Aufrufs gefolgt von den neuen Daten.
     * @param bool   $Escaped true für API-Modus 2.
     */
    public static function Parse(string $Stream, bool $Escaped): ParseResult
    {
        $Result = new ParseResult();
        $Offset = 0;
        $Total = strlen($Stream);
        while ($Offset < $Total) {
            $Start = strpos($Stream, Frame::Delimiter, $Offset);
            if ($Start === false) {
                $Result->Errors[] = 'Data without start delimiter: ' . bin2hex(substr($Stream, $Offset));
                break;
            }
            if ($Start > $Offset) {
                $Result->Errors[] = 'Data before start delimiter: ' . bin2hex(substr($Stream, $Offset, $Start - $Offset));
            }
            if ($Escaped) {
                // Im Modus 2 ist jedes 0x7E ein Startzeichen, der Frame endet spätestens am nächsten.
                $Next = strpos($Stream, Frame::Delimiter, $Start + 1);
                $Raw = ($Next === false) ? substr($Stream, $Start + 1) : substr($Stream, $Start + 1, $Next - $Start - 1);
                $Body = Frame::Unescape($Raw, $OpenEscape);
                $IsLast = ($Next === false);
            } else {
                $Next = false;
                $Body = substr($Stream, $Start + 1);
                $IsLast = true;
            }
            $Length = (strlen($Body) >= 2) ? ((ord($Body[0]) << 8) | ord($Body[1])) : -1;
            if (($Length === 0) || ($Length > self::MaxLength)) {
                $Result->Errors[] = 'Invalid length ' . $Length;
                $Offset = $Start + 1;
                continue;
            }
            if (($Length < 0) || (strlen($Body) < $Length + 3)) {
                if ($IsLast) {
                    // Frame ist noch nicht vollständig: aufheben.
                    $Result->Rest = substr($Stream, $Start);
                    return $Result;
                }
                $Result->Errors[] = 'Truncated frame: ' . bin2hex($Raw);
                $Offset = $Next;
                continue;
            }
            $Payload = substr($Body, 2, $Length);
            if (Frame::Checksum($Payload) !== ord($Body[$Length + 2])) {
                $Result->Errors[] = 'Checksum error: ' . bin2hex(substr($Body, 0, $Length + 3));
                $Offset = $Escaped ? (($Next === false) ? $Total : $Next) : $Start + 1;
                continue;
            }
            $Result->Frames[] = new Frame(ord($Payload[0]), substr($Payload, 1));
            if ($Escaped) {
                if (strlen($Body) > $Length + 3) {
                    $Result->Errors[] = 'Data after frame: ' . bin2hex(substr($Body, $Length + 3));
                }
                $Offset = ($Next === false) ? $Total : $Next;
            } else {
                $Offset = $Start + 1 + $Length + 3;
            }
        }
        return $Result;
    }
}

/**
 * Erzeugt die Frames für Anfragen an den Coordinator.
 */
class Request
{
    /** Remote-AT-Option: Änderung sofort anwenden. */
    public const ApplyChanges = 0x02;

    /**
     * AT-Kommando an den Coordinator.
     *
     * @param int    $FrameID 1–255, 0 = keine Antwort.
     * @param string $Command Zwei Zeichen.
     * @param string $Value   Leer = Parameter lesen.
     */
    public static function AtCommand(int $FrameID, string $Command, string $Value = ''): Frame
    {
        return new Frame(FrameType::AtCommand, chr($FrameID) . $Command . $Value);
    }

    /**
     * AT-Kommando an einen entfernten Node.
     */
    public static function RemoteAtCommand(int $FrameID, string $Addr64, string $Addr16, string $Command, string $Value = '', int $Options = self::ApplyChanges): Frame
    {
        return new Frame(FrameType::RemoteAtCommand, chr($FrameID) . $Addr64 . $Addr16 . chr($Options) . $Command . $Value);
    }

    /**
     * Nutzdaten an die serielle Schnittstelle eines entfernten Node.
     */
    public static function Transmit(int $FrameID, string $Addr64, string $Addr16, string $Payload, int $BroadcastRadius = 0, int $Options = 0): Frame
    {
        return new Frame(FrameType::TransmitRequest, chr($FrameID) . $Addr64 . $Addr16 . chr($BroadcastRadius) . chr($Options) . $Payload);
    }
}

/**
 * Dekodiert die Daten empfangener Frames in Arrays.
 */
/**
 * Kennungen der Digi-eigenen Daten in einem Explicit Receive Indicator (0x91).
 */
class Explicit
{
    /** Profil der Digi-Anwendungen. */
    public const DigiProfile = 0xC105;
    /** Endpunkt für Daten der seriellen Schnittstelle und IO-Samples. */
    public const DataEndpoint = 0xE8;
    /** Cluster: Daten der seriellen Schnittstelle (entspricht Frame 0x90). */
    public const ClusterData = 0x0011;
    /** Cluster: IO-Sample (entspricht Frame 0x92). */
    public const ClusterIOSample = 0x0092;
    /** Cluster: Node meldet sich (entspricht Frame 0x95). */
    public const ClusterNodeIdentification = 0x0095;
}

class Response
{
    /**
     * FrameID eines Antwort-Frames (0x88, 0x8B, 0x97), sonst 0.
     */
    public static function FrameID(Frame $Frame): int
    {
        switch ($Frame->Type) {
            case FrameType::AtCommandResponse:
            case FrameType::TransmitStatus:
            case FrameType::RemoteAtCommandResponse:
                self::Need($Frame, 1);
                return ord($Frame->Data[0]);
        }
        return 0;
    }

    /**
     * @return array{FrameID: int, Command: string, Status: int, Value: string}
     */
    public static function AtCommand(Frame $Frame): array
    {
        self::Need($Frame, 4, FrameType::AtCommandResponse);
        return [
            'FrameID' => ord($Frame->Data[0]),
            'Command' => substr($Frame->Data, 1, 2),
            'Status'  => ord($Frame->Data[3]),
            'Value'   => substr($Frame->Data, 4)
        ];
    }

    /**
     * @return array{FrameID: int, Addr64: string, Addr16: string, Command: string, Status: int, Value: string}
     */
    public static function RemoteAtCommand(Frame $Frame): array
    {
        self::Need($Frame, 14, FrameType::RemoteAtCommandResponse);
        return [
            'FrameID' => ord($Frame->Data[0]),
            'Addr64'  => substr($Frame->Data, 1, 8),
            'Addr16'  => substr($Frame->Data, 9, 2),
            'Command' => substr($Frame->Data, 11, 2),
            'Status'  => ord($Frame->Data[13]),
            'Value'   => substr($Frame->Data, 14)
        ];
    }

    /**
     * Addr16 ist Address::Failed16, wenn die Zustellung fehlschlug.
     *
     * @return array{FrameID: int, Addr16: string, Retries: int, Delivery: int, Discovery: int}
     */
    public static function TransmitStatus(Frame $Frame): array
    {
        self::Need($Frame, 6, FrameType::TransmitStatus);
        return [
            'FrameID'   => ord($Frame->Data[0]),
            'Addr16'    => substr($Frame->Data, 1, 2),
            'Retries'   => ord($Frame->Data[3]),
            'Delivery'  => ord($Frame->Data[4]),
            'Discovery' => ord($Frame->Data[5])
        ];
    }

    /**
     * @return array{Addr64: string, Addr16: string, Options: int, Payload: string}
     */
    public static function ReceivePacket(Frame $Frame): array
    {
        self::Need($Frame, 11, FrameType::ReceivePacket);
        return [
            'Addr64'  => substr($Frame->Data, 0, 8),
            'Addr16'  => substr($Frame->Data, 8, 2),
            'Options' => ord($Frame->Data[10]),
            'Payload' => substr($Frame->Data, 11)
        ];
    }

    /**
     * Explicit Receive Indicator (0x91): Der XBee liefert Empfangsdaten in dieser Form, wenn AO nicht 0 ist.
     *
     * @return array{Addr64: string, Addr16: string, SourceEndpoint: int, DestinationEndpoint: int, Cluster: int, Profile: int, Options: int, Payload: string}
     */
    public static function ExplicitReceive(Frame $Frame): array
    {
        self::Need($Frame, 17, FrameType::ExplicitReceivePacket);
        return [
            'Addr64'              => substr($Frame->Data, 0, 8),
            'Addr16'              => substr($Frame->Data, 8, 2),
            'SourceEndpoint'      => ord($Frame->Data[10]),
            'DestinationEndpoint' => ord($Frame->Data[11]),
            'Cluster'             => unpack('n', substr($Frame->Data, 12, 2))[1],
            'Profile'             => unpack('n', substr($Frame->Data, 14, 2))[1],
            'Options'             => ord($Frame->Data[16]),
            'Payload'             => substr($Frame->Data, 17)
        ];
    }

    /**
     * @return array{Addr64: string, Addr16: string, Options: int, Sample: array}
     */
    public static function IOSample(Frame $Frame): array
    {
        self::Need($Frame, 15, FrameType::IOSample);
        return [
            'Addr64'  => substr($Frame->Data, 0, 8),
            'Addr16'  => substr($Frame->Data, 8, 2),
            'Options' => ord($Frame->Data[10]),
            'Sample'  => IOSample::Decode(substr($Frame->Data, 11))
        ];
    }

    /**
     * Addr64/Addr16 sind die Adressen des gemeldeten Node (Remote), nicht die des Absenders.
     *
     * @return array{Addr64: string, Addr16: string, Options: int, Name: string, Parent: string, DeviceType: int, Event: int}
     */
    public static function NodeIdentification(Frame $Frame): array
    {
        self::Need($Frame, 26, FrameType::NodeIdentification);
        $End = strpos($Frame->Data, "\x00", 21);
        if (($End === false) || (strlen($Frame->Data) < $End + 5)) {
            throw new ProtocolException('Node Identification: frame too short');
        }
        return [
            'Addr64'     => substr($Frame->Data, 13, 8),
            'Addr16'     => substr($Frame->Data, 11, 2),
            'Options'    => ord($Frame->Data[10]),
            'Name'       => substr($Frame->Data, 21, $End - 21),
            'Parent'     => substr($Frame->Data, $End + 1, 2),
            'DeviceType' => ord($Frame->Data[$End + 3]),
            'Event'      => ord($Frame->Data[$End + 4])
        ];
    }

    /**
     * Dekodiert den Wert einer Antwort auf das AT-Kommando ND (ein Node je Antwort).
     *
     * @return array{Addr64: string, Addr16: string, Name: string, Parent: string, DeviceType: int}
     */
    public static function NodeDiscovery(string $Value): array
    {
        $End = (strlen($Value) > 10) ? strpos($Value, "\x00", 10) : false;
        if (($End === false) || (strlen($Value) < $End + 4)) {
            throw new ProtocolException('Node Discovery: value too short');
        }
        return [
            'Addr64'     => substr($Value, 2, 8),
            'Addr16'     => substr($Value, 0, 2),
            'Name'       => substr($Value, 10, $End - 10),
            'Parent'     => substr($Value, $End + 1, 2),
            'DeviceType' => ord($Value[$End + 3])
        ];
    }

    public static function ModemStatus(Frame $Frame): int
    {
        self::Need($Frame, 1, FrameType::ModemStatus);
        return ord($Frame->Data[0]);
    }

    private static function Need(Frame $Frame, int $Length, ?int $Type = null): void
    {
        if (($Type !== null) && ($Frame->Type !== $Type)) {
            throw new ProtocolException('Unexpected frame type ' . FrameType::ToString($Frame->Type));
        }
        if (strlen($Frame->Data) < $Length) {
            throw new ProtocolException(FrameType::ToString($Frame->Type) . ': frame too short');
        }
    }
}

/**
 * IO-Sample (Frame 0x92 und Antwort auf das AT-Kommando IS).
 */
class IOSample
{
    /** Bit der digitalen Kanalmaske => Name des Pins (zugleich AT-Kommando). */
    public const DigitalPins = [
        0 => 'D0', 1 => 'D1', 2 => 'D2', 3 => 'D3', 4 => 'D4', 5 => 'D5', 6 => 'D6', 7 => 'D7',
        8 => 'D8', 9 => 'D9', 10 => 'P0', 11 => 'P1', 12 => 'P2', 13 => 'P3', 14 => 'P4'
    ];

    /** Bit der analogen Kanalmaske => Name. */
    public const AnalogPins = [0 => 'AD0', 1 => 'AD1', 2 => 'AD2', 3 => 'AD3'];

    /** Bit der analogen Kanalmaske für die Versorgungsspannung. */
    public const SupplyBit = 7;

    /** Referenzspannung der Analogeingänge in mV (Rohwert 0x3FF). */
    public const ReferenceMillivolt = 1200;

    /**
     * Dekodiert ein Sample, beginnend mit dem Byte „Anzahl Samples“.
     * Die zwei Bytes der Digitalwerte fehlen, wenn kein digitaler Kanal aktiv ist.
     *
     * @return array{Digital: array<string, bool>, Analog: array<string, int>, Supply: ?int} Analog und Supply sind Rohwerte.
     */
    public static function Decode(string $Data): array
    {
        if (strlen($Data) < 4) {
            throw new ProtocolException('IO Sample: data too short');
        }
        $DigitalMask = (ord($Data[1]) << 8) | ord($Data[2]);
        $AnalogMask = ord($Data[3]);
        $Offset = 4;
        $Result = ['Digital' => [], 'Analog' => [], 'Supply' => null];
        if ($DigitalMask !== 0) {
            $Values = self::Word($Data, $Offset);
            $Offset += 2;
            foreach (self::DigitalPins as $Bit => $Name) {
                if ($DigitalMask & (1 << $Bit)) {
                    $Result['Digital'][$Name] = (bool) ($Values & (1 << $Bit));
                }
            }
        }
        foreach (self::AnalogPins as $Bit => $Name) {
            if ($AnalogMask & (1 << $Bit)) {
                $Result['Analog'][$Name] = self::Word($Data, $Offset);
                $Offset += 2;
            }
        }
        if ($AnalogMask & (1 << self::SupplyBit)) {
            $Result['Supply'] = self::Word($Data, $Offset);
        }
        return $Result;
    }

    /**
     * Rechnet einen Rohwert in mV um (Digi: Rohwert * 1200 mV / 1023).
     * Annahme: Die Versorgungsspannung nutzt dieselbe Skalierung (wie beim AT-Kommando %V), an Hardware noch nicht geprüft.
     */
    public static function ToMillivolt(int $Raw): float
    {
        return $Raw * self::ReferenceMillivolt / 1023;
    }

    private static function Word(string $Data, int $Offset): int
    {
        if (strlen($Data) < $Offset + 2) {
            throw new ProtocolException('IO Sample: data too short');
        }
        return (ord($Data[$Offset]) << 8) | ord($Data[$Offset + 1]);
    }
}

/**
 * Ein Node des ZigBee-Netzwerks.
 */
class Node
{
    public const Coordinator = 0;
    public const Router = 1;
    public const EndDevice = 2;
    /** Englische Bezeichnungen der Typen, Schlüssel für die Übersetzung. */
    public const TypeNames = [
        self::Coordinator => 'Coordinator',
        self::Router      => 'Router',
        self::EndDevice   => 'End device'
    ];

    public string $Addr64;
    public string $Addr16;
    public string $Name;
    public int $DeviceType;
    public string $Parent;

    public function __construct(string $Addr64, string $Addr16 = Address::Unknown16, string $Name = '', int $DeviceType = -1, string $Parent = Address::Unknown16)
    {
        $this->Addr64 = $Addr64;
        $this->Addr16 = $Addr16;
        $this->Name = $Name;
        $this->DeviceType = $DeviceType;
        $this->Parent = $Parent;
    }
}

/**
 * Liste der bekannten Nodes. Schlüssel ist die 64-Bit-Adresse, da sich Name und 16-Bit-Adresse ändern können.
 */
class NodeList
{
    /** @var array<string, Node> */
    private array $Items = [];

    /**
     * Fügt einen Node hinzu oder ersetzt ihn (gleiche 64-Bit-Adresse).
     */
    public function Update(Node $Node): void
    {
        $this->Items[bin2hex($Node->Addr64)] = $Node;
    }

    /**
     * Führt die 16-Bit-Adresse eines bekannten Node nach (z. B. nach erneutem Beitritt).
     *
     * @return ?Node Der Node oder null, wenn die 64-Bit-Adresse unbekannt ist.
     */
    public function Touch(string $Addr64, string $Addr16): ?Node
    {
        $Node = $this->GetByAddr64($Addr64);
        if (($Node !== null) && ($Addr16 !== Address::Unknown16) && ($Addr16 !== Address::Failed16)) {
            $Node->Addr16 = $Addr16;
        }
        return $Node;
    }

    public function Remove(string $Addr64): void
    {
        unset($this->Items[bin2hex($Addr64)]);
    }

    public function GetByAddr64(string $Addr64): ?Node
    {
        return $this->Items[bin2hex($Addr64)] ?? null;
    }

    /**
     * Liefert den Node mit diesem Namen. Bei mehreren Nodes mit gleichem Namen den zuerst gefundenen.
     */
    public function GetByName(string $Name): ?Node
    {
        foreach ($this->Items as $Node) {
            if ($Node->Name === $Name) {
                return $Node;
            }
        }
        return null;
    }

    /**
     * @return Node[]
     */
    public function GetAll(): array
    {
        return array_values($this->Items);
    }
}

/** @} */
