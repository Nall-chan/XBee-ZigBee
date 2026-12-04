<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/CoordinatorSimulator.php';
include_once __DIR__ . '/../libs/XBeeModule.php';

use PHPUnit\Framework\TestCase;
use XBeeZigBee\GUID;
use XBeeZigBee\ModemStatus;
use XBeeZigBee\Property;
use XBeeZigBee\Status;
use XBeeZigBee\Tests\CoordinatorSimulator;
use XBeeZigBee\Tests\SimulatedNode;
use XBeeZigBee\Variables;

/**
 * Testet Gateway, Splitter und Device als Instanzen gegen den Coordinator-Simulator.
 */
class ModuleTest extends TestCase
{
    private const TestIO = '{3F9A6D27-8B14-4C05-B7E2-91D0A6C4E5F3}';
    private const TestGateway = '{FE09A822-8D2E-4192-8230-81D0E45DBF71}';
    private const NodeName = 'NODE/1';
    private const ModuleDirs = ['XBeeZBGateway', 'XBeeZBSplitter', 'XBeeZBDevice', 'XBeeZBConfigurator'];

    private CoordinatorSimulator $Simulator;
    private SimulatedNode $Node;
    private int $IO;
    private int $Gateway;

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestIO/library.json');
        parent::setUp();
        $this->Simulator = new CoordinatorSimulator(true);
        $this->Node = $this->Simulator->AddNode(new SimulatedNode("\x00\x13\xA2\x00\x40\x7D\x11\x13", "\x12\x34", self::NodeName));
        XBeeTestIO::$Simulator = $this->Simulator;
        $this->IO = IPS_CreateInstance(self::TestIO);
        $this->Gateway = $this->CreateChild(GUID::Gateway, $this->IO, [Property::API2 => true]);
    }

    public function testGatewayBecomesActiveAndDiscoversNodes(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->Gateway)['InstanceStatus']);
        $this->assertSame('COM-TEST', IPS_GetObject($this->Gateway)['ObjectSummary']);
        $Commands = array_map(fn ($Frame) => substr($Frame->Data, 1, 2), $this->Simulator->Requests);
        $this->assertSame(['AP', 'SH', 'SL', 'ND'], $Commands);
    }

    public function testGatewayReportsWrongApiMode(): void
    {
        $this->expectOutputString($this->Intf($this->Gateway)->Translate('API mode of the coordinator does not match the configuration.') . PHP_EOL);
        $this->Simulator->Local->Parameters['AP'] = "\x01";
        IPS_ApplyChanges($this->Gateway);
        $this->assertSame(Status::WrongApiMode, IPS_GetInstance($this->Gateway)['InstanceStatus']);
    }

    public function testModemStatusVariable(): void
    {
        $this->Intf($this->IO)->Push($this->Simulator->ModemStatus(0x06));
        $this->assertSame(0x06, GetValue(IPS_GetObjectIDByIdent(Variables::ModemStatus, $this->Gateway)));
    }

    public function testModemStatusTextsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../XBeeZBGateway/locale.json'), true)['translations']['de'];
        foreach (ModemStatus::Names as $Text) {
            $this->assertArrayHasKey($Text, $Locale);
        }
    }

    public function testDeviceOnGatewayReadsLocalPins(): void
    {
        $this->Simulator->Local->Parameters['D1'] = "\x03";
        $this->Simulator->Local->Parameters['D4'] = "\x05";
        $this->Simulator->Local->DigitalInputs['D1'] = true;
        $Device = $this->CreateChild(GUID::Device, $this->Gateway);
        // Die Konfiguration wird beim ersten ApplyChanges gelesen.
        $D4 = IPS_GetObjectIDByIdent('D4', $Device);
        $this->assertTrue(GetValue($D4));
        $this->assertSame($Device, IPS_GetVariable($D4)['VariableAction']);
        $this->assertTrue($this->Intf($Device)->RequestState());
        $this->assertTrue(GetValue(IPS_GetObjectIDByIdent('D1', $Device)));
    }

    public function testDeviceOnSplitterWritesAndReads(): void
    {
        $this->Node->Parameters['D0'] = "\x02";
        $this->Node->Parameters['D4'] = "\x04";
        $this->Node->AnalogInputs['AD0'] = 1023;
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Device = $this->CreateChild(GUID::Device, $Splitter, [Property::EmulateStatus => true]);
        $Intf = $this->Intf($Device);

        $this->assertTrue($Intf->WriteBoolean('D4', true));
        $this->assertSame("\x05", $this->Node->Parameters['D4']);
        $this->assertTrue(GetValue(IPS_GetObjectIDByIdent('D4', $Device)));

        $this->assertTrue($Intf->RequestState());
        $this->assertSame(1200, GetValue(IPS_GetObjectIDByIdent('AD0', $Device)));

        $this->assertSame(strtoupper(bin2hex(self::NodeName)), $Intf->ReadParameterHex('NI'));
        $this->assertTrue($Intf->WriteParameterHex('IR', '2710'));
        $this->assertSame("\x27\x10", $this->Node->Parameters['IR']);
        $this->assertSame('2710', $Intf->ReadParameterHex('IR'));

        // Ein Pin wird über WriteParameterHex zum Ausgang: Variable und Aktion entstehen.
        $this->assertTrue($Intf->WriteParameterHex('D5', '05'));
        $D5 = IPS_GetObjectIDByIdent('D5', $Device);
        $this->assertTrue(GetValue($D5));
        $this->assertSame($Device, IPS_GetVariable($D5)['VariableAction']);
    }

    public function testDeprecatedParameterFunctionsStillWork(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Device = $this->CreateChild(GUID::Device, $Splitter);
        $Intf = $this->Intf($Device);
        $this->assertTrue($Intf->WriteParameter('IR', "\x27\x10"));
        $this->assertSame("\x27\x10", $this->Node->Parameters['IR']);
        $this->assertSame("\x27\x10", $Intf->ReadParameter('IR'));
    }

    public function testCommandsWithoutValue(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Remote = $this->Intf($this->CreateChild(GUID::Device, $Splitter));
        $Local = $this->Intf($this->CreateChild(GUID::Device, $this->Gateway));
        $this->assertTrue($Remote->WriteParameterHex('WR', ''));
        $this->assertTrue($Remote->WriteParameterHex('AC', ''));
        $this->assertSame(['WR', 'AC'], $this->Node->Executed);
        $this->assertTrue($Local->WriteParameterHex('WR', ''));
        $this->assertSame(['WR'], $this->Simulator->Local->Executed);
        // Ein Wert wird nicht gesendet, sondern abgelehnt.
        $this->expectOutputString(sprintf($Local->Translate('Command %s does not take a value.'), 'WR') . PHP_EOL);
        $this->assertFalse($Local->WriteParameterHex('WR', '01'));
        $this->assertSame(['WR'], $this->Simulator->Local->Executed);
    }

    public function testWriteParameterHexRejectsInvalidValue(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Device = $this->CreateChild(GUID::Device, $Splitter);
        $Intf = $this->Intf($Device);
        $Requests = count($this->Simulator->Requests);
        $this->expectOutputString($Intf->Translate('Value is not a valid hex string.') . PHP_EOL . $Intf->Translate('Value is not a valid hex string.') . PHP_EOL);
        $this->assertFalse($Intf->WriteParameterHex('IR', '271'));
        $this->assertFalse($Intf->WriteParameterHex('IR', 'zz'));
        $this->assertCount($Requests, $this->Simulator->Requests);
    }

    public function testPublicFunctionsDoNotCollideWithPhp(): void
    {
        foreach (['XBeeZigBeeGateway', 'XBeeZigBeeSplitter', 'XBeeZigBeeDevice'] as $Class) {
            foreach ((new ReflectionClass($Class))->getMethods(ReflectionMethod::IS_PUBLIC) as $Method) {
                $Function = 'XBEE_' . $Method->getName();
                if (function_exists($Function)) {
                    $this->assertFalse((new ReflectionFunction($Function))->isInternal(), $Function);
                }
            }
        }
        $this->assertTrue(true);
    }

    public function testDeviceRejectsWriteToInput(): void
    {
        $this->Node->Parameters['D1'] = "\x03";
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Device = $this->CreateChild(GUID::Device, $Splitter);
        $Intf = $this->Intf($Device);
        $this->expectOutputString(sprintf($Intf->Translate('Pin %s is not configured as output.'), 'D1') . PHP_EOL);
        $this->assertFalse($Intf->WriteBoolean('D1', true));
        $this->assertSame("\x03", $this->Node->Parameters['D1']);
    }

    public function testIOSampleReachesOnlyMatchingDevice(): void
    {
        $Other = $this->Simulator->AddNode(new SimulatedNode("\x00\x13\xA2\x00\x40\x7D\x22\x24", "\x56\x78", 'NODE'));
        $this->Intf($this->Gateway)->NodeDiscovery();
        $this->Node->Parameters['D1'] = "\x03";
        $this->Node->DigitalInputs['D1'] = true;
        $this->Node->Supply = 0x0AAA;
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Device = $this->CreateChild(GUID::Device, $Splitter);
        $OtherSplitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => 'NODE']);
        $OtherDevice = $this->CreateChild(GUID::Device, $OtherSplitter);

        // Der Node hat nach einem Rejoin eine neue 16-Bit-Adresse; maßgeblich ist die 64-Bit-Adresse.
        $this->Node->Addr16 = "\x9A\xBC";
        $this->Intf($this->IO)->Push($this->Simulator->IOSample($this->Node));

        $this->assertTrue(GetValue(IPS_GetObjectIDByIdent('D1', $Device)));
        $this->assertEqualsWithDelta(3.202, GetValue(IPS_GetObjectIDByIdent(Variables::Supply, $Device)), 0.001);
        $this->assertFalse(@IPS_GetObjectIDByIdent(Variables::Supply, $OtherDevice));
        $this->assertNotNull($Other);
    }

    public function testSplitterTransmitsInBlocksAndReceives(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Payload = random_bytes(150);
        $this->Intf($Splitter)->ForwardData(json_encode(['DataID' => GUID::SerialTX, 'Buffer' => bin2hex($Payload)]));
        $this->assertSame([66, 66, 18], array_map('strlen', $this->Node->Received));
        $this->assertSame($Payload, implode('', $this->Node->Received));
    }

    public function testSplitterReportsFailedDelivery(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Intf = $this->Intf($Splitter);
        $this->Node->Online = false;
        $this->expectOutputString(sprintf($Intf->Translate('Transmission failed: %s'), $Intf->Translate('Address not found')) . PHP_EOL);
        $Intf->ForwardData(json_encode(['DataID' => GUID::SerialTX, 'Buffer' => bin2hex(str_repeat('A', 150))]));
        // Nach dem ersten Fehler wird kein weiterer Block gesendet.
        $Transmits = array_filter($this->Simulator->Requests, fn ($Frame) => $Frame->Type == 0x10);
        $this->assertCount(1, $Transmits);
    }

    public function testSplitterWithoutNodeNameIsInError(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway);
        $this->assertSame(Status::NoNodeName, IPS_GetInstance($Splitter)['InstanceStatus']);
    }

    public function testUnknownNodeIsReported(): void
    {
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => 'MISSING']);
        $this->expectOutputString(sprintf($this->Intf($this->Gateway)->Translate('Node %s is unknown.'), 'MISSING') . PHP_EOL);
        $this->Intf($Splitter)->ForwardData(json_encode(['DataID' => GUID::SerialTX, 'Buffer' => bin2hex('x')]));
    }

    public function testConfiguratorOffersSplitterAndDevices(): void
    {
        $Configurator = $this->CreateChild(GUID::Configurator, $this->Gateway);
        $this->assertSame('COM-TEST', IPS_GetObject($Configurator)['ObjectSummary']);
        $Values = $this->ConfiguratorValues($Configurator);
        $this->assertCount(3, $Values);

        // XBee am Gateway: Device direkt am Gateway, Adresse aus SH und SL.
        $this->assertSame(0, $Values[0]['instanceID']);
        $this->assertSame('0013A20040000001', $Values[0]['address']);
        $this->assertSame([GUID::Device, GUID::Gateway, self::TestIO], array_column($Values[0]['create'], 'moduleID'));
        $this->assertSame(true, $Values[0]['create'][1]['configuration'][Property::API2]);

        // Entfernter XBee: Splitter, darunter das Device.
        $this->assertSame(self::NodeName, $Values[1]['name']);
        $this->assertSame('0013A200407D1113', $Values[1]['address']);
        $this->assertSame(0, $Values[1]['parent']);
        $this->assertSame([GUID::Splitter, GUID::Gateway, self::TestIO], array_column($Values[1]['create'], 'moduleID'));
        $this->assertSame([Property::NodeName => self::NodeName], $Values[1]['create'][0]['configuration']);
        $this->assertSame($Values[1]['id'], $Values[2]['parent']);
        $this->assertSame([GUID::Device, GUID::Splitter, GUID::Gateway, self::TestIO], array_column($Values[2]['create'], 'moduleID'));
        $this->assertSame([], $Values[2]['create'][0]['configuration']);
    }

    public function testConfiguratorMatchesExistingInstances(): void
    {
        $Configurator = $this->CreateChild(GUID::Configurator, $this->Gateway);
        $Local = $this->CreateChild(GUID::Device, $this->Gateway);
        $Splitter = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => self::NodeName]);
        $Device = $this->CreateChild(GUID::Device, $Splitter);
        // Das Device am verwaisten Splitter meldet beim Lesen der Pins, dass der Node fehlt.
        $this->expectOutputRegex('/GONE/');
        $Orphan = $this->CreateChild(GUID::Splitter, $this->Gateway, [Property::NodeName => 'GONE']);
        $OrphanDevice = $this->CreateChild(GUID::Device, $Orphan);

        $Values = $this->ConfiguratorValues($Configurator);
        $this->assertSame([$Local, $Splitter, $Device, $Orphan, $OrphanDevice], array_column($Values, 'instanceID'));
        // Die Hardware kennt die ersten drei Zeilen, sie tragen create; die verwaisten Instanzen nicht.
        $this->assertSame([true, true, true, false, false], array_map(fn ($Value) => isset($Value['create']), $Values));
        $this->assertSame($Values[3]['id'], $Values[4]['parent']);
        $this->assertSame('GONE', $Values[3]['NodeName']);
    }

    public function testConfiguratorIgnoresInstancesOfOtherGateways(): void
    {
        $Configurator = $this->CreateChild(GUID::Configurator, $this->Gateway);
        $OtherIO = IPS_CreateInstance(self::TestIO);
        $OtherGateway = $this->CreateChild(GUID::Gateway, $OtherIO, [Property::API2 => true]);
        $this->CreateChild(GUID::Splitter, $OtherGateway, [Property::NodeName => self::NodeName]);
        $this->CreateChild(GUID::Device, $OtherGateway);
        $this->assertSame([0, 0, 0], array_column($this->ConfiguratorValues($Configurator), 'instanceID'));
    }

    public function testConfiguratorMarksNodeWithoutNameAndLocalNode(): void
    {
        $this->Simulator->AddNode(new SimulatedNode("\x00\x13\xA2\x00\x40\x7D\x22\x22", "\x56\x78", '', XBeeZigBee\Node::EndDevice));
        // Der Coordinator meldet sich im Node Discovery auch selbst.
        $this->Simulator->AddNode(new SimulatedNode($this->Simulator->Local->Addr64, "\x00\x00", 'COORD', XBeeZigBee\Node::Coordinator));
        IPS_ApplyChanges($this->Gateway);
        $Configurator = $this->CreateChild(GUID::Configurator, $this->Gateway);
        $Values = $this->ConfiguratorValues($Configurator);
        $this->assertCount(4, $Values);
        $this->assertSame('COORD IO', $Values[0]['name']);
        $this->assertSame('COORD', $Values[0]['NodeName']);
        $this->assertSame($this->Intf($Configurator)->Translate('Coordinator'), $Values[0]['Type']);
        $this->assertSame('0013A200407D2222', $Values[3]['address']);
        $this->assertArrayNotHasKey('create', $Values[3]);
        $this->assertArrayNotHasKey('instanceID', $Values[3]);
    }

    public function testConfiguratorWithoutGatewayShowsHint(): void
    {
        $Configurator = IPS_CreateInstance(GUID::Configurator);
        IPS_ApplyChanges($Configurator);
        $Form = json_decode($this->Intf($Configurator)->GetConfigurationForm(), true);
        $this->assertTrue($Form['actions'][0]['visible']);
        $this->assertSame([], $Form['actions'][1]['values']);
    }

    public function testConfiguratorTextsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../XBeeZBConfigurator/locale.json'), true)['translations']['de'];
        foreach (['Coordinator', 'Router', 'End device', 'Local XBee', 'IO pins', 'No Node Identifier'] as $Text) {
            $this->assertArrayHasKey($Text, $Locale);
        }
        // Fremde Instanzen werden erst gelesen, wenn der Kernel bereit ist.
        $Source = file_get_contents(__DIR__ . '/../XBeeZBConfigurator/module.php');
        $this->assertSame(3, substr_count($Source, 'IPS_GetKernelRunlevel() != KR_READY'));
    }

    public function testTestGatewayMatchesGateway(): void
    {
        $Gateway = json_decode(file_get_contents(__DIR__ . '/../XBeeZBGateway/module.json'), true);
        $Test = json_decode(file_get_contents(__DIR__ . '/TestIO/XBeeTestGateway/module.json'), true);
        foreach (['type', 'parentRequirements', 'childRequirements', 'implemented'] as $Key) {
            $this->assertSame($Gateway[$Key], $Test[$Key], $Key);
        }
    }

    public function testGatewayWithoutResponseGoesToErrorAndStopsAsking(): void
    {
        $this->Simulator->Silent = true;
        $Requests = count($this->Simulator->Requests);
        $this->expectOutputString('No response from coordinator.' . PHP_EOL);
        $Gateway = $this->CreateChild(self::TestGateway, IPS_CreateInstance(self::TestIO), [Property::API2 => true]);
        $this->assertSame(Status::NoResponse, IPS_GetInstance($Gateway)['InstanceStatus']);
        // Nach der unbeantworteten Abfrage des API-Modus folgt keine weitere Anfrage.
        $Commands = array_map(fn ($Frame) => substr($Frame->Data, 1, 2), array_slice($this->Simulator->Requests, $Requests));
        $this->assertSame(['AP'], $Commands);
    }

    public function testTimeoutIsReportedAndNextRequestWorks(): void
    {
        $Gateway = $this->CreateChild(self::TestGateway, IPS_CreateInstance(self::TestIO), [Property::API2 => true]);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Gateway)['InstanceStatus']);
        $Local = $this->Intf($this->CreateChild(GUID::Device, $Gateway));
        $Splitter = $this->CreateChild(GUID::Splitter, $Gateway, [Property::NodeName => self::NodeName]);
        $Remote = $this->Intf($this->CreateChild(GUID::Device, $Splitter));

        $this->Simulator->Silent = true;
        $Start = microtime(true);
        $this->expectOutputString(str_repeat('No response from coordinator.' . PHP_EOL, 3));
        $this->assertSame('', $Local->ReadParameterHex('NI'));
        $this->assertSame('', $Remote->ReadParameterHex('NI'));
        $this->Intf($Splitter)->ForwardData(json_encode(['DataID' => GUID::SerialTX, 'Buffer' => bin2hex('Hello')]));
        $Elapsed = microtime(true) - $Start;
        // Drei Anfragen warten je 100 ms (Wartezeit des Test-Gateways), nicht die 5 s des Gateways.
        $this->assertGreaterThan(0.3, $Elapsed);
        $this->assertLessThan(2.0, $Elapsed);
        // Die Zeitüberschreitung ändert den Status nicht und hinterlässt keine offene Anfrage.
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Gateway)['InstanceStatus']);
        $this->assertSame([], $this->Intf($Gateway)->Responses);

        $this->Simulator->Silent = false;
        $this->assertSame(strtoupper(bin2hex('COORD')), $Local->ReadParameterHex('NI'));
        $this->assertSame(strtoupper(bin2hex(self::NodeName)), $Remote->ReadParameterHex('NI'));
    }

    public function testModuleNamesAreTranslatable(): void
    {
        foreach (self::ModuleDirs as $Dir) {
            $Module = json_decode(file_get_contents(__DIR__ . '/../' . $Dir . '/module.json'), true);
            $Locale = json_decode(file_get_contents(__DIR__ . '/../' . $Dir . '/locale.json'), true)['translations']['de'];
            $this->assertSame([], $Module['aliases']);
            $this->assertArrayHasKey($Module['name'], $Locale);
        }
    }

    public function testEveryTranslateCallHasTranslation(): void
    {
        foreach (self::ModuleDirs as $Dir) {
            $Locale = json_decode(file_get_contents(__DIR__ . '/../' . $Dir . '/locale.json'), true)['translations']['de'];
            $Texts = [];
            preg_match_all('/Translate\(\'((?:[^\'\\\\]|\\\\.)*)\'\)/', file_get_contents(__DIR__ . '/../' . $Dir . '/module.php'), $Matches);
            $Texts = $Matches[1];
            preg_match_all('/"caption": "((?:[^"\\\\]|\\\\.)*)"/', file_get_contents(__DIR__ . '/../' . $Dir . '/form.json'), $Matches);
            foreach (array_merge($Texts, $Matches[1]) as $Text) {
                $this->assertArrayHasKey(stripcslashes($Text), $Locale, $Dir);
            }
        }
    }

    public function testNoErrorOutputViaTriggerError(): void
    {
        foreach (self::ModuleDirs as $Dir) {
            $Source = file_get_contents(__DIR__ . '/../' . $Dir . '/module.php');
            $this->assertStringNotContainsString('trigger_error', $Source);
            $this->assertStringNotContainsString('IPS_Sleep', $Source);
        }
    }

    private function CreateChild(string $ModuleID, int $Parent, array $Configuration = []): int
    {
        $ID = IPS_CreateInstance($ModuleID);
        IPS_ConnectInstance($ID, $Parent);
        IPS_SetConfiguration($ID, json_encode((object) $Configuration));
        IPS_ApplyChanges($ID);
        return $ID;
    }

    /**
     * Liefert die Zeilen des Konfigurators.
     */
    private function ConfiguratorValues(int $ID): array
    {
        $Form = json_decode($this->Intf($ID)->GetConfigurationForm(), true);
        $this->assertFalse($Form['actions'][0]['visible']);
        $this->assertSame('Configurator', $Form['actions'][1]['type']);
        return $Form['actions'][1]['values'];
    }

    private function Intf(int $ID): object
    {
        return IPS\InstanceManager::getInstanceInterface($ID);
    }
}
