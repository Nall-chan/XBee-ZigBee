[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-xbee-serie-2-zigbee-netzwerk/38339)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FXBee-ZigBee%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/XBee-ZigBee/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)
[![Run Tests](https://github.com/Nall-chan/XBee-ZigBee/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/XBee-ZigBee/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# XBee ZigBee Konfigurator <!-- omit in toc -->

Zeigt die XBee im Netzwerk des Coordinators und legt die passenden Instanzen in Symcon an.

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

- Listet alle XBee auf, die das [XBee ZigBee Gateway](../XBeeZBGateway/README.md) über das Node Discovery gefunden hat.  
- Legt für jeden entfernten XBee einen [XBee ZigBee Splitter](../XBeeZBSplitter/README.md) und darunter ein [XBee ZigBee Device](../XBeeZBDevice/README.md) an.  
- Legt für den XBee am Gateway (in der Regel der Coordinator) ein [XBee ZigBee Device](../XBeeZBDevice/README.md) direkt am Gateway an.  
- Zeigt vorhandene Instanzen an, auch solche, deren XBee im Netzwerk nicht mehr gefunden wird.  
- Startet über den Button `Node Discovery` die Suche nach XBee und aktualisiert die Liste, sobald das Gateway einen neuen XBee findet.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- Ein [XBee ZigBee Gateway](../XBeeZBGateway/README.md) mit Verbindung zum Coordinator  
- XBee mit eindeutigem Node Identifier, eingerichtet wie in der [Haupt-README](../README.md#zur-integration-von-geräten) beschrieben  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [XBee ZigBee Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Das Modul ist im Dialog `Instanz hinzufügen` unter dem Hersteller `Digi` oder über den Schnellfilter `XBee` zu finden.  
Als übergeordnete Instanz nutzt der Konfigurator ein [XBee ZigBee Gateway](../XBeeZBGateway/README.md). Für jedes Gateway wird ein eigener Konfigurator angelegt.  

![Instanz hinzufügen](../imgs/create.png)  

Der Konfigurator hat keine eigenen Einstellungen. Er zeigt die XBee als Baum:  

![Konfiguration](imgs/config.png)  

| Spalte               | Bedeutung                                                                                         |
| :------------------- | :------------------------------------------------------------------------------------------------ |
| Name                 | Name der Instanz in Symcon bzw. der Name, mit dem sie angelegt wird                               |
| Typ                  | `Coordinator`, `Router` oder `EndDevice`; `IO-Pins` kennzeichnet die Device-Instanz eines XBee    |
| Node Identifier (NI) | Name des XBee, wie er in XCTU im Parameter `NI` eingetragen ist                                   |
| Adresse              | 64-Bit-Adresse (Seriennummer) des XBee                                                            |
| InstanzID            | ID der vorhandenen Instanz, leer wenn sie noch nicht angelegt ist                                 |

Die oberste Zeile ist der XBee am Gateway, seine Device-Instanz wird direkt am Gateway angelegt.  
Jeder entfernte XBee erscheint als Zeile für den Splitter, darunter steht die Zeile für das Device mit den IO-Pins und Parametern dieses XBee. Wird nur die serielle Schnittstelle des XBee benötigt, genügt der Splitter.  

Über `Erstellen` bzw. `Alle erstellen` werden die markierten Instanzen angelegt und mit diesem Gateway verbunden. Beim Anlegen eines Device wird der zugehörige Splitter mit angelegt, wenn er noch fehlt.  

| Zeile | Bedeutung                                                                                                    |
| :---: | :----------------------------------------------------------------------------------------------------------- |
| grün  | Der XBee ist im Netzwerk bekannt, die Instanz fehlt noch                                                     |
| weiß  | Die Instanz ist vorhanden                                                                                    |
| rot   | Die Instanz ist vorhanden, das Gateway kennt aber keinen XBee mit diesem Node Identifier                     |

> [!IMPORTANT]
> Angezeigt wird, was das Gateway seit dem Verbinden gefunden hat. Ein schlafendes EndDevice antwortet auf das Node Discovery unter Umständen nicht und wird dann rot angezeigt, obwohl es vorhanden ist. Es erscheint, sobald es selbst Daten oder ein IO-Sample sendet: Das Gateway nimmt jeden Absender auf und fragt dessen Node Identifier ab.

Fehlt ein XBee, startet der Button `Node Discovery` unter der Liste die Suche am Gateway. Die Antworten treffen innerhalb einiger Sekunden ein (Parameter `NT` des Coordinators, Standard 6 Sekunden). Findet das Gateway dabei oder im eingestellten Intervall einen neuen XBee, erscheint er ohne weiteres Zutun in der geöffneten Liste.  
Bleibt ein XBee trotzdem aus, ist er nicht im Netzwerk dieses Coordinators angemeldet. Dann in XCTU die Einstellungen des XBee prüfen, siehe [Haupt-README](../README.md#zur-integration-von-geräten).  

Ein XBee ohne Node Identifier erscheint mit dem Hinweis `Kein Node Identifier` und kann nicht angelegt werden, da Splitter und Device ihren XBee über den Node Identifier zuordnen. In diesem Fall den Parameter `NI` in XCTU eintragen.  

Ist das Gateway nicht mit dem Coordinator verbunden, bleibt die Liste leer und ein Hinweis wird angezeigt.  

## 5. Statusvariablen

Dieses Modul legt keine Statusvariablen an.  

## 6. Visualisierung

### Kachel Visualisierung

Dieses Modul ist nicht für die Visualisierung vorgesehen.  

### WebFront Visualisierung

Dieses Modul ist nicht für die Visualisierung vorgesehen.  

## 7. PHP-Befehlsreferenz

Dieses Modul stellt keine eigenen PHP-Befehle bereit.  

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
