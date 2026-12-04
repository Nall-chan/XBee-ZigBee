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

eval('declare(strict_types=1);namespace XBeeZigBeeConfigurator {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');

use XBeeZigBee\GUID;
use XBeeZigBee\Kind;
use XBeeZigBee\Node;
use XBeeZigBee\Property;

/**
 * XBeeZigBeeConfigurator zeigt die XBee, die das Gateway kennt, und legt Splitter und Devices dafür an.
 */
class XBeeZigBeeConfigurator extends IPSModuleStrict
{
    use \XBeeZigBeeConfigurator\DebugHelper;

    /** Namen der Formularelemente. */
    private const FormNodes = 'Nodes';
    private const FormNoGateway = 'NoGateway';

    /** Aktion des Buttons im Formular. */
    private const ActionNodeDiscovery = 'NodeDiscovery';

    /** Texte je Typ eines XBee (Schlüssel für die Übersetzung). */
    private const TypeNames = [
        Node::Coordinator => 'Coordinator',
        Node::Router      => 'Router',
        Node::EndDevice   => 'End device'
    ];

    /** Laufende Nummer der Zeilen im Baum. */
    private int $RowID = 0;

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        // Fremde Instanzen (Gateway, IO) erst lesen, wenn der Kernel bereit ist.
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        $this->UpdateSummary();
    }

    /**
     * Interne Funktion des SDK.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->UnregisterMessage(0, IPS_KERNELSTARTED);
        }
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->UpdateSummary();
    }

    /**
     * Interne Funktion des SDK. Der Button im Formular startet ein Node Discovery am Gateway.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident != self::ActionNodeDiscovery) {
            return;
        }
        if (!$this->HasActiveParent()) {
            echo $this->Translate('The gateway is not connected. No XBee can be shown.') . PHP_EOL;
            return;
        }
        $Reply = json_decode($this->SendDataToParent(json_encode(['DataID' => GUID::ConfiguratorToGateway, 'Kind' => Kind::Discover])), true);
        if (isset($Reply['Error'])) {
            echo $Reply['Error'] . PHP_EOL;
        }
    }

    /**
     * Interne Funktion des SDK. Das Gateway meldet eine geänderte Node-Liste, das geöffnete Formular wird aktualisiert.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Network = json_decode($JSONString, true);
        if (is_array($Network) && isset($Network['Nodes']) && (IPS_GetKernelRunlevel() == KR_READY)) {
            $this->SendDebug('Nodes changed', $JSONString, 0);
            $this->UpdateFormField(self::FormNodes, 'values', json_encode($this->BuildValues($Network)));
        }
        return '';
    }

    /**
     * Interne Funktion des SDK. Mehrere Instanzen teilen sich ein Gateway.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'connect', 'moduleIDs' => [GUID::Gateway]]);
    }

    /**
     * Interne Funktion des SDK. Füllt den Konfigurator mit den XBee des Gateways und den vorhandenen Instanzen.
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return json_encode($Form);
        }
        $Network = $this->HasActiveParent() ? $this->RequestNodes() : null;
        foreach ($Form['actions'] as &$Element) {
            if (($Element['name'] ?? '') == self::FormNoGateway) {
                $Element['visible'] = ($Network === null);
            }
            if ((($Element['name'] ?? '') == self::FormNodes) && ($Network !== null)) {
                $Element['values'] = $this->BuildValues($Network);
            }
        }
        unset($Element);
        return json_encode($Form);
    }

    //################# PRIVATE

    /**
     * Die Zusammenfassung zeigt die Schnittstelle des IO am Gateway.
     */
    private function UpdateSummary(): void
    {
        $Gateway = $this->GatewayID();
        $IO = ($Gateway > 0) ? IPS_GetInstance($Gateway)['ConnectionID'] : 0;
        $this->SetSummary((($IO > 0) && IPS_InstanceExists($IO)) ? (string) @IPS_GetProperty($IO, 'Port') : '');
    }

    /**
     * Liefert die ID des verbundenen Gateways, 0 wenn keines verbunden ist.
     */
    private function GatewayID(): int
    {
        $Gateway = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        return (($Gateway > 0) && IPS_InstanceExists($Gateway)) ? $Gateway : 0;
    }

    /**
     * Fragt die Liste der bekannten Nodes vom Gateway ab. Das Gateway sendet dafür nichts an den Coordinator.
     *
     * @return ?array `Local` (64-Bit-Adresse des XBee am Gateway, hex) und `Nodes`; null ohne gültige Antwort.
     */
    private function RequestNodes(): ?array
    {
        $Reply = json_decode($this->SendDataToParent(json_encode(['DataID' => GUID::ConfiguratorToGateway])), true);
        if (!is_array($Reply) || !isset($Reply['Nodes'])) {
            $this->SendDebug('Nodes', 'No valid reply from gateway', 0);
            return null;
        }
        $this->SendDebug('Nodes', json_encode($Reply), 0);
        return $Reply;
    }

    /**
     * Baut die Zeilen des Konfigurators: je XBee ein Splitter mit seinem Device darunter,
     * für den XBee am Gateway ein Device direkt am Gateway. Instanzen ohne passenden XBee bleiben ohne `create`.
     */
    private function BuildValues(array $Network): array
    {
        $Gateway = $this->GatewayID();
        $Chain = $this->ParentChain($Gateway);

        // Vorhandene Instanzen dieses Gateways: Splitter-ID => Node Identifier, Device-ID => Parent.
        $Splitters = [];
        foreach (IPS_GetInstanceListByModuleID(GUID::Splitter) as $ID) {
            if (IPS_GetInstance($ID)['ConnectionID'] == $Gateway) {
                $Splitters[$ID] = (string) IPS_GetProperty($ID, Property::NodeName);
            }
        }
        $Devices = [];
        foreach (IPS_GetInstanceListByModuleID(GUID::Device) as $ID) {
            $Devices[$ID] = IPS_GetInstance($ID)['ConnectionID'];
        }

        $this->RowID = 0;
        $Values = [];
        $Local = null;
        $Remote = [];
        foreach ($Network['Nodes'] as $Node) {
            if (($Network['Local'] != '') && ($Node['Addr64'] == $Network['Local'])) {
                $Local = $Node;
            } else {
                $Remote[] = $Node;
            }
        }

        // XBee am Gateway: Das Device hängt direkt am Gateway.
        $LocalName = (($Local !== null) && ($Local['Name'] != '')) ? $Local['Name'] : 'XBee';
        $LocalRow = [
            'Type'     => $this->Translate(($Local !== null) ? (self::TypeNames[$Local['DeviceType']] ?? 'Local XBee') : 'Local XBee'),
            'NodeName' => ($Local !== null) ? $Local['Name'] : '',
            'address'  => $Network['Local']
        ];
        $LocalCreate = array_merge([['moduleID' => GUID::Device, 'configuration' => new stdClass()]], $Chain);
        $this->AddRows($Values, array_keys($Devices, $Gateway), 0, $LocalName . ' IO', $LocalRow, $LocalCreate);

        // Entfernte XBee: Splitter, darunter das Device.
        $KnownNames = [];
        foreach ($Remote as $Node) {
            $Row = [
                'Type'     => isset(self::TypeNames[$Node['DeviceType']]) ? $this->Translate(self::TypeNames[$Node['DeviceType']]) : '',
                'NodeName' => $Node['Name'],
                'address'  => $Node['Addr64']
            ];
            if ($Node['Name'] == '') {
                // Ohne Node Identifier ist keine Zuordnung möglich, die Zeile dient nur als Hinweis.
                $Values[] = array_merge(['id' => ++$this->RowID, 'name' => $this->Translate('No Node Identifier')], $Row);
                continue;
            }
            $KnownNames[] = $Node['Name'];
            $SplitterCreate = array_merge([['moduleID' => GUID::Splitter, 'configuration' => [Property::NodeName => $Node['Name']]]], $Chain);
            $DeviceCreate = array_merge([['moduleID' => GUID::Device, 'configuration' => new stdClass()]], $SplitterCreate);
            $DeviceRow = array_merge($Row, ['Type' => $this->Translate('IO pins')]);
            $Rows = $this->AddRows($Values, array_keys($Splitters, $Node['Name'], true), 0, $Node['Name'], $Row, $SplitterCreate);
            foreach ($Rows as $RowID => $SplitterID) {
                $this->AddRows($Values, ($SplitterID > 0) ? array_keys($Devices, $SplitterID) : [], $RowID, $Node['Name'] . ' IO', $DeviceRow, $DeviceCreate);
            }
        }

        // Splitter ohne bekannten XBee, mit ihren Devices.
        foreach ($Splitters as $SplitterID => $NodeName) {
            if (in_array($NodeName, $KnownNames, true)) {
                continue;
            }
            $Row = ['Type' => '', 'NodeName' => $NodeName, 'address' => ''];
            $Rows = $this->AddRows($Values, [$SplitterID], 0, $NodeName, $Row, null);
            $DeviceIDs = array_keys($Devices, $SplitterID);
            if (count($DeviceIDs) > 0) {
                $this->AddRows($Values, $DeviceIDs, array_key_first($Rows), $NodeName . ' IO', array_merge($Row, ['Type' => $this->Translate('IO pins')]), null);
            }
        }
        return $Values;
    }

    /**
     * Fügt je vorhandener Instanz eine Zeile an, ohne Instanz eine Zeile zum Anlegen.
     *
     * @param array  $Values      Zeilen des Konfigurators, wird ergänzt.
     * @param int[]  $InstanceIDs Vorhandene Instanzen für diese Zeile.
     * @param int    $Parent      ID der übergeordneten Zeile, 0 für die oberste Ebene.
     * @param string $Name        Name der anzulegenden Instanz.
     * @param array  $Row         Weitere Spalten.
     * @param ?array $Create      Kette der anzulegenden Instanzen, null wenn es den XBee nicht gibt.
     *
     * @return array<int, int> ID der Zeile => InstanzID (0 = noch nicht vorhanden).
     */
    private function AddRows(array &$Values, array $InstanceIDs, int $Parent, string $Name, array $Row, ?array $Create): array
    {
        $Rows = [];
        foreach ((count($InstanceIDs) > 0) ? $InstanceIDs : [0] as $InstanceID) {
            $Value = array_merge(['id' => ++$this->RowID, 'parent' => $Parent, 'instanceID' => $InstanceID, 'name' => $Name, 'expanded' => true], $Row);
            if ($Create !== null) {
                $Value['create'] = $Create;
            }
            $Values[] = $Value;
            $Rows[$this->RowID] = $InstanceID;
        }
        return $Rows;
    }

    /**
     * Beschreibt das Gateway und dessen IO mit ihrer aktuellen Konfiguration als Ende der Kette.
     * Damit landen neue Instanzen an diesem Gateway, auch wenn es mehrere gibt.
     */
    private function ParentChain(int $Gateway): array
    {
        $Chain = [];
        $ID = $Gateway;
        while (($ID > 0) && IPS_InstanceExists($ID)) {
            $Instance = IPS_GetInstance($ID);
            $Chain[] = [
                'moduleID'      => $Instance['ModuleInfo']['ModuleID'],
                'configuration' => (object) json_decode(IPS_GetConfiguration($ID), true)
            ];
            $ID = $Instance['ConnectionID'];
        }
        return $Chain;
    }
}

/** @} */
