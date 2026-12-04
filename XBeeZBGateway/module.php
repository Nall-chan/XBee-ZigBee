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

eval('declare(strict_types=1);namespace XBeeZigBeeGateway {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace XBeeZigBeeGateway {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace XBeeZigBeeGateway {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace XBeeZigBeeGateway {?>' . file_get_contents(__DIR__ . '/../libs/helper/SemaphoreHelper.php') . '}');

use XBeeZigBee\Address;
use XBeeZigBee\AtCommands;
use XBeeZigBee\AtStatus;
use XBeeZigBee\DeliveryStatus;
use XBeeZigBee\Explicit;
use XBeeZigBee\Frame;
use XBeeZigBee\FrameParser;
use XBeeZigBee\FrameType;
use XBeeZigBee\GUID;
use XBeeZigBee\Kind;
use XBeeZigBee\ModemStatus;
use XBeeZigBee\Node;
use XBeeZigBee\NodeList;
use XBeeZigBee\Property;
use XBeeZigBee\ProtocolException;
use XBeeZigBee\Reply;
use XBeeZigBee\Request;
use XBeeZigBee\Response;
use XBeeZigBee\Status;
use XBeeZigBee\Timer;
use XBeeZigBee\Variables;

/**
 * XBeeZigBeeGateway ist die Klasse für einen XBee als Coordinator im API-Modus.
 *
 * @property string $ReceiveBuffer Noch nicht vollständig empfangene Daten vom IO.
 * @property array $Responses Offene Anfragen: FrameID => ['Type' => erwarteter Frame-Typ, 'Frame' => ?Frame].
 * @property int $LastFrameID Zuletzt vergebene FrameID.
 * @property NodeList $NodeList Alle bekannten Nodes.
 * @property int $ParentID Aktueller IO-Parent.
 * @property string $LocalAddr64 64-Bit-Adresse des XBee am IO (SH + SL), leer wenn unbekannt.
 * @property array $ForwardQueue Daten (JSON), die noch an die Splitter weiterzureichen sind.
 *
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 * @method int RegisterParent()
 */
class XBeeZigBeeGateway extends IPSModuleStrict
{
    use \XBeeZigBeeGateway\DebugHelper;
    use \XBeeZigBeeGateway\Semaphore;
    use \XBeeZigBeeGateway\InstanceStatus;
    use \XBeeZigBeeGateway\BufferHelper {
        \XBeeZigBeeGateway\InstanceStatus::MessageSink as IOMessageSink;
        \XBeeZigBeeGateway\InstanceStatus::RequestAction as IORequestAction;
    }

    /** Wartezeit auf die Antwort des Coordinators in Millisekunden. */
    protected const ResponseTimeout = 5000;

    /** Kleinstes Intervall für das zyklische Node Discovery in Sekunden. */
    private const MinNDInterval = 5;
    /** Größte Nutzlast eines Broadcasts in Bytes; Broadcasts werden nicht aufgeteilt. */
    private const MaxBroadcastPayload = 66;

    private const LockResponses = 'Responses';
    private const LockNodeList = 'NodeList';
    private const LockForwardQueue = 'ForwardQueue';
    private const LockForward = 'Forward';

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyInteger(Property::NDInterval, 60);
        $this->RegisterPropertyBoolean(Property::API2, false);
        $this->RegisterTimer(Timer::NodeDiscovery, 0, 'XBEE_NodeDiscovery($_IPS[\'TARGET\']);');
        $this->ReceiveBuffer = '';
        $this->Responses = [];
        $this->LastFrameID = 0;
        $this->NodeList = new NodeList();
        $this->ParentID = 0;
        $this->LocalAddr64 = '';
        $this->ForwardQueue = [];
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        $this->ReceiveBuffer = '';
        $this->Responses = [];
        $this->LastFrameID = 0;
        $this->NodeList = new NodeList();
        $this->LocalAddr64 = '';
        $this->ForwardQueue = [];

        $this->RegisterVariableInteger(Variables::ModemStatus, $this->Translate('Modem status'), $this->ModemStatusPresentation(), 0);

        $Interval = $this->ReadPropertyInteger(Property::NDInterval);
        $this->SetTimerInterval(Timer::NodeDiscovery, ($Interval > 0) ? max($Interval, self::MinNDInterval) * 1000 : 0);

