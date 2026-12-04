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

eval('declare(strict_types=1);namespace XBeeZigBeeSplitter {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');

use XBeeZigBee\Address;
use XBeeZigBee\DeliveryStatus;
use XBeeZigBee\GUID;
use XBeeZigBee\Kind;
use XBeeZigBee\Node;
use XBeeZigBee\Property;
use XBeeZigBee\Reply;
use XBeeZigBee\Status;
use XBeeZigBee\Variables;

/**
 * XBeeZigBeeSplitter ist die Klasse für einen entfernten XBee (Router oder EndDevice).
 * Reicht die serielle Schnittstelle des Node und dessen IO-Daten an die Kinder weiter.
 */
class XBeeZigBeeSplitter extends IPSModuleStrict
{
    use \XBeeZigBeeSplitter\DebugHelper;

    /** Größte Nutzdatenmenge eines Transmit Request in Bytes. */
    private const MaxPayload = 66;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::NodeName, '');
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $NodeName = $this->ReadPropertyString(Property::NodeName);
        // Der Name steht JSON-kodiert im Datenpaket und darf den regulären Ausdruck nicht verändern.
        $this->SetReceiveDataFilter('.*"NodeName":"' . preg_quote(substr((string) json_encode($NodeName), 1, -1), '/') . '".*');
        $this->SetSummary($NodeName);
        $this->RegisterVariableString(Variables::DeviceType, $this->Translate('Device type'), self::TextPresentation(), 1);
        $this->RegisterVariableString(Variables::NetworkAddress, $this->Translate('Network address'), self::TextPresentation(), 2);
        $this->RegisterVariableString(Variables::ParentAddress, $this->Translate('Parent address'), self::TextPresentation(), 3);
        $this->SetStatus(($NodeName == '') ? Status::NoNodeName : IS_ACTIVE);
    }

    /**
     * Interne Funktion des SDK. Mehrere Splitter teilen sich ein Gateway.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'connect', 'moduleIDs' => [GUID::Gateway]]);
    }

    //################# DATENAUSTAUSCH

    /**
     * Nimmt Daten eines Kindes entgegen: Nutzdaten für die serielle Schnittstelle des Node oder ein AT-Kommando eines Device.
     *
     * @return string Bei einem AT-Kommando die Antwort (siehe \XBeeZigBee\Reply), sonst leer.
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        switch ($Data['DataID'] ?? '') {
            case GUID::SerialTX:
                $this->Transmit((string) hex2bin($Data['Buffer']));
                return '';
            case GUID::DeviceToParent:
                $Error = $this->CheckReady();
                if ($Error != '') {
                    return Reply::Error($Error);
                }
                return $this->SendDataToParent(json_encode([
                    'DataID'   => GUID::SplitterToGateway,
                    'NodeName' => $this->ReadPropertyString(Property::NodeName),
                    'Kind'     => Kind::AtCommand,
                    'Command'  => $Data['Command'],
                    'Value'    => $Data['Value']
                ]));
        }
        return '';
    }

    /**
     * Empfängt die Daten des eigenen Node vom Gateway.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        switch ($Data['Kind'] ?? '') {
            case Kind::Receive:
                $this->SendDebug('Receive', (string) hex2bin($Data['Payload']), 1);
                $this->SendDataToChildren(json_encode(['DataID' => GUID::SerialRX, 'Buffer' => $Data['Payload']]));
                break;
            case Kind::IOSample:
                $this->SendDebug('IO sample', (string) hex2bin($Data['Sample']), 1);
                $this->SendDataToChildren(json_encode(['DataID' => GUID::ParentToDevice, 'Sample' => $Data['Sample']]));
                break;
            case Kind::NodeInfo:
                $this->SendDebug('Node info', 'Type ' . $Data['DeviceType'] . ', parent ' . $Data['Parent'], 0);
                // Ein Node, der nur über seine Adresse bekannt ist, hat noch keinen Typ (-1).
                if (isset(Node::TypeNames[$Data['DeviceType']])) {
                    $this->SetValue(Variables::DeviceType, $this->Translate(Node::TypeNames[$Data['DeviceType']]));
                }
                $this->SetValue(Variables::ParentAddress, self::FormatAddress((string) $Data['Parent']));
                if (isset($Data['Addr16'])) {
                    $this->SetValue(Variables::NetworkAddress, self::FormatAddress((string) $Data['Addr16']));
                }
                break;
        }
        return '';
    }

    //################# PRIVATE

    /**
     * Liefert eine 16-Bit-Adresse (hex) für die Anzeige; „unbekannt“ (FFFE) ergibt einen leeren Text.
     */
    private static function FormatAddress(string $Hex): string
    {
        return (strtolower($Hex) === bin2hex(Address::Unknown16)) ? '' : strtoupper($Hex);
    }

    /** Darstellung eines Textes. */
    private static function TextPresentation(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION];
    }

    /**
     * Prüft, ob gesendet werden kann.
     *
     * @return string Übersetzter Fehlertext, leer wenn alles in Ordnung ist.
     */
    private function CheckReady(): string
    {
        if ($this->ReadPropertyString(Property::NodeName) == '') {
            return $this->Translate('Node Identifier is empty.');
        }
        if (!$this->HasActiveParent()) {
            return $this->Translate('Instance has no active parent.');
        }
        return '';
    }

    /**
     * Sendet Nutzdaten in Blöcken an die serielle Schnittstelle des Node. Nach dem ersten Fehler wird abgebrochen.
     */
    private function Transmit(string $Payload): bool
    {
        $Error = $this->CheckReady();
        if ($Error != '') {
            echo $Error . PHP_EOL;
            return false;
        }
        foreach (str_split($Payload, self::MaxPayload) as $Block) {
            $this->SendDebug('Transmit', $Block, 1);
            $Reply = Reply::Decode($this->SendDataToParent(json_encode([
                'DataID'   => GUID::SplitterToGateway,
                'NodeName' => $this->ReadPropertyString(Property::NodeName),
                'Kind'     => Kind::Transmit,
                'Payload'  => bin2hex($Block)
            ])));
            if ($Reply === null) {
                echo $this->Translate('No response from gateway.') . PHP_EOL;
                return false;
            }
            if (isset($Reply['Error'])) {
                echo $Reply['Error'] . PHP_EOL;
                return false;
            }
            if ($Reply['Delivery'] != DeliveryStatus::Success) {
                echo sprintf($this->Translate('Transmission failed: %s'), $this->Translate(DeliveryStatus::ToString($Reply['Delivery']))) . PHP_EOL;
                return false;
            }
        }
        return true;
    }
}

/** @} */
