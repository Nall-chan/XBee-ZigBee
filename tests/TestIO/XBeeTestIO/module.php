<?php

declare(strict_types=1);

use XBeeZigBee\Tests\CoordinatorSimulator;

/**
 * Test-IO: Reicht gesendete Bytes an den Coordinator-Simulator und liefert dessen Antwort sofort an die Kinder zurück.
 */
class XBeeTestIO extends IPSModule
{
    /** Simulator der seriellen Gegenstelle; null = Gegenstelle antwortet nicht. */
    public static ?CoordinatorSimulator $Simulator = null;

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('Port', 'COM-TEST');
    }

    public function ForwardData($JSONString)
    {
        $Data = json_decode($JSONString, true);
        if (self::$Simulator === null) {
            return '';
        }
        $this->Push(self::$Simulator->Write(mb_convert_encoding($Data['Buffer'], 'ISO-8859-1', 'UTF-8')));
        return '';
    }

    /**
     * Sendet Bytes der Gegenstelle an die Kinder.
     */
    public function Push(string $Bytes)
    {
        if ($Bytes === '') {
            return;
        }
        $this->SendDataToChildren(json_encode([
            'DataID' => '{018EF6B5-AB94-40C6-AA53-46943E824ACF}',
            'Buffer' => mb_convert_encoding($Bytes, 'UTF-8', 'ISO-8859-1')
        ]));
    }
}
