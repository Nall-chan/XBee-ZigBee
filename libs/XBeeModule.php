<?php

declare(strict_types=1);

/**
 * @addtogroup xbeezigbee
 * @{
 *
 * @package       XBeeZigBee
 * @file          XBeeModule.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2015-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       3.0
 *
 * Gemeinsame Konstanten und Hilfsfunktionen der Module.
 */

namespace XBeeZigBee;

require_once __DIR__ . '/XBeeProtocol.php';

/**
 * GUIDs der Module und des Datenaustausches.
 */
class GUID
{
    public const SerialPort = '{6DC3D946-0D31-450F-A8C6-C42DB8D7D4F1}';
    public const Gateway = '{B92E4FAA-1754-4FDC-8F7F-957C65A7ABB8}';
    public const Splitter = '{61051B08-5B92-472B-AFB2-6D971D9B99EE}';
    public const Device = '{68468B6F-DC2B-4A04-83A5-DA072651E4B5}';
    public const Configurator = '{D9DE39E1-E9DA-4DF7-BE6A-A64A35BE4B63}';

    /** Byte-Strom zum IO bzw. vom Kind des Splitters (Simple TX). */
    public const SerialTX = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';
    /** Byte-Strom vom IO bzw. zum Kind des Splitters (Simple RX). */
    public const SerialRX = '{018EF6B5-AB94-40C6-AA53-46943E824ACF}';
    /** Gateway an Splitter: Daten eines Node. */
    public const GatewayToSplitter = '{0C541DDF-CE0F-4113-A76F-B4836015212B}';
    /** Splitter an Gateway: Anfrage an einen Node. */
    public const SplitterToGateway = '{5971FB22-3F96-45AE-916F-AE3AC8CA8782}';
    /** Device an Gateway oder Splitter: AT-Kommando. */
    public const DeviceToParent = '{C2813FBB-CBA1-4A92-8896-C8BC32A82BA4}';
    /** Splitter an Device: IO-Sample. */
    public const ParentToDevice = '{A245A1A6-2618-47B2-AF49-0EDCAB93CCD0}';
    /** Konfigurator an Gateway: Liste der bekannten Nodes abfragen. */
    public const ConfiguratorToGateway = '{A66E7B07-4A83-4D67-B7CF-550917DDC036}';
    /** Gateway an Konfigurator: geänderte Liste der bekannten Nodes. */
    public const GatewayToConfigurator = '{DC11C884-2638-4C49-A195-7D29076F62A0}';
}

/**
 * Art eines Datenpaketes zwischen Gateway und Splitter.
 */
class Kind
{
    public const Receive = 'Receive';
    public const IOSample = 'IOSample';
    public const NodeInfo = 'NodeInfo';
    public const Transmit = 'Transmit';
    public const AtCommand = 'AT';
    /** Konfigurator an Gateway: Node Discovery starten. */
    public const Discover = 'Discover';
}

/**
 * Namen der Eigenschaften.
 */
class Property
{
    public const NDInterval = 'NDInterval';
    public const API2 = 'API2';
    public const NodeName = 'NodeName';
    public const Interval = 'Interval';
    public const EmulateStatus = 'EmulateStatus';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** JSON: Pin => Modus (Wert des AT-Kommandos D0–P2). */
    public const PinModes = 'PinModes';
}

/**
 * Namen der Timer.
 */
class Timer
{
    public const NodeDiscovery = 'NodeDiscovery';
    public const RequestPinState = 'RequestPinState';
    /** Einmaliger Timer und Aktion: reicht die Warteschlange des Gateways an die Splitter weiter. */
    public const Forward = 'Forward';
}

/**
 * Idents der festen Statusvariablen.
 */
class Variables
{
    public const ModemStatus = 'ModemStatus';
    public const Supply = 'VSS';
    /** Device: Node hat auf die letzte Abfrage geantwortet. */
    public const Reachable = 'Reachable';
    /** Device: Empfangspegel des letzten Hops in dBm. */
    public const SignalStrength = 'RSSI';
    /** Splitter: Typ des Node als Text (Coordinator, Router, EndDevice), leer solange unbekannt. */
    public const DeviceType = 'DeviceType';
    /** Splitter: 16-Bit-Adresse des Parent, leer ohne Parent. */
    public const ParentAddress = 'ParentAddress';
    /** Splitter: 16-Bit-Adresse des Node. */
    public const NetworkAddress = 'NetworkAddress';
}

/**
 * Statuscodes der Instanzen.
 */
class Status
{
    /** Gateway: Coordinator antwortet nicht. */
    public const NoResponse = IS_EBASE + 1;
    /** Splitter: Node Identifier ist leer. */
    public const NoNodeName = IS_EBASE + 2;
    /** Gateway: API-Modus (AP) des Coordinators passt nicht zur Einstellung. */
    public const WrongApiMode = IS_EBASE + 3;
}

/**
 * AT-Kommandos, die über XBEE_ReadParameter und XBEE_WriteParameter erlaubt sind.
 */
