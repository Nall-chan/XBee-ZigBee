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
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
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
}

/**
 * Idents der festen Statusvariablen.
 */
class Variables
{
    public const ModemStatus = 'ModemStatus';
    public const Supply = 'VSS';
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
    /** API-Modus. */
    public const ApiMode = 'AP';
    /** Kommandos, deren Wert nicht im Debug erscheinen darf (Netzwerkschlüssel). */
    public const Secret = ['KY', 'NK'];

    public const Writable = [
        'D0', 'D1', 'D2', 'D3', 'D4', 'D5', 'D6', 'D7', 'P0', 'P1', 'P2',
        'ID', 'SC', 'SD', 'ZS', 'NJ', 'DH', 'DL', 'NI', 'NR', 'NH', 'BH', 'AR', 'DD', 'NT', 'NO', 'CR', 'SE', 'DE', 'CI',
        'PL', 'PM', 'EE', 'EO', 'KY', 'NK', 'BD', 'NB', 'SB', 'RO', 'AP', 'AO', 'CT', 'GT', 'CC',
        'SM', 'ST', 'SP', 'SN', 'SO', 'PO', 'PR', 'LT', 'RP', 'DO', 'IR', 'IC', 'V+'
    ];

    public const Readable = [
        'D0', 'D1', 'D2', 'D3', 'D4', 'D5', 'D6', 'D7', 'P0', 'P1', 'P2', 'IS',
        'ID', 'SC', 'SD', 'ZS', 'NJ', 'JN', 'OP', 'OI', 'CH', 'NC', 'SH', 'SL', 'MY', 'MP', 'DH', 'DL', 'NI', 'NH', 'BH', 'AR', 'DD',
        'NT', 'NO', 'NP', 'CR', 'SE', 'DE', 'CI', 'PL', 'PM', 'PP', 'EE', 'EO', 'KY', 'NK', 'BD', 'NB', 'SB', 'RO', 'AP', 'AO',
        'CT', 'GT', 'CC', 'SM', 'ST', 'SP', 'SN', 'SO', 'PO', 'PR', 'LT', 'RP', 'DO', 'IR', 'IC', 'V+', 'VR', 'HV', 'AI', 'DB', '%V'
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
