<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/XBeeProtocol.php';
include_once __DIR__ . '/CoordinatorSimulator.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use XBeeZigBee\Address;
use XBeeZigBee\AtStatus;
use XBeeZigBee\DeliveryStatus;
use XBeeZigBee\Explicit;
use XBeeZigBee\Frame;
use XBeeZigBee\FrameParser;
use XBeeZigBee\FrameType;
use XBeeZigBee\IOSample;
use XBeeZigBee\Node;
use XBeeZigBee\NodeList;
use XBeeZigBee\ProtocolException;
use XBeeZigBee\Request;
use XBeeZigBee\Response;
use XBeeZigBee\Tests\CoordinatorSimulator;
use XBeeZigBee\Tests\SimulatedNode;

/**
 * Tests des Protokollcodes. Die Referenz-Frames stammen aus den Beispielen der Digi-Dokumentation 90002002
 * (Seiten der Frames 0x10, 0x17, 0x8B, 0x90, 0x92, 0x95, 0x97).
 */
class ProtocolTest extends TestCase
{
    private const Addr64 = "\x00\x13\xA2\x00\x12\x34\x56\x78";

    // Beispiele der Digi-Dokumentation
    private const Tx = '7E 00 14 10 52 00 13 A2 00 12 34 56 78 FF FE 00 00 54 78 44 61 74 61 91';
    private const TxBroadcast = '7E 00 17 10 00 00 00 00 00 00 00 FF FF FF FE 01 00 42 72 6F 61 64 63 61 73 74 60';
    private const RemoteAtSet = '7E 00 15 17 27 00 13 A2 00 12 34 56 78 FF FE 02 4E 49 52 65 6D 6F 74 65 F6';
    private const RemoteAtQuery = '7E 00 0F 17 FA 00 13 A2 00 12 34 56 78 FF FE 00 54 50 84';
    private const TxStatus = '7E 00 07 8B 52 12 34 02 00 01 D9';
    private const Rx = '7E 00 12 90 00 13 A2 00 87 65 43 21 56 14 01 54 78 44 61 74 61 B9';
    private const Sample = '7E 00 16 92 00 13 A2 00 12 34 56 78 87 AC 01 01 00 38 06 00 28 02 25 00 F8 EA';
    private const NodeIdButton = '7E 00 27 95 00 13 A2 00 12 34 56 78 FF FE C2 FF FE 00 13 A2 00 12 34 56 78 4C 48 37 35 00 FF FE 01 01 C1 05 10 1E 00 14 00 08 0D';
    private const NodeIdJoin = '7E 00 24 95 00 13 A2 00 87 65 43 21 77 92 02 77 92 00 13 A2 00 87 65 43 21 20 00 45 A3 02 02 C1 05 10 1E 00 12 00 27 13';
    private const RemoteAtOk = '7E 00 0F 97 27 00 13 A2 00 12 34 56 78 12 7E 4E 49 00 51';
    private const RemoteAtFail = '7E 00 0F 97 27 00 13 A2 00 12 34 56 78 FF FE 49 44 04 EA';
    private const RemoteAtValue = '7E 00 11 97 27 00 13 A2 00 12 34 56 78 FF FE 54 50 00 00 2F A8';

    public static function Bytes(string $Hex): string
    {
        return hex2bin(str_replace(' ', '', $Hex));
    }

    public static function ReferenceFrames(): array
    {
        $Result = [];
        foreach ((new ReflectionClass(self::class))->getConstants() as $Name => $Value) {
            if ($Name !== 'Addr64') {
                $Result[$Name] = [$Value];
            }
        }
        return $Result;
    }

    // ---------------------------------------------------------------- Frames bauen

