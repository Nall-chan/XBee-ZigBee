[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-xbee-serie-2-zigbee-netzwerk/38339)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/XBee-ZigBee/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)
[![Run Tests](https://github.com/Nall-chan/XBee-ZigBee/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# XBee ZigBee Gateway <!-- omit in toc -->

Verbindet Symcon über eine serielle Schnittstelle mit einem XBee als Coordinator.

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

- Kommunikation mit dem Coordinator im API-Modus 1 oder 2 (mit Maskierung).  
- Sucht zyklisch und auf Anforderung nach den XBee im Netzwerk (Node Discovery) und ordnet empfangene Daten über den Node Identifier (NI) den [Splitter](../XBeeZBSplitter/README.md)-Instanzen zu.  
- Versendet die Daten der [Splitter](../XBeeZBSplitter/README.md)- und [Device](../XBeeZBDevice/README.md)-Instanzen und meldet Übertragungsfehler an sie zurück.  
- Zeigt den Modem-Status des Coordinators an.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- Ein XBee mit der Firmware `Coordinator API`, eingerichtet wie in der [Haupt-README](../README.md#zur-integration-von-geräten) beschrieben  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [XBee ZigBee Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Das Modul ist im Dialog `Instanz hinzufügen` unter dem Hersteller `Digi` oder über den Schnellfilter `XBee` zu finden.  
In der Regel wird das Gateway nicht von Hand angelegt: Beim Anlegen eines [XBee ZigBee Splitter](../XBeeZBSplitter/README.md) oder eines [XBee ZigBee Device](../XBeeZBDevice/README.md) bietet Symcon an, das Gateway und den Serial Port gleich mit anzulegen.  

![Instanz hinzufügen](../imgs/create.png)  

Als übergeordnete Instanz benötigt das Gateway einen `Serial Port`. Dort sind die Schnittstelle und die im Coordinator eingestellten Werte einzutragen (Baudrate laut Parameter `BD`, Standard des XBee ist 9600 Baud, 8 Datenbits, 1 Stoppbit, keine Parität).  

![Konfiguration](imgs/config.png)  

| Eigenschaft                  |    Name    |   Typ   | Standardwert | Beschreibung                                                                                   |
| :--------------------------- | :--------: | :-----: | :----------: | :--------------------------------------------------------------------------------------------- |
| API 2 (maskiert)             |    API2    | boolean |    false     | Muss zum Parameter `AP` des Coordinators passen: `false` bei `AP` = 1, `true` bei `AP` = 2     |
| Intervall für Node Discovery | NDInterval | integer |      60      | Abstand der zyklischen Suche nach XBee in Sekunden; `0` schaltet die Suche ab, sonst mindestens 5 |

Beispiel:  

```php
IPS_SetProperty(12345, 'API2', true);
IPS_SetProperty(12345, 'NDInterval', 300);
IPS_ApplyChanges(12345);
```

Sobald der Serial Port geöffnet ist, fragt das Gateway den API-Modus des Coordinators ab und startet eine Suche nach den XBee im Netzwerk.  

| Status | Bedeutung                                                                                        |
| :----: | :----------------------------------------------------------------------------------------------- |
|  102   | Der Coordinator antwortet und der API-Modus passt                                                |
|  104   | Der Serial Port ist nicht geöffnet                                                               |
|  201   | Keine Antwort vom Coordinator (Schnittstelle, Baudrate und Firmware prüfen)                      |
|  203   | Der API-Modus des Coordinators passt nicht zur Einstellung `API 2 (maskiert)`                    |

Mit dem Button `Node Discovery` lässt sich die Suche von Hand starten. Die gefundenen XBee erscheinen im Debug der Instanz als Meldung `Node` mit Node Identifier, 64-Bit-Adresse und 16-Bit-Adresse.  

## 5. Statusvariablen

| Ident       | Name         | Typ     | Beschreibung                                                                                  |
| :---------- | :----------- | :------ | :-------------------------------------------------------------------------------------------- |
| ModemStatus | Modem-Status | integer | Letzte Statusmeldung des Coordinators als Text, z. B. `Hardware-Reset` oder `Coordinator gestartet` |

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz zeigt den Modem-Status als Text. Für die Visualisierung ist das Gateway in der Regel nicht von Bedeutung.  

![Kachel Visualisierung](imgs/tile_list.png)  

### WebFront Visualisierung

Der Modem-Status wird als Text angezeigt. Das Symbol der Variable zeigt das WebFront nicht an.  

![WebFront Visualisierung](imgs/webfront.png)  

## 7. PHP-Befehlsreferenz

```php
bool XBEE_NodeDiscovery(integer $InstanzID);
```

Startet die Suche nach den XBee im Netzwerk. Die Antworten treffen später ein und werden vom Gateway selbst verarbeitet.  
Liefert `true`, wenn die Suche gestartet wurde. Ist der Serial Port nicht geöffnet, wird eine Fehlermeldung ausgegeben und `false` zurückgegeben.  

Beispiel:  

```php
XBEE_NodeDiscovery(12345);
```

```php
bool XBEE_SendBroadcastHex(integer $InstanzID, string $Payload);
```

Sendet Nutzdaten als Broadcast an die serielle Schnittstelle aller XBee im Netzwerk.
`$Payload` enthält die Daten hex-kodiert (zwei Zeichen je Byte), höchstens 66 Bytes.
Liefert `true`, wenn der Coordinator den Broadcast gesendet hat. Eine Bestätigung der Empfänger gibt es bei Broadcasts nicht; schlafende XBee erhalten sie erst nach dem Aufwachen über ihren Parent.
Antworten der XBee treffen wie gewohnt bei den jeweiligen Splitter-Instanzen ein.
ZigBee lässt nur wenige Broadcasts in kurzer Folge zu, die Funktion ist daher nicht für regelmäßigen Datenverkehr gedacht.

Beispiel:

```php
// Sendet die Zeichen "Hallo" an alle XBee
XBEE_SendBroadcastHex(12345, bin2hex('Hallo'));
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dieses Modul hat keine bedienbaren Statusvariablen und keine eigenen Aktionen.  

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)  

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)  
