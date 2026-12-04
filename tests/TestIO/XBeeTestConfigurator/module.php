<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../XBeeZBConfigurator/module.php';

/**
 * Test-Konfigurator: Der Konfigurator der Library, der Aktualisierungen des Formulars für die Tests festhält.
 */
class XBeeTestConfigurator extends XBeeZigBeeConfigurator
{
    /** @var array[] Aufrufe von UpdateFormField: Feld, Parameter, Wert. */
    public static array $FormUpdates = [];

    protected function UpdateFormField(string $Field, string $Parameter, mixed $Value): bool
    {
        self::$FormUpdates[] = [$Field, $Parameter, $Value];
        return true;
    }
}