    public function testBuildRequestsMatchReference(): void
    {
        $this->assertSame(self::Bytes(self::Tx), Request::Transmit(0x52, self::Addr64, Address::Unknown16, 'TxData')->ToBytes(false));
        $this->assertSame(self::Bytes(self::TxBroadcast), Request::Transmit(0, Address::Broadcast64, Address::Unknown16, 'Broadcast', 1)->ToBytes(false));
        $this->assertSame(self::Bytes(self::RemoteAtSet), Request::RemoteAtCommand(0x27, self::Addr64, Address::Unknown16, 'NI', 'Remote')->ToBytes(false));
        $this->assertSame(self::Bytes(self::RemoteAtQuery), Request::RemoteAtCommand(0xFA, self::Addr64, Address::Unknown16, 'TP', '', 0)->ToBytes(false));
    }

    public function testBuildAtCommand(): void
    {
        // 7E 00 04 08 01 4E 44 64: Summe 08+01+4E+44 = 0x9B, Prüfsumme 0xFF - 0x9B = 0x64
        $this->assertSame("\x7E\x00\x04\x08\x01ND\x64", Request::AtCommand(1, 'ND')->ToBytes(false));
    }

    public function testLengthAbove255(): void
    {
        $Bytes = (new Frame(FrameType::TransmitRequest, str_repeat('A', 300)))->ToBytes(false);
        $this->assertSame("\x01\x2D", substr($Bytes, 1, 2));
        $Result = FrameParser::Parse($Bytes, false);
        $this->assertCount(1, $Result->Frames);
        $this->assertSame(300, strlen($Result->Frames[0]->Data));
    }

    // ---------------------------------------------------------------- Frames zerlegen

    #[DataProvider('ReferenceFrames')]
    public function testParseAndRebuildReference(string $Hex): void
    {
        foreach ([false, true] as $Escaped) {
            $Result = FrameParser::Parse(self::Bytes($Hex), false);
            $this->assertSame([], $Result->Errors);
            $this->assertSame('', $Result->Rest);
            $this->assertCount(1, $Result->Frames);
            // Erneut gebaut und (ggf. maskiert) wieder zerlegt ergibt denselben Frame.
            $Again = FrameParser::Parse($Result->Frames[0]->ToBytes($Escaped), $Escaped);
            $this->assertSame([], $Again->Errors);
            $this->assertEquals($Result->Frames, $Again->Frames);
        }
        $this->assertSame(self::Bytes($Hex), $Result->Frames[0]->ToBytes(false));
    }

    public function testEscaping(): void
    {
        $Frame = new Frame(FrameType::ReceivePacket, "\x7E\x7D\x11\x13\x5E\x5D\x31\x33");
        $Bytes = $Frame->ToBytes(true);
        // Nach dem Startzeichen kommt keines der vier Zeichen mehr unmaskiert vor.
        $this->assertSame(0, preg_match('/[\x7E\x11\x13]/', substr($Bytes, 1)));
        $this->assertStringContainsString("\x7D\x5E\x7D\x5D\x7D\x31\x7D\x33\x5E\x5D\x31\x33", $Bytes);
        $Result = FrameParser::Parse($Bytes, true);
        $this->assertSame([], $Result->Errors);
        $this->assertEquals([$Frame], $Result->Frames);
    }

    public function testEscapedChecksumAndLength(): void
    {
        // 17 Bytes Nutzdaten ab Typ ergeben Länge 0x0011, das Längenbyte muss maskiert werden.
        $Frame = new Frame(FrameType::ReceivePacket, str_repeat("\x00", 16));
        $Bytes = $Frame->ToBytes(true);
        $this->assertSame("\x7E\x00\x7D\x31", substr($Bytes, 0, 4));
        $this->assertEquals([$Frame], FrameParser::Parse($Bytes, true)->Frames);
    }

    public function testDelimiterInPayloadWithoutEscaping(): void
    {
        $Frame = new Frame(FrameType::ReceivePacket, self::Addr64 . "\x12\x34\x01" . "\x7E\x00\x7E\x7E");
        $Result = FrameParser::Parse($Frame->ToBytes(false) . self::Bytes(self::TxStatus), false);
        $this->assertSame([], $Result->Errors);
        $this->assertCount(2, $Result->Frames);
        $this->assertEquals($Frame, $Result->Frames[0]);
    }

