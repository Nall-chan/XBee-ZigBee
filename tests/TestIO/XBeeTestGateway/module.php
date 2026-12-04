<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../XBeeZBGateway/module.php';

/**
 * Test-Gateway: Das Gateway der Library mit kurzer Wartezeit, damit Tests die Zeitüberschreitung prüfen können.
 */
class XBeeTestGateway extends XBeeZigBeeGateway
{
    protected const ResponseTimeout = 100;
}
