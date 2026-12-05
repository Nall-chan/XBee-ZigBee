[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-xbee-serie-2-zigbee-netzwerk/38339)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/XBee-ZigBee/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)
[![Run Tests](https://github.com/Nall-chan/XBee-ZigBee/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# XBee ZigBee Device <!-- omit in toc -->

Bildet die IO-Pins eines XBee als Statusvariablen ab und liest und schreibt dessen Parameter.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Digitale Eingänge, digitale Ausgänge und Analogeingänge eines XBee als Statusvariablen.  
- Digitale Ausgänge sind aus der Visualisierung und per Skript schaltbar.  
- Empfang von IO-Samples, die der XBee zyklisch (`IR`) oder bei Änderung eines Eingangs (`IC`) sendet.  
- Abfrage der Pins auf Anforderung oder in einem einstellbaren Intervall.  
- Lesen und Schreiben der Parameter (AT-Kommandos) des XBee.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- Für die Pins eines entfernten XBee: ein [XBee ZigBee Splitter](../XBeeZBSplitter/README.md) mit dem Node Identifier dieses XBee  
- Für die Pins des Coordinators: ein [XBee ZigBee Gateway](../XBeeZBGateway/README.md)  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [XBee ZigBee Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Das Modul ist im Dialog `Instanz hinzufügen` unter dem Hersteller `Digi` oder über den Schnellfilter `XBee` zu finden. In der deutschen Konsole heißt es `XBee ZigBee Gerät`.  

> [!TIP]
> Der [XBee ZigBee Konfigurator](../XBeeZBConfigurator/README.md) zeigt die gefundenen XBee und legt das Device an der richtigen übergeordneten Instanz an.

![Instanz hinzufügen](../imgs/create.png)  

Die übergeordnete Instanz bestimmt, zu welchem XBee die Instanz gehört:  

- [XBee ZigBee Splitter](../XBeeZBSplitter/README.md): die Pins des entfernten XBee dieses Splitters  
- [XBee ZigBee Gateway](../XBeeZBGateway/README.md): die Pins des Coordinators  

![Konfiguration](imgs/config.png)  

| Eigenschaft                                |     Name      |   Typ   | Standardwert | Beschreibung                                                                                              |
| :----------------------------------------- | :-----------: | :-----: | :----------: | :-------------------------------------------------------------------------------------------------------- |
| Intervall für die Abfrage der Pin-Zustände |   Interval    | integer |      0       | Abstand in Sekunden, in dem die Zustände der Pins abgefragt werden; `0` = keine zyklische Abfrage          |
| Status emulieren                           | EmulateStatus | boolean |    false     | `true`: Beim Schalten eines Ausgangs wird die Statusvariable sofort gesetzt, ohne auf ein IO-Sample zu warten |

Beispiel:  

```php
IPS_SetProperty(12345, 'Interval', 60);
IPS_SetProperty(12345, 'EmulateStatus', true);
IPS_ApplyChanges(12345);
```

**Konfiguration der Pins:**  

Welche Funktion ein Pin hat, wird im XBee festgelegt (in XCTU oder mit `XBEE_WriteParameterHex`). Die Instanz liest diese Konfiguration beim ersten Einrichten und legt danach die Statusvariablen an.  

> [!IMPORTANT]
> Wird die Konfiguration der Pins später in XCTU geändert, muss sie mit dem Button `Konfiguration lesen` oder dem Befehl `XBEE_ReadConfig` neu eingelesen werden.

| Wert des Parameters `D0`–`D7`, `P0`–`P2` | Funktion                         | Statusvariable                         |
| :--------------------------------------: | :------------------------------- | :------------------------------------- |
|                    0                     | deaktiviert                      | keine                                  |
|                    1                     | Sonderfunktion des Pins          | keine                                  |
|                    2                     | Analogeingang (nur `D0`–`D3`)    | `AD0`–`AD3`, Spannung in mV            |
|                    3                     | digitaler Eingang                | Pin als Wahrheitswert                  |
|                    4                     | digitaler Ausgang, ausgeschaltet | Pin als Schalter, bedienbar            |
|                    5                     | digitaler Ausgang, eingeschaltet | Pin als Schalter, bedienbar            |

Wird ein Pin deaktiviert, bleibt seine Statusvariable erhalten, lässt sich aber nicht mehr schalten. Nicht mehr benötigte Statusvariablen können von Hand gelöscht werden.  

**Hinweise zum IO-Sampling:**  

- Reihenfolge beim Einrichten: Funktion der Pins festlegen, Pull-up-Widerstände der Eingänge konfigurieren (`PR`), danach `IC` (Change Detection) für die Eingänge setzen, deren Änderung sofort übertragen werden soll. Das erspart die zyklische Abfrage durch Symcon.  
- Change Detection gibt es nur für digitale Eingänge. Für Analogeingänge ein Sample-Intervall `IR` einstellen.  
- Der Coordinator sendet keine IO-Samples an sich selbst. Für seine Pins ist in der Instanz ein Intervall einzustellen.  
- Die Analogeingänge messen bis 1,2 V. Höhere Spannungen sind über einen Spannungsteiler anzuschließen.  
- Die Versorgungsspannung überträgt der XBee nur, wenn der Parameter `V+` gesetzt ist und die Spannung unter diesem Schwellwert liegt.  
- Die Bits der Parameter `IC` und `PR` sind unterschiedlich belegt:  

| Bit  | `IC` (Change Detection) | `PR` (Pull-up)              |
| :--: | :---------------------- | :-------------------------- |
|  0   | DIO0                    | DIO4 (Pin 11)               |
|  1   | DIO1                    | AD3 / DIO3 (Pin 17)         |
|  2   | DIO2                    | AD2 / DIO2 (Pin 18)         |
|  3   | DIO3                    | AD1 / DIO1 (Pin 19)         |
|  4   | DIO4                    | AD0 / DIO0 (Pin 20)         |
|  5   | DIO5                    | RTS / DIO6 (Pin 16)         |
|  6   | DIO6                    | DTR / DIO8 (Pin 9)          |
|  7   | DIO7                    | DIN / Config (Pin 3)        |
|  8   | DIO8                    | Associate / DIO5 (Pin 15)   |
|  9   | DIO9                    | On/Sleep / DIO9 (Pin 13)    |
|  10  | DIO10                   | DIO12 (Pin 4)               |
|  11  | DIO11                   | PWM0 / RSSI / DIO10 (Pin 6) |
|  12  |                         | PWM1 / DIO11 (Pin 7)        |

## 5. Statusvariablen

Es werden nur Statusvariablen für Pins angelegt, die im XBee als Ein- oder Ausgang konfiguriert sind oder in einem IO-Sample enthalten sind. Der Name der Pin-Variablen entspricht dem Ident.  
`Erreichbar` und `Signalstärke` sind immer vorhanden und werden mit jeder Abfrage (`XBEE_RequestState` bzw. das eingestellte Intervall) aktualisiert.  

| Ident                  | Typ     | Beschreibung                                                                 |
| :--------------------- | :------ | :--------------------------------------------------------------------------- |
| `D0`–`D7`, `P0`–`P2`   | boolean | Zustand des digitalen Ein- oder Ausgangs; Ausgänge sind bedienbar            |
| `D8`, `D9`, `P3`, `P4` | boolean | Zustand des digitalen Eingangs, nur wenn er in einem IO-Sample enthalten ist |
| `AD0`–`AD3`            | integer | Spannung am Analogeingang in mV (0 bis 1200 mV)                              |
| `VSS`                  | float   | Versorgungsspannung des XBee in V; wird mit der ersten Abfrage angelegt      |
| `Reachable`            | boolean | Erreichbar: Der XBee hat auf die letzte Abfrage geantwortet                  |
| `RSSI`                 | integer | Signalstärke in dBm, mit der der XBee das letzte Paket empfangen hat         |

Die Signalstärke gilt nur für die letzte Teilstrecke. Bei einem XBee, der über einen Router erreicht wird, ist das die Strecke zwischen Router und XBee, nicht die gesamte Verbindung zum Coordinator.

## 6. Visualisierung

### Kachel Visualisierung

Digitale Ausgänge erscheinen als Schalter, digitale Eingänge mit `An` bzw. `Aus`, Analogwerte, Versorgungsspannung und Signalstärke als Wertanzeige. `Erreichbar` zeigt `Ja` (grün) oder `Nein` (rot).  

![Kachel Visualisierung](imgs/tile_list.png)  

### WebFront Visualisierung

Die Darstellung entspricht der Kachel Visualisierung.  

![WebFront Visualisierung](imgs/webfront.png)  

## 7. PHP-Befehlsreferenz

Alle Befehle geben im Fehlerfall eine Fehlermeldung aus und liefern `false`, z. B. wenn der XBee nicht antwortet oder die übergeordnete Instanz nicht aktiv ist.  

```php
bool XBEE_RequestState(integer $InstanzID);
```

Fragt Signalstärke, Versorgungsspannung und die Zustände aller Ein- und Ausgänge ab und führt die Statusvariablen nach.  
Antwortet der XBee nicht, wird `Erreichbar` auf `Nein` gesetzt und es folgen keine weiteren Anfragen.  
Ist im XBee kein Pin als Ein- oder Ausgang konfiguriert, werden nur Erreichbarkeit, Signalstärke und Versorgungsspannung abgefragt.  

```php
XBEE_RequestState(12345);
```

---

```php
bool XBEE_ReadConfig(integer $InstanzID);
```

Liest die Konfiguration der Pins `D0`–`D7` und `P0`–`P2` aus dem XBee und richtet die Statusvariablen danach ein.  

```php
XBEE_ReadConfig(12345);
```

---

```php
bool XBEE_WriteBoolean(integer $InstanzID, string $Pin, bool $Value);
```

Schaltet einen digitalen Ausgang.  
`$Pin` ist der Name des Pins (`D0`–`D7`, `P0`–`P2`), er entspricht dem Ident der Statusvariable. Der Pin muss im XBee als digitaler Ausgang konfiguriert sein, sonst wird der Befehl abgelehnt.  

```php
XBEE_WriteBoolean(12345, 'D4', true); // schaltet den Ausgang D4 ein
```

---

```php
string XBEE_ReadParameterHex(integer $InstanzID, string $Parameter);
```

Liest einen Parameter des XBee.  
`$Parameter` ist das AT-Kommando aus zwei Zeichen, wie es XCTU anzeigt (z. B. `NI`, `VR`, `IR`; Groß-/Kleinschreibung beachten).  
Der Wert wird hex-kodiert in Großbuchstaben geliefert, zwei Zeichen je Byte.  

```php
echo XBEE_ReadParameterHex(12345, 'VR');          // Firmware-Version, z. B. 21A7
echo hex2bin(XBEE_ReadParameterHex(12345, 'NI')); // Node Identifier als Text, z. B. MS35_5
echo hexdec(XBEE_ReadParameterHex(12345, 'IR'));  // Sample-Intervall in ms, z. B. 10000
```

---

```php
bool XBEE_WriteParameterHex(integer $InstanzID, string $Parameter, string $Value);
```

Schreibt einen Parameter in den XBee.  
`$Value` ist der Wert hex-kodiert, zwei Zeichen je Byte, ohne `0x` (Groß- oder Kleinbuchstaben). Zahlen werden wie in XCTU angegeben, Texte mit `bin2hex` umgewandelt.  
Wird die Funktion eines Pins geschrieben (`D0`–`D7`, `P0`–`P2`), passt die Instanz die Statusvariablen sofort an.  

> [!IMPORTANT]
> Der XBee übernimmt die Werte sofort, speichert sie aber nicht dauerhaft. Nach einem Neustart des XBee gelten wieder die zuletzt gespeicherten Werte. Dauerhaft gespeichert werden die aktuellen Werte mit dem Kommando `WR`.

Die Kommandos `WR` (alle Parameter dauerhaft im XBee speichern) und `AC` (Änderungen anwenden) haben keinen Wert, `$Value` bleibt dafür leer. `WR` nur nach einer Änderung aufrufen und nicht zyklisch, da der Speicher des XBee nur eine begrenzte Zahl von Schreibvorgängen verträgt.  

```php
XBEE_WriteParameterHex(12345, 'IR', '2710');            // Sample-Intervall 10 Sekunden (0x2710 = 10000 ms)
XBEE_WriteParameterHex(12345, 'D4', '04');              // D4 als digitaler Ausgang, ausgeschaltet
XBEE_WriteParameterHex(12345, 'NI', bin2hex('MS35_5')); // Node Identifier setzen
XBEE_WriteParameterHex(12345, 'WR', '');                // Aktuelle Werte dauerhaft im XBee speichern
```

---

```php
string XBEE_ReadParameter(integer $InstanzID, string $Parameter);
bool XBEE_WriteParameter(integer $InstanzID, string $Parameter, string $Value);
```

> [!WARNING]
> Diese beiden Befehle sind veraltet und werden mit Version 3.10 entfernt. Sie arbeiten mit Byte-Strings und können Werte mit Bytes ab 0x80 nicht übertragen. Jeder Aufruf schreibt eine Warnung in das Meldungsfenster. Bitte `XBEE_ReadParameterHex` und `XBEE_WriteParameterHex` verwenden.

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dieses Modul hat keine eigenen Aktionen.  

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)  

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)  