    /**
     * Jede Aufteilung des Datenstroms muss dieselben Frames liefern (Fragmentierung der seriellen Schnittstelle).
     */
    public function testFragmentationAtEveryPosition(): void
    {
        foreach ([false, true] as $Escaped) {
            $Frames = [
                new Frame(FrameType::ReceivePacket, self::Addr64 . "\x12\x34\x01" . "\x7D\x11Text\x13"),
                new Frame(FrameType::ModemStatus, "\x06"),
                new Frame(FrameType::AtCommandResponse, "\x01NI\x00Name")
            ];
            $Stream = '';
            foreach ($Frames as $Frame) {
                $Stream .= $Frame->ToBytes($Escaped);
            }
            for ($Cut = 0; $Cut <= strlen($Stream); $Cut++) {
                $First = FrameParser::Parse(substr($Stream, 0, $Cut), $Escaped);
                $Second = FrameParser::Parse($First->Rest . substr($Stream, $Cut), $Escaped);
                $this->assertSame([], array_merge($First->Errors, $Second->Errors), 'Cut ' . $Cut);
                $this->assertSame('', $Second->Rest, 'Cut ' . $Cut);
                $this->assertEquals($Frames, array_merge($First->Frames, $Second->Frames), 'Cut ' . $Cut);
            }
        }
    }

    public function testGarbageAndChecksumError(): void
    {
        $Good = self::Bytes(self::TxStatus);
        $Bad = substr($Good, 0, -1) . "\x00";
        foreach ([false, true] as $Escaped) {
            $Result = FrameParser::Parse("\x01\x02" . $Bad . $Good, $Escaped);
            $this->assertCount(1, $Result->Frames, 'Escaped ' . (int) $Escaped);
            $this->assertSame(FrameType::TransmitStatus, $Result->Frames[0]->Type);
            $this->assertNotEmpty($Result->Errors);
            $this->assertSame('', $Result->Rest);
        }
        $this->assertSame('', FrameParser::Parse("\x01\x02\x03", false)->Rest);
    }

    public function testInvalidLengthResyncs(): void
    {
        $Result = FrameParser::Parse("\x7E\xFF\xFF" . self::Bytes(self::TxStatus), false);
        $this->assertCount(1, $Result->Frames);
        $this->assertSame('', $Result->Rest);
    }

    public function testTransmitStatus(): void
    {
        $Frame = self::Frame(self::TxStatus);
        $this->assertSame(0x52, Response::FrameID($Frame));
        $this->assertSame(['FrameID' => 0x52, 'Addr16' => "\x12\x34", 'Retries' => 2, 'Delivery' => 0, 'Discovery' => 1], Response::TransmitStatus($Frame));
        $this->assertSame('Address not found', DeliveryStatus::ToString(0x24));
        $this->assertSame('0xEE', DeliveryStatus::ToString(0xEE));
    }

    public function testReceivePacket(): void
    {
        $Data = Response::ReceivePacket(self::Frame(self::Rx));
        $this->assertSame("\x00\x13\xA2\x00\x87\x65\x43\x21", $Data['Addr64']);
        $this->assertSame("\x56\x14", $Data['Addr16']);
        $this->assertSame(1, $Data['Options']);
        $this->assertSame('TxData', $Data['Payload']);
    }

