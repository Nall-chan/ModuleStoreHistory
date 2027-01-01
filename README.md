[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FModuleStoreHistory%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/downloadstatistik-des-modul-store/145127)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FModuleStoreHistory%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/ModuleStoreHistory/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/ModuleStoreHistory/actions)
[![Run Tests](https://github.com/Nall-chan/ModuleStoreHistory/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/ModuleStoreHistory/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)

# Symcon-Library: Module Store History <!-- omit in toc -->

Symcon-Library für Modulentwickler: zeichnet die Downloadzahlen der eigenen Module aus dem Module Store als Verlauf auf.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
  - [Vorbemerkungen](#vorbemerkungen)
    - [Zur Library](#zur-library)
    - [Zur Integration](#zur-integration)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
  - [Module Store Downloadstatistik](#module-store-downloadstatistik)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)

## 1. Funktionsumfang

Der Module Store nennt für jedes Modul nur zwei Momentaufnahmen: die Downloads insgesamt und die Downloads der letzten 30 Tage. Einen Verlauf gibt es dort nicht. Die Library fragt diese Zahlen regelmäßig ab und schreibt sie in Statusvariablen, das Archiv von Symcon bildet daraus den Verlauf:  

- Je Modul des Accounts die Downloads insgesamt und auf Wunsch die Downloads der letzten 30 Tage.  
- Summen über alle Module.  
- Archivierung auf Wunsch automatisch: Aus den Downloads insgesamt (Zähler) berechnet Symcon die Downloads je Stunde, Tag, Woche und Monat.  
- Neue Module des Accounts werden beim nächsten Abruf automatisch ergänzt.  
- Eigene Kachel für die Kachel-Visualisierung mit Rangliste der Module und Verlauf der Downloads je Tag.  

### Vorbemerkungen

#### Zur Library

Die Zahlen gelten je Modul, nicht je Kanal (Stable, Beta, Testing). Wie oft der Module Store sie neu berechnet, ist nicht bekannt. Die genutzte Schnittstelle des Module Store kann sich ändern.  

#### Zur Integration

Benötigt wird ein MCP-Token des eigenen Module-Store-Accounts. Es wird im persönlichen Bereich von Symcon erzeugt:  

1. Im [persönlichen Bereich](https://www.symcon.de/de/account/settings/) anmelden und den Reiter „Einstellungen“ öffnen. Das Konfigurationsformular der Instanz hat dafür einen Button neben dem Token.  
2. Im Abschnitt „MCP-Zugang“ auf „Neuen Token erzeugen“ klicken.  
3. Das Token kopieren und in der Instanz [Module Store Downloadstatistik](ModuleStoreHistory/README.md#4-einrichten-der-instanzen-in-symcon) eintragen. Es wird nur einmal angezeigt.  

![MCP-Zugang im persönlichen Bereich](imgs/mcp_token.png)  

Je Account ist ein Token hinterlegt. Wird ein neues Token erzeugt, muss es überall eingetragen werden, wo das bisherige verwendet wurde (z. B. in einem KI-Assistenten).  

> [!IMPORTANT]
> Mit dem MCP-Token lassen sich Module im Module Store auch ändern und einreichen. Es ist wie ein Passwort zu behandeln. Die Library ruft damit ausschließlich die Liste der eigenen Module ab.

## 2. Voraussetzungen

- Symcon ab Version 8.1  
- Entwickler-Account im Module Store mit MCP-Token  

## 3. Software-Installation

Über den Module Store der Konsole das Modul `Module Store Downloadstatistik` suchen und hinzufügen.  

![Module Store](imgs/install.png)  

## 4. Enthaltene Module

### [Module Store Downloadstatistik](ModuleStoreHistory/README.md)

Fragt die Downloadzahlen aller Module eines Accounts ab, schreibt sie in Statusvariablen und zeigt Rangliste und Verlauf in einer eigenen Kachel.  

## 5. Anhang

### 1. GUID der Module

|             Modul              |  Typ  |                  GUID                  |
| :----------------------------: | :---: | :------------------------------------: |
| Module Store Downloadstatistik | Gerät | {F08A9EFA-756F-4CEA-9ED5-76F800DD8E8D} |

### 2. Changelog

**Version 1.04:**  
- Interne Verbesserungen  

**Version 1.03:**  
- Kachel: In der Symcon-App lässt sich die Kachel nicht mehr mit zwei Fingern vergrößern und verschieben  
- Kachel: Breite, flache Kacheln (z. B. maximiert am Handy im Querformat) zeigen den Verlauf neben der Rangliste  

**Version 1.02:**  
- Kachel: Die Auswahl des Zeitraums ist eine zusammenhängende Gruppe von Schaltflächen (einheitliches Aussehen der Kacheln)  

**Version 1.01:**  
- Abrufintervall im Standard 3 Stunden statt 24 (gilt für neue Instanzen)  
- Zusätzlicher Abruf kurz vor Mitternacht (23:55 bis 23:57 Uhr), damit das Archiv den letzten Stand des Tages erhält  
- Kachel: Ein Klick auf einen Tag des Verlaufs zeigt in der Rangliste die Downloads dieses Tages  
- Kachel: Neuer Zeitraum „Gestern“  

**Version 1.00:**  
- Erstes Release  

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

PayPal:  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

Wunschliste:  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 6. Lizenz

[Custom NC-SA](LICENSE)