class AtCommands
{
    /** IO-Sample anfordern. */
    public const Sample = 'IS';
    /** Empfangspegel des letzten Hops in -dBm. */
    public const SignalStrength = 'DB';
    /** Versorgungsspannung, Rohwert wie im IO-Sample. */
    public const SupplyVoltage = '%V';
    /** API-Modus. */
    public const ApiMode = 'AP';
    /** Node Identifier. */
    public const NodeIdentifier = 'NI';
    /** Obere und untere Hälfte der 64-Bit-Adresse. */
    public const SerialNumber = ['SH', 'SL'];
    /** Kommandos, deren Wert nicht im Debug erscheinen darf (Netzwerkschlüssel). */
    public const Secret = ['KY', 'NK'];

    /** Kommandos ohne Wert: Parameter dauerhaft speichern (WR), Änderungen anwenden (AC). */
    public const Executable = ['WR', 'AC'];

    public const Writable = [
        'D0', 'D1', 'D2', 'D3', 'D4', 'D5', 'D6', 'D7', 'P0', 'P1', 'P2',
        'ID', 'II', 'SC', 'SD', 'ZS', 'NJ', 'DH', 'DL', 'NI', 'NR', 'NH', 'BH', 'AR', 'DD', 'NT', 'NO', 'CR', 'SE', 'DE', 'CI',
        'PL', 'PM', 'EE', 'EO', 'KY', 'NK', 'BD', 'NB', 'SB', 'RO', 'AP', 'AO', 'CT', 'GT', 'CC',
        'SM', 'ST', 'SP', 'SN', 'SO', 'PO', 'PR', 'LT', 'RP', 'DO', 'IR', 'IC', 'V+'
    ];

    public const Readable = [
        'D0', 'D1', 'D2', 'D3', 'D4', 'D5', 'D6', 'D7', 'P0', 'P1', 'P2', 'IS',
        'ID', 'II', 'SC', 'SD', 'ZS', 'NJ', 'JN', 'OP', 'OI', 'CH', 'NC', 'SH', 'SL', 'MY', 'MP', 'DH', 'DL', 'NI', 'NH', 'BH', 'AR', 'DD',
        'NT', 'NO', 'NP', 'CR', 'SE', 'DE', 'CI', 'PL', 'PM', 'PP', 'EE', 'EO', 'KY', 'NK', 'BD', 'NB', 'SB', 'RO', 'AP', 'AO',
        'CT', 'GT', 'CC', 'SM', 'ST', 'SP', 'SN', 'SO', 'PO', 'PR', 'LT', 'RP', 'DO', 'IR', 'IC', 'V+', 'VR', 'HV', 'AI', 'DB', '%V', 'TP'
    ];
}

/**
 * Modus eines IO-Pins (Wert der AT-Kommandos D0–D7, P0–P2).
 */
class PinMode
{
    public const Disabled = 0;
    public const Special = 1;
    public const Analog = 2;
    public const DigitalInput = 3;
    public const OutputLow = 4;
    public const OutputHigh = 5;

    /** Pins, die als Statusvariable abgebildet werden (zugleich AT-Kommando). */
    public const Pins = ['D0', 'D1', 'D2', 'D3', 'D4', 'D5', 'D6', 'D7', 'P0', 'P1', 'P2'];
}

/**
 * Antwort eines Parent auf eine Anfrage (Rückgabe von ForwardData), als JSON übertragen.
 */
class Reply
{
    /**
     * Antwort mit Fehlertext (bereits übersetzt).
     */
    public static function Error(string $Message): string
    {
        return json_encode(['Error' => $Message]);
    }

    /**
     * Antwort auf ein AT-Kommando.
     */
    public static function At(int $Status, string $Value): string
    {
        return json_encode(['Status' => $Status, 'Value' => bin2hex($Value)]);
    }

    /**
     * Antwort auf einen Transmit Request.
     */
    public static function Transmit(int $Delivery): string
    {
        return json_encode(['Delivery' => $Delivery]);
    }

    /**
     * Antwort auf die Abfrage der Node-Liste.
     *
     * @param string $Local 64-Bit-Adresse des XBee am Gateway, leer wenn unbekannt.
     * @param Node[] $Nodes Alle bekannten Nodes.
     */
    public static function Nodes(string $Local, array $Nodes): string
    {
        $List = [];
        foreach ($Nodes as $Node) {
            $List[] = [
                'Name'       => mb_convert_encoding($Node->Name, 'UTF-8', 'ISO-8859-1'),
                'Addr64'     => strtoupper(bin2hex($Node->Addr64)),
                'Addr16'     => strtoupper(bin2hex($Node->Addr16)),
                'DeviceType' => $Node->DeviceType
            ];
        }
        return json_encode(['DataID' => GUID::GatewayToConfigurator, 'Local' => strtoupper(bin2hex($Local)), 'Nodes' => $List]);
    }

    /**
     * Dekodiert eine Antwort.
     *
     * @return ?array null, wenn die Antwort leer oder ungültig ist. `Value` ist bereits ein Byte-String.
     */
    public static function Decode(string $Reply): ?array
    {
        $Data = json_decode($Reply, true);
        if (!is_array($Data)) {
            return null;
        }
        if (isset($Data['Value'])) {
            $Data['Value'] = (string) hex2bin($Data['Value']);
        }
        return $Data;
    }
}

/** @} */