    public function testExplicitReceiveReference(): void
    {
        // Beispiel aus der Digi-Doku (Explicit Receive Indicator - 0x91).
        $Data = Response::ExplicitReceive(self::Frame('7E 00 18 91 00 13 A2 00 87 65 43 21 87 BD E8 E8 00 11 C1 05 01 54 78 44 61 74 61 37'));
        $this->assertSame("\x00\x13\xA2\x00\x87\x65\x43\x21", $Data['Addr64']);
        $this->assertSame("\x87\xBD", $Data['Addr16']);
        $this->assertSame(Explicit::DataEndpoint, $Data['SourceEndpoint']);
        $this->assertSame(Explicit::DataEndpoint, $Data['DestinationEndpoint']);
        $this->assertSame(Explicit::ClusterData, $Data['Cluster']);
        $this->assertSame(Explicit::DigiProfile, $Data['Profile']);
        $this->assertSame(1, $Data['Options']);
        $this->assertSame('TxData', $Data['Payload']);
        $this->expectException(ProtocolException::class);
        Response::ExplicitReceive(new Frame(FrameType::ExplicitReceivePacket, str_repeat("\x00", 16)));
    }

    public function testIOSampleReference(): void
    {
        $Data = Response::IOSample(self::Frame(self::Sample));
        $this->assertSame(self::Addr64, $Data['Addr64']);
        $this->assertSame("\x87\xAC", $Data['Addr16']);
        // Maske 0x0038 = DIO3–DIO5, Werte 0x0028 = DIO3 und DIO5 high; Analog 0x06 = AD1, AD2
        $this->assertSame(['D3' => true, 'D4' => false, 'D5' => true], $Data['Sample']['Digital']);
        $this->assertSame(['AD1' => 0x0225, 'AD2' => 0x00F8], $Data['Sample']['Analog']);
        $this->assertNull($Data['Sample']['Supply']);
    }

    public function testIOSampleAnalogOnly(): void
    {
        // Ohne digitale Kanäle fehlen die zwei Bytes der Digitalwerte.
        $Sample = IOSample::Decode("\x01\x00\x00\x81\x02\x00\x0B\x00");
        $this->assertSame([], $Sample['Digital']);
        $this->assertSame(['AD0' => 0x0200], $Sample['Analog']);
        $this->assertSame(0x0B00, $Sample['Supply']);
    }

    public function testIOSampleDigitalHighPins(): void
    {
        // Maske 0x1C01 = D0, P0, P1, P2; Werte 0x0801 = D0 und P1
        $Sample = IOSample::Decode("\x01\x1C\x01\x00\x08\x01");
        $this->assertSame(['D0' => true, 'P0' => false, 'P1' => true, 'P2' => false], $Sample['Digital']);
    }

    public function testIOSampleTooShort(): void
    {
        $this->expectException(ProtocolException::class);
        IOSample::Decode("\x01\x00\x01\x01\x00\x01");
    }

    public function testMillivolt(): void
    {
        $this->assertSame(0.0, IOSample::ToMillivolt(0));
        $this->assertSame(1200.0, IOSample::ToMillivolt(0x3FF));
    }

    public function testNodeIdentification(): void
    {
        $Button = Response::NodeIdentification(self::Frame(self::NodeIdButton));
        $this->assertSame(self::Addr64, $Button['Addr64']);
        $this->assertSame(Address::Unknown16, $Button['Addr16']);
        $this->assertSame('LH75', $Button['Name']);
        $this->assertSame(Address::Unknown16, $Button['Parent']);
        $this->assertSame(Node::Router, $Button['DeviceType']);
        $this->assertSame(1, $Button['Event']);

        $Join = Response::NodeIdentification(self::Frame(self::NodeIdJoin));
        $this->assertSame("\x00\x13\xA2\x00\x87\x65\x43\x21", $Join['Addr64']);
        $this->assertSame("\x77\x92", $Join['Addr16']);
        $this->assertSame(' ', $Join['Name']);
        $this->assertSame("\x45\xA3", $Join['Parent']);
        $this->assertSame(Node::EndDevice, $Join['DeviceType']);
        $this->assertSame(2, $Join['Event']);
    }

