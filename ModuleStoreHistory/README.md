[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FModuleStoreHistory%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/downloadstatistik-des-modul-store/145127)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FModuleStoreHistory%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/ModuleStoreHistory/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/ModuleStoreHistory/actions)
[![Run Tests](https://github.com/Nall-chan/ModuleStoreHistory/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/ModuleStoreHistory/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# Module Store Downloadstatistik <!-- omit in toc -->

Fragt regelmäßig die Downloadzahlen aller Module eines Module-Store-Accounts ab und schreibt sie in archivierte Statusvariablen.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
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

- Downloads insgesamt und auf Wunsch die Downloads der letzten 30 Tage für jedes Modul des Accounts.  
- Summen über alle Module.  
- Abruf in einem einstellbaren Intervall (Standard: alle 3 Stunden) oder per Button bzw. PHP-Befehl.  
- Zusätzlicher Abruf kurz vor Mitternacht, damit das Archiv den letzten Stand des Tages erhält.  
- Neue Module des Accounts erhalten beim nächsten Abruf automatisch ihre Variablen.  
- Auf Wunsch automatische Archivierung aller neu angelegten Variablen.  
- Eigene Kachel für die Kachel-Visualisierung mit Rangliste der Module und Verlauf der Downloads je Tag.  

## 2. Voraussetzungen

- Symcon ab Version 8.1  
- Entwickler-Account im Module Store mit MCP-Token  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [Module Store History Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in Symcon

Das Modul ist im Dialog „Instanz hinzufügen“ über den Schnellfilter „Module Store“ zu finden.  

![Instanz hinzufügen](../imgs/create.png)  

Wie das MCP-Token erzeugt wird, beschreibt die [Library](../README.md#zur-integration).  

![Konfiguration](imgs/config.png)  

Ohne MCP-Token ist die Instanz inaktiv. Nach dem Eintragen des Tokens erfolgt der erste Abruf wenige Sekunden nach dem Übernehmen, danach im eingestellten Intervall. Der Rhythmus bleibt über einen Neustart von Symcon erhalten, ein in der Zwischenzeit fälliger Abruf wird nachgeholt.  

Zusätzlich zum Intervall erfolgt jeden Tag ein Abruf zwischen 23:55 und 23:57 Uhr (zufällig verteilt). So enthält das Archiv den letzten Stand des Tages und die Downloads je Tag entsprechen nahezu dem Kalendertag. Ohne automatischen Abruf (Intervall `0`) entfällt auch dieser Abruf.  

|                    Eigenschaft                    |       Name       |   Typ   | Standardwert |                                    Beschreibung                                     |
| :-----------------------------------------------: | :--------------: | :-----: | :----------: | :---------------------------------------------------------------------------------: |
|        MCP-Token des Module-Store-Accounts        |      Token       | string  |              | MCP-Token, wird verdeckt gespeichert. Der Button „Token im persönlichen Bereich erzeugen“ daneben öffnet die Seite, auf der es erzeugt wird |
|                Account (optional)                 |     Account      | string  |              |      Login eines verwalteten Accounts, leer = Account, zu dem das Token gehört      |
|                  Abrufintervall                   |     Interval     | integer |      3       |                  Intervall in Stunden, `0` = kein automatischer Abruf               |
| Variablen für die Downloads der letzten 30 Tage anlegen | MonthlyVariables | boolean |    false     | `true`: zusätzlich werden die Variablen „Downloads letzte 30 Tage“ angelegt und geschrieben |
| Für neue Variablen automatisch die Archivierung einschalten | AutoLogging | boolean |    false     | `true`: jede neu angelegte Variable wird archiviert („Downloads gesamt“ als Zähler, „Downloads letzte 30 Tage“ mit Standard-Aggregation) |

Beispiel:  

```php
IPS_SetProperty(12345, 'Interval', 12);
IPS_ApplyChanges(12345);
```

> [!TIP]
> Damit ein Verlauf entsteht, müssen die Variablen archiviert werden. Am einfachsten wird „Für neue Variablen automatisch die Archivierung einschalten“ vor dem ersten Abruf aktiviert. Die Variablen werden erst beim Abruf angelegt, die Archivierung beginnt mit ihrem ersten Wert. Wird die Archivierung einer Variable später abgeschaltet, bleibt sie abgeschaltet.

Der Button „Archivierung für alle Variablen einschalten“ holt das für vorhandene Variablen nach: Er schaltet die Archivierung für alle Variablen der Instanz ein, die noch nicht archiviert werden. Bereits archivierte Variablen bleiben unverändert.  

**Status der Instanz**  

| Status |                              Bedeutung                              |
| :----: | :-----------------------------------------------------------------: |
|  102   |                  Downloadstatistik wird abgerufen                   |
|  104   |                     Kein MCP-Token eingetragen                      |
|  201   | Der Module Store hat das MCP-Token abgelehnt, der Abruf ist gestoppt |

Bei Status 201 muss ein neues Token eingetragen werden. Kommt keine Verbindung zum Module Store zustande, wiederholt die Instanz den Abruf bis zu dreimal im Abstand von 30 Sekunden und versucht es danach wieder im eingestellten Intervall. Bei einem Fehler bleiben alle Variablen unverändert.  

## 5. Statusvariablen

Alle Variablen sind vom Typ Integer. `<Bundle>` ist die Bundle-ID des Moduls, alle Zeichen außer Buchstaben und Ziffern sind durch `_` ersetzt (z. B. `de.nall.chan.elro` wird zu `de_nall_chan_elro`).  

|                 Name                 |       Ident        |                   Beschreibung                    |
| :----------------------------------: | :----------------: | :-----------------------------------------------: |
|    Downloads gesamt (alle Module)    |       Total        |    Summe der Downloads insgesamt aller Module     |
| Downloads letzte 30 Tage (alle Module) |      Monthly       | Summe der Downloads der letzten 30 Tage aller Module (nur mit der Einstellung dafür) |
|    `<Modulname>`: Downloads gesamt    |  `<Bundle>`_Total  |          Downloads insgesamt des Moduls           |
| `<Modulname>`: Downloads letzte 30 Tage | `<Bundle>`_Monthly | Downloads der letzten 30 Tage des Moduls (nur mit der Einstellung dafür) |

- Der Name einer Variable wird beim Anlegen aus dem Namen des Moduls im Module Store gebildet und danach nicht mehr geändert.  
- Liefert der Module Store ein Modul nicht mehr (z. B. nach der Übertragung an einen anderen Account), bleiben dessen Variablen mit dem letzten Wert und ihrem Archiv erhalten. Sie können von Hand gelöscht werden.  

> [!NOTE]
> Die Summe „Downloads gesamt (alle Module)“ ändert sich sprunghaft, wenn ein Modul zum Account hinzukommt oder ihn verlässt. Im Archiv erscheint das als Ausreißer.

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz hat eine eigene Kachel. Ob sie oder die Liste der Statusvariablen erscheint, wird in der Kachel-Visualisierung eingestellt.  

- **Zeitraum:** „Heute“, „Gestern“, „7 Tage“ und „30 Tage“ zeigen die Downloads aus dem Archiv und erscheinen nur, wenn die Variablen „Downloads gesamt“ archiviert werden. „30 Tage (Store)“ zeigt den Wert des Module Store und erscheint nur mit der Einstellung „Variablen für die Downloads der letzten 30 Tage anlegen“. „Gesamt“ zeigt die Downloads insgesamt.  
- **Rangliste:** alle Module, sortiert nach den Downloads im gewählten Zeitraum, oben rechts die Summe.  
- **Verlauf:** Downloads je Tag der letzten 30 Tage aus dem Archiv (ab der Kachelgröße 5 × 4 und maximiert; bei breiten, flachen Kacheln wie maximiert am Handy im Querformat neben der Rangliste). Ein Klick auf ein Modul der Rangliste zeigt nur dessen Verlauf, ein weiterer Klick wieder alle Module. Ein Klick auf einen Tag des Verlaufs zeigt in der Rangliste die Downloads dieses Tages, ein weiterer Klick auf den Tag oder auf einen Zeitraum hebt die Auswahl auf.  
- In kleinen Kacheln wechselt ein Klick auf den Zeitraum zum nächsten. Die Kachel 1 × 1 zeigt nur die Summe.  

|               Maximiert               |                    7 × 4                    |
| :-----------------------------------: | :-----------------------------------------: |
| ![Maximiert](imgs/tile_maximized.png) | ![Kachel 7 × 4](imgs/tile_instance_7x4.png) |

|                    3 × 2                    |                    1 × 1                    |
| :-----------------------------------------: | :-----------------------------------------: |
| ![Kachel 3 × 2](imgs/tile_instance_3x2.png) | ![Kachel 1 × 1](imgs/tile_instance_1x1.png) |

Ein Download zählt für den Tag, an dem der Abruf ihn zum ersten Mal sieht. „Heute“ wächst deshalb mit jedem Abruf des Tages. Downloads nach dem Abruf kurz vor Mitternacht zählen zum Folgetag.  

### WebFront Visualisierung

Die Statusvariablen werden im WebFront als Werte angezeigt. Das Symbol der Variablen (Font Awesome) zeigt das WebFront nicht an.  

## 7. PHP-Befehlsreferenz

```php
bool MSH_Update(integer $InstanzID);
```

Fragt die Downloadzahlen im Module Store ab und schreibt die Statusvariablen.  
Liefert `true`, wenn die Zahlen gelesen und geschrieben wurden. Im Fehlerfall wird eine Meldung ausgegeben und `false` zurückgegeben, die Variablen bleiben unverändert.  

```php
MSH_Update(12345);
```

```php
bool MSH_EnableLogging(integer $InstanzID);
```

Schaltet die Archivierung für alle Statusvariablen der Instanz ein, die noch nicht archiviert werden („Downloads gesamt“ als Zähler). Bereits archivierte Variablen bleiben unverändert.  
Liefert `true` bei Erfolg und `false`, wenn es keine Archiv-Instanz gibt.  

```php
MSH_EnableLogging(12345);
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dieses Modul hat keine bedienbaren Statusvariablen und keine eigenen Aktionen.  

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

PayPal:  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

Wunschliste:  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 10. Lizenz

[Custom NC-SA](../LICENSE)
