[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-xbee-serie-2-zigbee-netzwerk/38339)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/XBee-ZigBee/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)
[![Run Tests](https://github.com/Nall-chan/XBee-ZigBee/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# XBee ZigBee Splitter <!-- omit in toc -->

Bildet die serielle Schnittstelle eines entfernten XBee (Router oder EndDevice) in Symcon ab.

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

- Sendet die Daten angebundener Instanzen an die serielle Schnittstelle des XBee und reicht dort empfangene Daten an sie weiter.  
- Als übergeordnete Instanz nutzbar für alle Instanzen, die sonst einen `Serial Port` benötigen (z. B. Gateways anderer Module, `Cutter` oder `Register Variable`).  
- Bindet die [XBee ZigBee Device](../XBeeZBDevice/README.md)-Instanz für die IO-Pins und Parameter dieses XBee an.  
- Der XBee wird über seinen Node Identifier (NI) zugeordnet, nicht über seine Netzwerkadresse.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- Ein [XBee ZigBee Gateway](../XBeeZBGateway/README.md) mit Verbindung zum Coordinator  
- Ein XBee mit der Firmware `Router AT` oder `End Device AT` und eindeutigem Node Identifier, eingerichtet wie in der [Haupt-README](../README.md#zur-integration-von-geräten) beschrieben  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [XBee ZigBee Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Das Modul ist im Dialog `Instanz hinzufügen` unter dem Hersteller `Digi` oder über den Schnellfilter `XBee` zu finden.  
Für jeden entfernten XBee wird ein eigener Splitter angelegt. Alle Splitter nutzen dasselbe [XBee ZigBee Gateway](../XBeeZBGateway/README.md) als übergeordnete Instanz.  

> [!TIP]
> Der [XBee ZigBee Konfigurator](../XBeeZBConfigurator/README.md) zeigt die gefundenen XBee und legt den Splitter mit dem richtigen Node Identifier an.

![Instanz hinzufügen](../imgs/create.png)  

![Konfiguration](imgs/config.png)  

| Eigenschaft          |   Name   |  Typ   | Standardwert | Beschreibung                                                                              |
| :------------------- | :------: | :----: | :----------: | :---------------------------------------------------------------------------------------- |
| Node Identifier (NI) | NodeName | string |              | Name des XBee, wie er in XCTU im Parameter `NI` eingetragen ist (Groß-/Kleinschreibung beachten) |

Beispiel:  

```php
IPS_SetProperty(12345, 'NodeName', 'MS35_5');
IPS_ApplyChanges(12345);
```

| Status | Bedeutung                              |
| :----: | :------------------------------------- |
|  102   | Ein Node Identifier ist eingetragen    |
|  202   | Der Node Identifier ist leer           |

> [!IMPORTANT]
> Gesendet werden kann erst, wenn das Gateway den XBee kennt. Das Gateway sucht nach dem Verbinden und danach im eingestellten Intervall nach den XBee im Netzwerk. Ein XBee mit `JN` = 1 meldet sich beim Beitritt zusätzlich selbst.

**Hinweise zur Datenübertragung:**  

- Daten werden in Blöcken von höchstens 66 Byte übertragen. Größere Datenmengen kommen deshalb auf beiden Seiten in mehreren Teilen an. Empfängt ein eigenes Skript Daten über eine `Register Variable`, die Teile im Skript wieder zusammensetzen oder einen `Cutter` zwischen Splitter und `Register Variable` schalten.  
- Quittiert der XBee einen Block nicht, erhält die sendende Instanz eine Fehlermeldung mit dem Grund (z. B. `Adresse nicht gefunden`) und die restlichen Blöcke werden nicht mehr gesendet.  
- Die Einstellungen der seriellen Schnittstelle (Baudrate, Parität, Stoppbits) werden im XBee festgelegt, nicht in Symcon.  

## 5. Statusvariablen

Die Werte stammen vom Gateway und werden gesetzt, wenn der XBee auf ein Node Discovery antwortet oder sich selbst im Netzwerk meldet. Bis dahin sind sie leer.

| Name               | Ident            | Typ    | Beschreibung                                                        |
| :----------------- | :--------------- | :----- | :------------------------------------------------------------------ |
| Gerätetyp          | `DeviceType`     | string | Rolle des XBee im Netzwerk: Coordinator, Router oder EndDevice      |
| Netzwerkadresse    | `NetworkAddress` | string | 16-Bit-Adresse des XBee (hexadezimal); sie kann sich ändern         |
| Adresse des Parent | `ParentAddress`  | string | 16-Bit-Adresse des Routers, über den ein EndDevice angebunden ist; bei Routern leer |  

## 6. Visualisierung

### Kachel Visualisierung

Gerätetyp und Adressen werden als Text angezeigt. Für die Visualisierung ist der Splitter in der Regel nicht von Bedeutung.  

![Kachel Visualisierung](imgs/tile_list.png)  

### WebFront Visualisierung

Gerätetyp und Adressen werden als Text angezeigt.  

![WebFront Visualisierung](imgs/webfront.png)  

## 7. PHP-Befehlsreferenz

Dieses Modul stellt keine eigenen PHP-Befehle bereit.  
Daten werden über die angebundenen Instanzen gesendet, z. B. mit `RegVar_SendText` einer `Register Variable`.  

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