    public function testRemoteAtResponse(): void
    {
        $Ok = Response::RemoteAtCommand(self::Frame(self::RemoteAtOk));
        $this->assertSame([0x27, self::Addr64, "\x12\x7E", 'NI', AtStatus::Ok, ''], array_values($Ok));
        $Fail = Response::RemoteAtCommand(self::Frame(self::RemoteAtFail));
        $this->assertSame(AtStatus::TransmissionFailure, $Fail['Status']);
        $this->assertSame('Transmission failure', AtStatus::ToString($Fail['Status']));
        $Value = Response::RemoteAtCommand(self::Frame(self::RemoteAtValue));
        $this->assertSame('TP', $Value['Command']);
        $this->assertSame("\x00\x2F", $Value['Value']);
    }

    public function testWrongTypeAndShortFrame(): void
    {
        try {
            Response::TransmitStatus(self::Frame(self::Rx));
            $this->fail('no exception');
        } catch (ProtocolException $e) {
            $this->assertStringContainsString('Receive Packet', $e->getMessage());
        }
        $this->expectException(ProtocolException::class);
        Response::AtCommand(new Frame(FrameType::AtCommandResponse, "\x01NI"));
    }

    // ---------------------------------------------------------------- Node-Liste

    public function testNodeListRenameAndRejoin(): void
    {
        $List = new NodeList();
        $List->Update(new Node(self::Addr64, "\x12\x34", 'Alt'));
        $List->Update(new Node(self::Addr64, "\x12\x34", 'Neu'));
        $this->assertNull($List->GetByName('Alt'));
        $this->assertCount(1, $List->GetAll());
        // Neue 16-Bit-Adresse nach erneutem Beitritt
        $this->assertSame('Neu', $List->Touch(self::Addr64, "\xAB\xCD")->Name);
        $this->assertSame("\xAB\xCD", $List->GetByName('Neu')->Addr16);
        // Unbekannte Adressen überschreiben die bekannte nicht
        $List->Touch(self::Addr64, Address::Unknown16);
        $List->Touch(self::Addr64, Address::Failed16);
        $this->assertSame("\xAB\xCD", $List->GetByAddr64(self::Addr64)->Addr16);
        $this->assertNull($List->Touch("\x00\x00\x00\x00\x00\x00\x00\x09", "\x00\x01"));
        // Die Liste übersteht serialize (Instanz-Buffer).
        $Copy = unserialize(serialize($List));
        $this->assertEquals($List, $Copy);
        $List->Remove(self::Addr64);
        $this->assertSame([], $List->GetAll());
    }

    // ---------------------------------------------------------------- Simulator