        // Fremde Instanzen (Parent) erst lesen, wenn der Kernel bereit ist.
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        $this->RegisterParent();
        $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            $this->RegisterParent();
            $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
            return;
        }
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident == Timer::Forward) {
            $this->ForwardQueued();
            return;
        }
        $this->IORequestAction($Ident, $Value);
    }

    /**
     * Interne Funktion des SDK. Als IO kommt nur eine serielle Schnittstelle in Frage, kein XBee-Splitter.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'require', 'moduleIDs' => [GUID::SerialPort]]);
    }

    //################# PUBLIC

    /**
     * IPS-Instanzfunktion XBEE_NodeDiscovery.
     * Startet die Suche nach Nodes im Netzwerk. Die Antworten treffen später ein.
     *
     * @return bool true, wenn die Suche gestartet wurde.
     */
    public function NodeDiscovery(): bool
    {
        if (!$this->HasActiveParent()) {
            echo $this->Translate('Instance has no active parent.') . PHP_EOL;
            return false;
        }
        $this->SendFrame(Request::AtCommand($this->NextFrameID(), 'ND'));
        return true;
    }

    /**
     * IPS-Instanzfunktion XBEE_SendBroadcastHex.
     * Sendet Nutzdaten als Broadcast an die serielle Schnittstelle aller XBee im Netzwerk.
     *
     * @param string $Payload Nutzdaten hex-kodiert, höchstens 66 Bytes.
     *
     * @return bool true, wenn der Coordinator den Broadcast gesendet hat.
     */
    public function SendBroadcastHex(string $Payload): bool
    {
        if (($Payload === '') || !ctype_xdigit($Payload) || (strlen($Payload) % 2 != 0)) {
            echo $this->Translate('Payload is not a valid hex string.') . PHP_EOL;
            return false;
        }
        if (strlen($Payload) > self::MaxBroadcastPayload * 2) {
            echo sprintf($this->Translate('Payload is too long (maximum %d bytes).'), self::MaxBroadcastPayload) . PHP_EOL;
            return false;
        }
        if (!$this->HasActiveParent()) {
            echo $this->Translate('Instance has no active parent.') . PHP_EOL;
            return false;
        }
        $Data = (string) hex2bin($Payload);
        $Frame = $this->Transact(
            fn (int $FrameID) => Request::Transmit($FrameID, Address::Broadcast64, Address::Unknown16, $Data),
            FrameType::TransmitStatus
        );
        if ($Frame === null) {
            echo $this->Translate('No response from coordinator.') . PHP_EOL;
            return false;
        }
        $Delivery = Response::TransmitStatus($Frame)['Delivery'];
        if ($Delivery != DeliveryStatus::Success) {
            echo sprintf($this->Translate('Transmission failed: %s'), $this->Translate(DeliveryStatus::ToString($Delivery))) . PHP_EOL;
            return false;
        }
        return true;
    }

    //################# DATENAUSTAUSCH

    /**
     * Nimmt die Anfrage eines Splitters oder Devices entgegen, sendet sie und liefert die Antwort (siehe \XBeeZigBee\Reply).
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        if (($Data['DataID'] ?? '') == GUID::ConfiguratorToGateway) {
            if (($Data['Kind'] ?? '') == Kind::Discover) {
                // Die Antworten treffen später ein und erreichen den Konfigurator über UpdateNode.
                if (!$this->HasActiveParent()) {
                    return Reply::Error($this->Translate('Instance has no active parent.'));
                }
                $this->SendFrame(Request::AtCommand($this->NextFrameID(), 'ND'));
            }
            // Die bekannte Liste kommt aus dem Puffer, dafür wird nichts gesendet.
            return Reply::Nodes($this->LocalAddr64, $this->NodeList->GetAll());
        }
        if (!$this->HasActiveParent()) {
            return Reply::Error($this->Translate('Instance has no active parent.'));
        }
        switch ($Data['DataID'] ?? '') {
            case GUID::DeviceToParent: // AT-Kommando an den Coordinator
                $Command = (string) $Data['Command'];
                $Value = (string) hex2bin($Data['Value']);
                $Frame = $this->Transact(
                    fn (int $FrameID) => Request::AtCommand($FrameID, $Command, $Value),
                    FrameType::AtCommandResponse
                );
                if ($Frame === null) {
                    return Reply::Error($this->Translate('No response from coordinator.'));
                }
                $Result = Response::AtCommand($Frame);
                return Reply::At($Result['Status'], $Result['Value']);
            case GUID::SplitterToGateway:
                $Node = $this->NodeList->GetByName((string) $Data['NodeName']);
                if ($Node === null) {
                    return Reply::Error(sprintf($this->Translate('Node %s is unknown.'), $Data['NodeName']));
                }
                if ($Data['Kind'] == Kind::AtCommand) {
                    $Command = (string) $Data['Command'];
                    $Value = (string) hex2bin($Data['Value']);
                    $Frame = $this->Transact(
                        fn (int $FrameID) => Request::RemoteAtCommand($FrameID, $Node->Addr64, $Node->Addr16, $Command, $Value),
                        FrameType::RemoteAtCommandResponse
                    );
                    if ($Frame === null) {
                        return Reply::Error($this->Translate('No response from coordinator.'));
                    }
                    $Result = Response::RemoteAtCommand($Frame);
                    return Reply::At($Result['Status'], $Result['Value']);
                }
                $Payload = (string) hex2bin($Data['Payload']);
                $Frame = $this->Transact(
                    fn (int $FrameID) => Request::Transmit($FrameID, $Node->Addr64, $Node->Addr16, $Payload),
                    FrameType::TransmitStatus
                );
                if ($Frame === null) {
                    return Reply::Error($this->Translate('No response from coordinator.'));
                }
                return Reply::Transmit(Response::TransmitStatus($Frame)['Delivery']);
        }
        return Reply::Error('Unknown DataID');
    }

    /**
     * Empfängt Daten vom IO und verarbeitet alle vollständigen Frames.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Result = FrameParser::Parse($this->ReceiveBuffer . (string) hex2bin($Data['Buffer']), $this->ReadPropertyBoolean(Property::API2));
        $this->ReceiveBuffer = $Result->Rest;
        foreach ($Result->Errors as $Error) {
            $this->SendDebug('Receive error', $Error, 0);
        }
        foreach ($Result->Frames as $Frame) {
            $this->SendDebug('Receive ' . FrameType::ToString($Frame->Type), $Frame->Data, 1);
            try {
                $this->ProcessFrame($Frame);
            } catch (ProtocolException $Exception) {
                $this->SendDebug('Receive error', $Exception->getMessage(), 0);
            }
        }
        return '';
    }

    /**
     * Wird ausgeführt, wenn sich der Status des IO ändert.
     */
    protected function IOChangeState(int $State): void
    {
        if ($State != IS_ACTIVE) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        // Die Zusammenfassung zeigt die Schnittstelle des IO.
        $this->SetSummary((string) @IPS_GetProperty($this->ParentID, 'Port'));
        // API-Modus lesen; antwortet der Coordinator nicht, folgen keine weiteren Anfragen.
        $Frame = $this->Transact(fn (int $FrameID) => Request::AtCommand($FrameID, AtCommands::ApiMode), FrameType::AtCommandResponse);
        if ($Frame === null) {
            $this->SetStatus(Status::NoResponse);
            echo $this->Translate('No response from coordinator.') . PHP_EOL;
            return;
        }
        // Annahme (an Hardware zu prüfen): AP liefert ein Byte, 1 = ohne, 2 = mit Maskierung.
        $Result = Response::AtCommand($Frame);
        $Expected = $this->ReadPropertyBoolean(Property::API2) ? 2 : 1;
        if (($Result['Status'] == AtStatus::Ok) && ($Result['Value'] !== '') && (ord($Result['Value'][-1]) != $Expected)) {
            $this->SetStatus(Status::WrongApiMode);
            echo $this->Translate('API mode of the coordinator does not match the configuration.') . PHP_EOL;
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        $this->LocalAddr64 = $this->ReadLocalAddress();
        $this->SendFrame(Request::AtCommand($this->NextFrameID(), 'ND'));
    }

    //################# PRIVATE

    /**
     * Liest die 64-Bit-Adresse des XBee am IO (SH und SL). Der Konfigurator erkennt daran den eigenen XBee in der Node-Liste.
     *
     * @return string 8 Bytes, leer wenn der XBee nicht antwortet.
     */
    private function ReadLocalAddress(): string
    {
        $Address = '';
        foreach (AtCommands::SerialNumber as $Command) {
            $Frame = $this->Transact(fn (int $FrameID) => Request::AtCommand($FrameID, $Command), FrameType::AtCommandResponse);
            if ($Frame === null) {
                return '';
            }
            $Result = Response::AtCommand($Frame);
            if (($Result['Status'] != AtStatus::Ok) || (strlen($Result['Value']) > 4)) {
                return '';
            }
            $Address .= str_pad($Result['Value'], 4, "\x00", STR_PAD_LEFT);
        }
        return $Address;
    }

    /**
     * Wertet einen empfangenen Frame aus.
     */
    private function ProcessFrame(Frame $Frame): void
    {
        switch ($Frame->Type) {
            case FrameType::AtCommandResponse:
                if ($this->StoreResponse($Frame)) {
                    return;
                }
                $Result = Response::AtCommand($Frame);
                if (($Result['Command'] == 'ND') && ($Result['Status'] == AtStatus::Ok)) {
                    $Found = Response::NodeDiscovery($Result['Value']);
                    $this->UpdateNode(new Node($Found['Addr64'], $Found['Addr16'], $Found['Name'], $Found['DeviceType'], $Found['Parent']));
                    return;
                }
                $this->SendDebug('Late response', $Frame->Data, 1);
                return;
            case FrameType::RemoteAtCommandResponse:
                $Result = Response::RemoteAtCommand($Frame);
                $this->TouchNode($Result['Addr64'], $Result['Addr16']);
                if ($this->StoreResponse($Frame)) {
                    return;
                }
                if (($Result['Command'] == AtCommands::NodeIdentifier) && ($Result['Status'] == AtStatus::Ok)) {
                    // Antwort auf die Nachfrage bei einem bisher unbekannten Absender.
                    $this->NameNode($Result['Addr64'], $Result['Value']);
                    return;
                }
                $this->SendDebug('Late response', $Frame->Data, 1);
                return;
            case FrameType::TransmitStatus:
                if (!$this->StoreResponse($Frame)) {
                    $this->SendDebug('Late response', $Frame->Data, 1);
                }
                return;
            case FrameType::ModemStatus:
                $State = Response::ModemStatus($Frame);
                $this->SendDebug('Modem status', ModemStatus::ToString($State), 0);
                $this->SetValue(Variables::ModemStatus, $State);
                return;
            case FrameType::NodeIdentification:
                $Found = Response::NodeIdentification($Frame);
                $this->UpdateNode(new Node($Found['Addr64'], $Found['Addr16'], $Found['Name'], $Found['DeviceType'], $Found['Parent']));
                return;
            case FrameType::ReceivePacket:
                $Result = Response::ReceivePacket($Frame);
                $Node = $this->TouchNode($Result['Addr64'], $Result['Addr16']);
                if ($Node !== null) {
                    $this->SendToSplitter($Node, Kind::Receive, ['Options' => $Result['Options'], 'Payload' => bin2hex($Result['Payload'])]);
                }
                return;
            case FrameType::ExplicitReceivePacket:
                $this->ProcessExplicitFrame(Response::ExplicitReceive($Frame));
                return;
            case FrameType::IOSample:
                $Result = Response::IOSample($Frame);
                $Node = $this->TouchNode($Result['Addr64'], $Result['Addr16']);
                if ($Node !== null) {
                    // Das Sample wird roh weitergereicht (ab „Anzahl Samples“), dekodiert wird im Device.
                    $this->SendToSplitter($Node, Kind::IOSample, ['Sample' => bin2hex(substr($Frame->Data, 11))]);
                }
                return;
        }
        $this->SendDebug('Unsupported frame', FrameType::ToString($Frame->Type), 0);
    }

    /**
     * Wertet einen Explicit Receive Indicator (0x91) aus. Der XBee liefert Empfangsdaten so, wenn AO nicht 0 ist.
     * Verarbeitet werden nur die Digi-eigenen Daten, alles andere (z. B. ZDO) erscheint nur im Debug.
     */
    private function ProcessExplicitFrame(array $Result): void
    {
        $Known = ($Result['Profile'] == Explicit::DigiProfile) && ($Result['SourceEndpoint'] == Explicit::DataEndpoint) && ($Result['DestinationEndpoint'] == Explicit::DataEndpoint);
        if ($Known && ($Result['Cluster'] == Explicit::ClusterNodeIdentification)) {
            // Annahme (an Hardware zu prüfen): Die Nutzdaten sind wie eine ND-Antwort aufgebaut (MY, SH, SL, NI, Parent, Typ).
            $Found = Response::NodeDiscovery($Result['Payload']);
            $this->UpdateNode(new Node($Found['Addr64'], $Found['Addr16'], $Found['Name'], $Found['DeviceType'], $Found['Parent']));
            return;
        }
        if ($Known && in_array($Result['Cluster'], [Explicit::ClusterData, Explicit::ClusterIOSample])) {
            $Node = $this->TouchNode($Result['Addr64'], $Result['Addr16']);
            if ($Node === null) {
                return;
            }
            if ($Result['Cluster'] == Explicit::ClusterData) {
                $this->SendToSplitter($Node, Kind::Receive, ['Options' => $Result['Options'], 'Payload' => bin2hex($Result['Payload'])]);
            } else {
                // Annahme (an Hardware zu prüfen): Die Nutzdaten beginnen wie im Frame 0x92 mit „Anzahl Samples“.
                $this->SendToSplitter($Node, Kind::IOSample, ['Sample' => bin2hex($Result['Payload'])]);
            }
            return;
        }
        $this->SendDebug('Explicit frame ignored', sprintf('Profile %04X, cluster %04X, endpoints %02X/%02X', $Result['Profile'], $Result['Cluster'], $Result['SourceEndpoint'], $Result['DestinationEndpoint']), 0);
    }

    /**
     * Trägt einen Node in die Liste ein und meldet ihn an die Splitter.
     * Die Konfiguratoren erhalten die Liste, wenn der Node neu ist oder sich Name bzw. Typ geändert haben.
     */
    private function UpdateNode(Node $Node): void
    {
        $this->SendDebug('Node', $Node->Name . ' ' . bin2hex($Node->Addr64) . ' ' . bin2hex($Node->Addr16), 0);
        $Changed = false;
        $Nodes = [];
        if ($this->lock(self::LockNodeList)) {
            $NodeList = $this->NodeList;
            $Known = $NodeList->GetByAddr64($Node->Addr64);
            $Changed = ($Known === null) || ($Known->Name !== $Node->Name) || ($Known->DeviceType !== $Node->DeviceType);
            $NodeList->Update($Node);
            $this->NodeList = $NodeList;
            $Nodes = $NodeList->GetAll();
            $this->unlock(self::LockNodeList);
        }
        if ($Changed) {
            $this->SendDataToChildren(Reply::Nodes($this->LocalAddr64, $Nodes));
        }
        $this->SendToSplitter($Node, Kind::NodeInfo, ['DeviceType' => $Node->DeviceType, 'Parent' => bin2hex($Node->Parent), 'Addr16' => bin2hex($Node->Addr16)]);
    }

    /**
     * Trägt den Namen eines Node nach, der bisher nur mit seiner Adresse bekannt ist,
     * und fragt Typ und Parent über ein Node Discovery nach genau diesem Namen ab.
     */
    private function NameNode(string $Addr64, string $Name): void
    {
        $Known = $this->NodeList->GetByAddr64($Addr64);
        if (($Known === null) || ($Name === '') || ($Known->Name === $Name)) {
            return;
        }
        $this->UpdateNode(new Node($Addr64, $Known->Addr16, $Name, $Known->DeviceType, $Known->Parent));
        $this->SendFrame(Request::AtCommand($this->NextFrameID(), 'ND', $Name));
    }

    /**
     * Sucht den Absender eines Frames und führt dessen 16-Bit-Adresse nach.
     * Ein unbekannter Absender wird ohne Namen in die Liste aufgenommen und nach seinem Node Identifier gefragt;
     * die Antwort trifft später ein (siehe NameNode). So erscheinen auch XBee, die auf das Node Discovery nicht antworten.
     */
    private function TouchNode(string $Addr64, string $Addr16): ?Node
    {
        $Node = null;
        if ($this->lock(self::LockNodeList)) {
            $NodeList = $this->NodeList;
            $Known = $NodeList->GetByAddr64($Addr64);
            if (($Known !== null) && ($Known->Addr16 !== $Addr16)) {
                $NodeList->Touch($Addr64, $Addr16);
                $this->NodeList = $NodeList;
            }
            $Node = $Known;
            $this->unlock(self::LockNodeList);
        }
        if ($Node === null) {
            $this->SendDebug('Unknown node', bin2hex($Addr64), 0);
            $Node = new Node($Addr64, $Addr16);
            $this->UpdateNode($Node);
            $this->SendFrame(Request::RemoteAtCommand($this->NextFrameID(), $Addr64, $Addr16, AtCommands::NodeIdentifier));
        }
        return $Node;
    }

    /**
     * Sendet Daten eines Node an die Splitter. Der Empfangsfilter der Splitter wählt über den Node-Namen aus.
     */
    private function SendToSplitter(Node $Node, string $Kind, array $Data): void
    {
        if ($Node->Name === '') {
            // Ohne Node Identifier gibt es keinen Splitter, der die Daten annehmen könnte.
            return;
        }
        $JSON = json_encode(array_merge([
            'DataID'   => GUID::GatewayToSplitter,
            'NodeName' => mb_convert_encoding($Node->Name, 'UTF-8', 'ISO-8859-1'),
            'Kind'     => $Kind
        ], $Data));
        // Nicht im Empfangsthread weiterreichen: Nimmt ein Kind gerade nichts an (z. B. eine Register Variable
        // während RegVar_SendText), stünde sonst der Empfang und Quittungen an wartende Anfragen blieben liegen.
        if (!$this->lock(self::LockForwardQueue)) {
            $this->SendDataToChildren($JSON);
            return;
        }
        $Queue = $this->ForwardQueue;
        $Queue[] = $JSON;
        $this->ForwardQueue = $Queue;
        $this->unlock(self::LockForwardQueue);
        $this->RegisterOnceTimer(Timer::Forward, 'IPS_RequestAction(' . $this->InstanceID . ', "' . Timer::Forward . '", true);');
    }

    /**
     * Reicht die Warteschlange in der Reihenfolge des Empfangs an die Splitter weiter. Läuft in einem eigenen Thread.
     */
    private function ForwardQueued(): void
    {
        // Nur ein Thread reicht weiter, damit die Reihenfolge erhalten bleibt. Läuft schon einer, holt er
        // auch die neuen Einträge ab; dieser Thread hat dann nichts zu tun.
        if (!$this->lock(self::LockForward)) {
            return;
        }
        do {
            $Queue = [];
            if ($this->lock(self::LockForwardQueue)) {
                $Queue = $this->ForwardQueue;
                $this->ForwardQueue = [];
                $this->unlock(self::LockForwardQueue);
            }
            foreach ($Queue as $JSON) {
                $this->SendDataToChildren($JSON);
            }
        } while (count($Queue) > 0);
        $this->unlock(self::LockForward);
    }

    /**
     * Vergibt die nächste freie FrameID (1–255).
     */
    private function NextFrameID(?int $ExpectedType = null): int
    {
        if (!$this->lock(self::LockResponses)) {
            return 0;
        }
        $Responses = $this->Responses;
        $FrameID = $this->LastFrameID;
        do {
            $FrameID = ($FrameID % 255) + 1;
        } while (array_key_exists($FrameID, $Responses) && (count($Responses) < 255));
        $this->LastFrameID = $FrameID;
        if ($ExpectedType !== null) {
            $Responses[$FrameID] = ['Type' => $ExpectedType, 'Frame' => null];
            $this->Responses = $Responses;
        }
        $this->unlock(self::LockResponses);
        return $FrameID;
    }

    /**
     * Legt eine Antwort ab, wenn eine Anfrage mit dieser FrameID und diesem Typ offen ist.
     */
    private function StoreResponse(Frame $Frame): bool
    {
        $FrameID = Response::FrameID($Frame);
        if (!$this->lock(self::LockResponses)) {
            return false;
        }
        $Responses = $this->Responses;
        $Found = isset($Responses[$FrameID]) && ($Responses[$FrameID]['Type'] == $Frame->Type) && ($Responses[$FrameID]['Frame'] === null);
        if ($Found && ($Frame->Type == FrameType::AtCommandResponse) && (substr($Frame->Data, 1, 2) == 'ND')) {
            // Antworten eines Node Discovery treffen verzögert ein und gehören nie zu einer wartenden Anfrage.
            $Found = false;
        }
        if ($Found) {
            $Responses[$FrameID]['Frame'] = $Frame;
            $this->Responses = $Responses;
        }
        $this->unlock(self::LockResponses);
        return $Found;
    }

    /**
     * Sendet eine Anfrage und wartet auf die Antwort.
     *
     * @param callable $Build        Erzeugt den Frame zur übergebenen FrameID.
     * @param int      $ExpectedType Frame-Typ der Antwort.
     *
     * @return ?Frame null bei Zeitüberschreitung.
     */
    private function Transact(callable $Build, int $ExpectedType): ?Frame
    {
        $FrameID = $this->NextFrameID($ExpectedType);
        if ($FrameID == 0) {
            return null;
        }
        $this->SendFrame($Build($FrameID));
        $Result = null;
        // Die Frist gilt nach der Uhr: Das Lesen des Puffers kann unter Last selbst lange dauern.
        $Deadline = microtime(true) + static::ResponseTimeout / 1000;
        do {
            $Result = $this->Responses[$FrameID]['Frame'] ?? null;
            if ($Result !== null) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $Deadline);
        if ($this->lock(self::LockResponses)) {
            $Responses = $this->Responses;
            unset($Responses[$FrameID]);
            $this->Responses = $Responses;
            $this->unlock(self::LockResponses);
        }
        if ($Result === null) {
            $this->SendDebug('Timeout', 'FrameID ' . $FrameID, 0);
        } elseif ($Result->Type == FrameType::TransmitStatus) {
            $this->SendDebug('Transmit status', DeliveryStatus::ToString(Response::TransmitStatus($Result)['Delivery']), 0);
        }
        return $Result;
    }

    /**
     * Sendet einen Frame an den IO.
     */
    private function SendFrame(Frame $Frame): void
    {
        $this->SendDebug('Send ' . FrameType::ToString($Frame->Type), $this->MaskKeys($Frame), 1);
        $this->SendDataToParent(json_encode([
            'DataID' => GUID::SerialTX,
            'Buffer' => bin2hex($Frame->ToBytes($this->ReadPropertyBoolean(Property::API2)))
        ]));
    }

    /**
     * Liefert die Daten eines Frames für das Debug. Netzwerkschlüssel (KY, NK) werden nicht ausgegeben.
     */
    private function MaskKeys(Frame $Frame): string
    {
        $Offset = ($Frame->Type == FrameType::AtCommand) ? 1 : (($Frame->Type == FrameType::RemoteAtCommand) ? 12 : -1);
        if (($Offset >= 0) && in_array(substr($Frame->Data, $Offset, 2), AtCommands::Secret)) {
            return substr($Frame->Data, 0, $Offset + 2);
        }
        return $Frame->Data;
    }

    /**
     * Darstellung der Variable Modem-Status: Wertanzeige mit einem Text je Zustand.
     */
    private function ModemStatusPresentation(): array
    {
        $Intervals = [];
        foreach (ModemStatus::Names as $Value => $Text) {
            $Intervals[] = [
                'IntervalMinValue' => $Value,
                'IntervalMaxValue' => $Value,
                'ConstantActive'   => true,
                'ConstantValue'    => $this->Translate($Text),
                'ConversionFactor' => 1,
                'PrefixActive'     => false,
                'PrefixValue'      => '',
                'SuffixActive'     => false,
                'SuffixValue'      => '',
                'DigitsActive'     => false,
                'DigitsValue'      => 0,
                'IconActive'       => false,
                'IconValue'        => '',
                'ColorActive'      => false,
                'ColorValue'       => -1
            ];
        }
        return [
            'PRESENTATION'     => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'             => 'microchip',
            'INTERVALS_ACTIVE' => true,
            'INTERVALS'        => json_encode($Intervals)
        ];
    }
}

/** @} */
