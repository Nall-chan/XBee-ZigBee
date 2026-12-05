[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-xbee-serie-2-zigbee-netzwerk/38339)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/XBee-ZigBee/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)
[![Run Tests](https://github.com/Nall-chan/XBee-ZigBee/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)

# XBee ZigBee <!-- omit in toc -->

Einbindung eines ZigBee-Netzwerks aus XBee-Funkmodulen (ZigBee, Serie 2) von Digi in Symcon.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [Vorbemerkungen](#vorbemerkungen)
  - [Zur Library](#zur-library)
  - [Zur Integration von Geräten](#zur-integration-von-geräten)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
  - [XBee ZigBee Konfigurator](#xbee-zigbee-konfigurator)
  - [XBee ZigBee Gateway](#xbee-zigbee-gateway)
  - [XBee ZigBee Splitter](#xbee-zigbee-splitter)
  - [XBee ZigBee Device](#xbee-zigbee-device)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)
- [7. Rechtliche Hinweise](#7-rechtliche-hinweise)

## 1. Funktionsumfang

- Anbindung eines XBee als Coordinator im API-Modus (API 1 und API 2) über eine serielle Schnittstelle.  
- Die serielle Schnittstelle jedes entfernten XBee (Router oder EndDevice) steht in Symcon als Splitter zur Verfügung. Daran lassen sich alle Instanzen betreiben, die sonst einen Serial Port benötigen.  
- Die analogen und digitalen IO-Pins aller XBee im Netzwerk (auch des Coordinators) als Statusvariablen, Ausgänge sind schaltbar.  
- Empfang von IO-Samples, die ein XBee zyklisch oder bei Änderung eines Eingangs sendet.  
- Lesen und Schreiben der Parameter (AT-Kommandos) aller XBee im Netzwerk.  
- Ein Konfigurator zeigt die gefundenen XBee und legt die Instanzen dafür an.  

![Datenfluss in Symcon](imgs/dataflow_overview.svg)  

## Vorbemerkungen

### Zur Library

Die Library unterstützt die Übertragung von seriellen Daten, die IO-Pins und die Parameter der XBee.  
ZigBee-Geräte anderer Hersteller (z. B. Leuchtmittel oder Sensoren mit ZigBee-Profilen wie Home Automation) werden nicht unterstützt.  

### Zur Integration von Geräten

Das ZigBee-Netzwerk wird vor der Einrichtung in Symcon mit der Software [XCTU](https://www.digi.com/products/embedded-systems/digi-xbee/digi-xbee-tools/xctu) von Digi aufgebaut.  

**Coordinator:**  
Auf einen XBee wird die Firmware `Coordinator API` geladen.  

![Firmware Coordinator](imgs/firmware1.png)  

Mindestens folgende Parameter sind einzustellen, der Rest kann auf den Standardwerten bleiben:  

| Parameter | Bedeutung            | Wert                                             |
| :-------: | :------------------- | :----------------------------------------------- |
|    ID     | PAN ID               | eine eigene, beliebige PAN ID                    |
|    ZS     | ZigBee Stack Profile | 0x2                                              |
|    AP     | API-Modus            | 0x1 (API 1) oder 0x2 (API 2, mit Maskierung)     |
|    BD     | Baudrate             | nach Bedarf, wird in Symcon am Serial Port eingestellt |
|    NB     | Parität              | 0x0 (Standard)                                   |
|    SB     | Stoppbits            | 0x0 (Standard)                                   |
|    D6     | DIO6                 | 0x0 (deaktiviert)                                |
|    D7     | DIO7                 | 0x0 (deaktiviert)                                |

![Parameter Coordinator](imgs/konfig1.png)  
![Serielle Schnittstelle Coordinator](imgs/konfig2.png)  

> [!TIP]
> Enthalten die übertragenen Nutzdaten die Werte 0x11, 0x13, 0x7D oder 0x7E, oder ist der Inhalt nicht bekannt, sollte der Coordinator mit `AP` = 0x2 (API 2) betrieben werden.

**Router und EndDevices:**  
Auf alle weiteren XBee wird die Firmware `Router AT` oder `End Device AT` geladen.  
Als grobe Orientierung: Bei großen Strecken zwischen EndDevice und Coordinator einen Router dazwischen einsetzen. Geräte, die stromsparend arbeiten müssen, immer als EndDevice betreiben.  

![Firmware Router](imgs/firmware2.png)  

Mindestens folgende Parameter sind einzustellen:  

| Parameter | Bedeutung             | Wert                                                           |
| :-------: | :-------------------- | :------------------------------------------------------------- |
|    ID     | PAN ID                | die PAN ID des Coordinators                                    |
|    ZS     | ZigBee Stack Profile  | 0x2                                                            |
|    JN     | Join Notification     | 0x1 (aktiviert)                                                |
|    NI     | Node Identifier       | Name des XBee, über ihn wird der XBee in Symcon zugeordnet     |
|    BD     | Baudrate              | je nach angeschlossenem Gerät, unabhängig vom Coordinator      |
|    NB     | Parität               | je nach angeschlossenem Gerät                                  |
|    SB     | Stoppbits             | je nach angeschlossenem Gerät                                  |
|    RO     | Packetization Timeout | 0x0                                                            |
|  D6, D7   | DIO6, DIO7            | je nach angeschlossenem Gerät (Hardware-Flusskontrolle)        |

![PAN ID und Join Notification](imgs/konfig3.png)  
![Node Identifier](imgs/konfig4.png)  
![Serielle Schnittstelle Router](imgs/konfig5.png)  

Sind alle Geräte konfiguriert, kann das Netzwerk in XCTU geprüft werden: mit dem Coordinator verbinden und eine Netzwerksuche starten.  
Die gefundenen XBee lassen sich danach auch aus der Ferne konfigurieren.  

![Netzwerksuche](imgs/suche.png)  
![Gefundene XBee](imgs/find.png)  

**Hinweise:**  

- Jeder XBee benötigt einen eindeutigen Node Identifier (NI).  
- Die Baudraten der XBee dürfen unterschiedlich sein. Die Baudrate des Coordinators sollte mindestens so hoch sein wie die höchste Baudrate der anderen XBee (getestet bis 115200 Baud).  
- Bei Übertragungsproblemen mit EndDevices die Sleep-Einstellungen prüfen (`SM`, `SP`, `ST`, `SN`, `SO`, `PO`) oder das Gerät ohne Sleep betreiben.  
- Unterhalb jedes Parameters lässt sich in XCTU eine Hilfe aufklappen.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- mindestens zwei XBee der Serie 2 (ZigBee), einer davon als Coordinator  
- Konfigurationssoftware XCTU von Digi  
- Anbindung des Coordinators über eine serielle Schnittstelle mit 3,3 V (z. B. USB-Adapter für XBee oder RS232-Wandler)  

## 3. Software-Installation

Über den `Module Store` in der Verwaltungskonsole das Modul `XBee ZigBee` hinzufügen.  

![Module Store](imgs/install.png)  

## 4. Enthaltene Module

### [XBee ZigBee Konfigurator](XBeeZBConfigurator/README.md)

Zeigt die XBee im Netzwerk des Coordinators und legt die passenden Splitter- und Device-Instanzen an.  

### [XBee ZigBee Gateway](XBeeZBGateway/README.md)

Verbindet Symcon über eine serielle Schnittstelle mit dem Coordinator und stellt das ZigBee-Netzwerk den anderen Instanzen bereit.  

### [XBee ZigBee Splitter](XBeeZBSplitter/README.md)

Bildet die serielle Schnittstelle eines entfernten XBee (Router oder EndDevice) ab. An den Splitter werden die Instanzen angebunden, die sonst einen Serial Port benötigen, sowie die Device-Instanz für die IO-Pins dieses XBee.  

### [XBee ZigBee Device](XBeeZBDevice/README.md)

Bildet die analogen und digitalen IO-Pins eines XBee als Statusvariablen ab und liest und schreibt dessen Parameter.  

![Anbindung der Device-Instanzen](imgs/dataflow_device.svg)  

## 5. Anhang

### 1. GUID der Module

|          Modul           |     Typ      |                  GUID                  |
| :----------------------: | :----------: | :------------------------------------: |
| XBee ZigBee Konfigurator | Konfigurator | {D9DE39E1-E9DA-4DF7-BE6A-A64A35BE4B63} |
|   XBee ZigBee Gateway    |   Splitter   | {B92E4FAA-1754-4FDC-8F7F-957C65A7ABB8} |
|   XBee ZigBee Splitter   |   Splitter   | {61051B08-5B92-472B-AFB2-6D971D9B99EE} |
|    XBee ZigBee Device    |    Gerät     | {68468B6F-DC2B-4A04-83A5-DA072651E4B5} |

### 2. Changelog

**Version 3.0:**  

> [!IMPORTANT]
> - Die Library benötigt Symcon ab Version 9.0.  
> - `XBEE_ReadParameter` und `XBEE_WriteParameter` sind veraltet und werden mit Version 3.10 entfernt. Sie können keine Werte mit Bytes ab 0x80 mehr übertragen. Ersatz sind `XBEE_ReadParameterHex` und `XBEE_WriteParameterHex`, die mit hex-kodierten Werten arbeiten.  
> - Die Analogeingänge zeigen jetzt die Spannung in mV statt eines umgerechneten Rohwertes.  
> - Die Konfiguration der IO-Pins wird nicht mehr bei jedem Start von Symcon gelesen, sondern nur beim ersten Einrichten und über `XBEE_ReadConfig` bzw. den Button `Konfiguration lesen`.  
> - `XBEE_ReadParameter` erlaubt die Kommandos `ND` und `DN` nicht mehr.  

**Neue Module**  

- [XBee ZigBee Konfigurator](XBeeZBConfigurator/README.md): Zeigt die XBee im Netzwerk und legt Splitter und Devices an.  

**Neue Funktionen und Aktionen**  

- XBee ZigBee Device: `XBEE_ReadParameterHex` und `XBEE_WriteParameterHex`. Die Kommandos `WR` (dauerhaft speichern) und `AC` (Änderungen anwenden) können ohne Wert gesendet werden.  
- XBee ZigBee Gateway: `XBEE_SendBroadcastHex` sendet Daten als Broadcast an alle XBee im Netzwerk.  

**Neue Statusvariablen**  

- XBee ZigBee Device: `Erreichbar` und `Signalstärke`. Die Versorgungsspannung wird jetzt mit jeder Abfrage gelesen.  
- XBee ZigBee Splitter: `Gerätetyp`, `Netzwerkadresse` und `Adresse des Parent`.  

**Geändertes Verhalten**  

- Gateway: Neue Statuscodes, wenn der Coordinator nicht antwortet oder dessen API-Modus nicht zur Einstellung passt.  
- Gateway: Der Modem-Status wird als Text angezeigt.  
- Gateway: Empfangene Daten werden auch verarbeitet, wenn im Coordinator der Parameter `AO` auf 1 steht.  
- Gateway: Empfangene Daten werden in einem eigenen Thread an die Splitter weitergereicht. Eine angebundene Instanz, die gerade selbst sendet (z. B. eine Register Variable), hält den Empfang nicht mehr auf.  
- Splitter: Empfangene Broadcast-Pakete werden an die angebundenen Instanzen weitergereicht.  
- Splitter: Schlägt die Übertragung eines Datenblocks fehl, werden die folgenden Blöcke nicht mehr gesendet.  
- Device: `XBEE_RequestState` fragt zusätzlich Signalstärke und Versorgungsspannung ab. Ohne konfigurierten Ein- oder Ausgang meldet die Funktion keinen Fehler mehr.  
- Device: `XBEE_WriteBoolean` schaltet nur noch Pins, die als Ausgang konfiguriert sind.  
- Device: Wird die Konfiguration eines Pins mit `XBEE_WriteParameterHex` geändert, werden die Statusvariablen sofort angepasst.  
- Statusvariablen nutzen Darstellungen statt Profile. Vorhandene Statusvariablen werden nicht mehr gelöscht.  
- Fehlermeldungen sind übersetzt.  

**Fehlerbehebungen**  

- Die Library war unter aktuellen PHP-Versionen nicht lauffähig.  
- Empfangene Daten wurden verworfen, wenn ein XBee nach einem erneuten Beitritt eine andere Netzwerkadresse hatte.  
- Im API-Modus 1 wurden Datenpakete zerrissen, wenn die Nutzdaten den Wert 0x7E enthielten.  
- Schlug die Zustellung an einen XBee fehl, wurde ein Timeout statt des Fehlers gemeldet.  
- IO-Samples ohne digitale Kanäle lieferten falsche Analogwerte.  
- Der Timer für die zyklische Abfrage der Pins lief nach einem Neustart von Symcon nicht.  
- XBee mit gleichem oder leerem Node Identifier haben sich in der Liste des Gateways überschrieben.  

**Version 2.3:**  

- Neu: AT-Kommando NR in WriteParameter ergänzt.  

**Version 2.2:**  

- Fix: Für IPS 5.0.  

**Version 2.1:**  

- Neu: Debug-Ausgaben um mehr Klartexte erweitert.  
- Fix: Unter PHP 7.1 diverse Typenfehler beseitigt.  
- Fix: Timer in Create verschoben.  

**Version 2.0:**  

- Erstes öffentliches Release für IPS 4.1.  

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 6. Lizenz

[Custom NC-SA](LICENSE)  

## 7. Rechtliche Hinweise

Diese Library steht in keiner Verbindung zu Digi International Inc. und wird von Digi weder unterstützt noch geprüft.  
Die Kenntnisse über das Protokoll stammen aus der frei verfügbaren Dokumentation des Herstellers.  
XBee und Digi sind Marken von Digi International Inc., Zigbee ist eine Marke der Connectivity Standards Alliance. Alle Marken gehören ihren jeweiligen Inhabern und werden nur zur Bezeichnung kompatibler Geräte verwendet.  