    #[DataProvider('EscapeModes')]
    public function testSimulatorRoundTrip(bool $Escaped): void
    {
        $Sim = new CoordinatorSimulator($Escaped);
        $Router = $Sim->AddNode(new SimulatedNode(self::Addr64, "\x12\x34", 'Router1', Node::Router, "\x00\x00"));
        $Sensor = $Sim->AddNode(new SimulatedNode("\x00\x13\xA2\x00\x7E\x11\x13\x7D", "\x7E\x11", 'Sensor', Node::EndDevice, "\x12\x34"));
        $Send = function (Frame $Frame) use ($Sim, $Escaped): array
        {
            $Result = FrameParser::Parse($Sim->Write($Frame->ToBytes($Escaped)), $Escaped);
            $this->assertSame([], $Result->Errors);
            $this->assertSame('', $Result->Rest);
            return $Result->Frames;
        };

        // Eigene Adresse und Name
        $Answer = Response::AtCommand($Send(Request::AtCommand(1, 'NI'))[0]);
        $this->assertSame([1, 'NI', AtStatus::Ok, 'COORD'], array_values($Answer));

        // Node Discovery: eine Antwort je Node
        $List = new NodeList();
        foreach ($Send(Request::AtCommand(2, 'ND')) as $Frame) {
            $Found = Response::NodeDiscovery(Response::AtCommand($Frame)['Value']);
            $List->Update(new Node($Found['Addr64'], $Found['Addr16'], $Found['Name'], $Found['DeviceType'], $Found['Parent']));
        }
        $this->assertCount(2, $List->GetAll());
        $Node = $List->GetByName('Sensor');
        $this->assertSame($Sensor->Addr64, $Node->Addr64);
        $this->assertSame(Node::EndDevice, $Node->DeviceType);

        // Pin konfigurieren und Sample lesen (nur analog, mit Versorgungsspannung)
        $Set = Response::RemoteAtCommand($Send(Request::RemoteAtCommand(3, $Node->Addr64, $Node->Addr16, 'D1', "\x02"))[0]);
        $this->assertSame(AtStatus::Ok, $Set['Status']);
        $Sensor->AnalogInputs['AD1'] = 0x0123;
        $Sensor->Supply = 0x0A00;
        $Sample = IOSample::Decode(Response::RemoteAtCommand($Send(Request::RemoteAtCommand(4, $Node->Addr64, $Node->Addr16, 'IS'))[0])['Value']);
        $this->assertSame(['Digital' => [], 'Analog' => ['AD1' => 0x0123], 'Supply' => 0x0A00], $Sample);

        // Ohne konfigurierte Pins meldet IS einen Fehler
        $this->assertSame(AtStatus::Error, Response::RemoteAtCommand($Send(Request::RemoteAtCommand(5, $Router->Addr64, $Router->Addr16, 'IS'))[0])['Status']);

        // Nutzdaten senden, auch mit Sonderzeichen
        $Status = Response::TransmitStatus($Send(Request::Transmit(6, $Node->Addr64, $Node->Addr16, "A\x7E\x7D\x11\x13Z"))[0]);
        $this->assertSame(DeliveryStatus::Success, $Status['Delivery']);
        $this->assertSame(["A\x7E\x7D\x11\x13Z"], $Sensor->Received);

        // Node nicht erreichbar: Status mit Adresse 0xFFFD, FrameID bleibt die der Anfrage
        $Sensor->Online = false;
        $Status = Response::TransmitStatus($Send(Request::Transmit(7, $Node->Addr64, $Node->Addr16, 'x'))[0]);
        $this->assertSame([7, Address::Failed16, 0, DeliveryStatus::AddressNotFound, 1], array_values($Status));
        $this->assertSame(AtStatus::TransmissionFailure, Response::RemoteAtCommand($Send(Request::RemoteAtCommand(8, $Node->Addr64, $Node->Addr16, 'NI'))[0])['Status']);

        // FrameID 0: keine Antwort
        $this->assertSame([], $Send(Request::AtCommand(0, 'NI')));

        // Unaufgeforderte Frames
        $Router->Parameters['D0'] = "\x03";
        $Router->DigitalInputs['D0'] = true;
        $Stream = $Sim->ModemStatus(0x06) . $Sim->ReceivePacket($Router, 'Hallo') . $Sim->IOSample($Router) . $Sim->NodeIdentification($Router);
        $Frames = FrameParser::Parse($Stream, $Escaped)->Frames;
        $this->assertCount(4, $Frames);
        $this->assertSame(0x06, Response::ModemStatus($Frames[0]));
        $this->assertSame('Hallo', Response::ReceivePacket($Frames[1])['Payload']);
        $this->assertSame(['D0' => true], Response::IOSample($Frames[2])['Sample']['Digital']);
        $this->assertSame('Router1', Response::NodeIdentification($Frames[3])['Name']);
    }

    public static function EscapeModes(): array
    {
        return ['API1' => [false], 'API2' => [true]];
    }

    // ---------------------------------------------------------------- Frames dekodieren

    private static function Frame(string $Hex): Frame
    {
        return FrameParser::Parse(self::Bytes($Hex), false)->Frames[0];
    }
}
