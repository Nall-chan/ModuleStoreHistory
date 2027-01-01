<?php

declare(strict_types=1);
/**
 * @addtogroup modulestorehistory
 * @{
 *
 * @file          ModuleStoreHistoryConstants.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.04
 */

namespace ModuleStoreHistory;

/**
 * Namen der Eigenschaften (Properties).
 */
class Property
{
    /** MCP-Token des Store-Accounts (Geheimnis, nie ausgeben). */
    public const Token = 'Token';
    /** Login eines verwalteten Accounts, leer = Account des Tokens. */
    public const Account = 'Account';
    /** Abrufintervall in Stunden, 0 = kein automatischer Abruf. */
    public const Interval = 'Interval';
    /** Variablen für die Downloads der letzten 30 Tage anlegen. */
    public const MonthlyVariables = 'MonthlyVariables';
    /** Archivierung für neu angelegte Variablen automatisch einschalten. */
    public const AutoLogging = 'AutoLogging';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** Bekannte Module als JSON: Bundle => Name. */
    public const Modules = 'Modules';
    /** Zeitpunkt des letzten erfolgreichen Abrufs (Unix-Zeitstempel). */
    public const LastUpdate = 'LastUpdate';
}

/**
 * Timer und Zeiten.
 */
class Timer
{
    public const Update = 'Update';
    /** Wartezeit in Sekunden bis zum nächsten Versuch nach einem Verbindungsabbruch. */
    public const RetryInterval = 30;
    /** Anzahl der kurzfristigen Wiederholungen nach einem Verbindungsabbruch. */
    public const MaxRetries = 3;
    /** Kleinste Wartezeit in Sekunden bis zu einem fälligen Abruf. */
    public const MinDelay = 5;
    /** Uhrzeit des Abrufs zum Tageswechsel: Er liefert den letzten Stand des Tages für das Archiv. */
    public const DayEndTime = '23:55';
    /**
     * Größte zufällige Verzögerung in Sekunden nach DayEndTime. Sie verteilt die Abrufe aller Installationen.
     * Bis Mitternacht bleibt Zeit für alle Wiederholungen: 120 s + 4 Versuche je 15 s (StoreClient::Timeout) + 3 Pausen je 30 s = 270 s.
     */
    public const DayEndMaxOffset = 120;

    /**
     * Berechnet die Wartezeit bis zum nächsten Abruf: ein Intervall nach dem letzten Abruf,
     * spätestens aber zum Abruf zum Tageswechsel (DayEndTime + Offset).
     *
     * @param int $Now        Aktuelle Zeit (Unix-Zeit)
     * @param int $LastUpdate Zeit des letzten Abrufs (Unix-Zeit, 0 = noch keiner)
     * @param int $Interval   Intervall in Sekunden, 0 = kein automatischer Abruf
     * @param int $Offset     Verzögerung des Abrufs zum Tageswechsel in Sekunden
     *
     * @return int Wartezeit in Sekunden, 0 = kein Abruf.
     */
    public static function Delay(int $Now, int $LastUpdate, int $Interval, int $Offset): int
    {
        if ($Interval <= 0) {
            return 0;
        }
        $DayEnd = strtotime('today ' . self::DayEndTime, $Now);
        if ($LastUpdate >= $DayEnd) {
            // Der Abruf zum Tageswechsel ist für heute erledigt.
            $DayEnd = strtotime('tomorrow ' . self::DayEndTime, $Now);
        }
        $Due = min($LastUpdate + $Interval, $DayEnd + $Offset) - $Now;
        return min($Interval, max(self::MinDelay, $Due));
    }
}

/**
 * Statuscodes der Instanz.
 */
class Status
{
    /** StandBy, die Konstante IS_STANDBY gibt es nicht in jeder Symcon-Version. */
    public const Standby = 106;
    /** Der Store hat das MCP-Token abgelehnt. */
    public const TokenRejected = 201;
}

/**
 * Archiv (Archive Control).
 */
class Archive
{
    public const ModuleID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    public const AggregationStandard = 0;
    public const AggregationCounter = 1;
}

/**
 * Instanz-Kachel (HTML-SDK).
 */
class Tile
{
    /** Bedienaktion der Kachel: Daten anfordern (beim Laden der Kachel). */
    public const Reload = 'TileReload';
    /** Anzahl der Tage im Verlauf. */
    public const Days = 30;
    /** Stufe Tag bei AC_GetAggregatedValues. */
    public const AggregationDay = 1;
    /** Werte für SetVisualizationType (eigene Konstanten: die des Kernels gibt es nicht in jeder Version). */
    public const VisualizationTypeHTML = 1;
    public const VisualizationTypeHTMLFullscreen = 2;

    /** Englische Texte der Kachel (Schlüssel für translate() der Visu und Rückfall ohne Visu). */
    public const TextKeys = [
        'Today', 'Yesterday', '7 days', '30 days', '30 days (Store)', 'Total', 'Downloads per day', 'All modules', 'No data yet.'
    ];
}

/**
 * Statusvariablen.
 */
class Variables
{
    /** Ident der Summe und Endung der Idents je Modul: Downloads insgesamt. */
    public const Total = 'Total';
    /** Ident der Summe und Endung der Idents je Modul: Downloads der letzten 30 Tage. */
    public const Monthly = 'Monthly';

    /** Namen (Übersetzungsschlüssel) der Summen. */
    public const NameSumTotal = 'Downloads total (all modules)';
    public const NameSumMonthly = 'Downloads last 30 days (all modules)';
    /** Namen (Übersetzungsschlüssel) je Modul, %s = Name des Moduls. */
    public const NameTotal = '%s: downloads total';
    public const NameMonthly = '%s: downloads last 30 days';

    public const PositionSum = 0;
    public const PositionModule = 10;

    /** Darstellung aller Variablen. */
    public const Presentation = [
        'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
        'ICON'         => 'download'
    ];

    /**
     * Bildet den Ident einer Variable aus dem Bundle eines Moduls.
     * Idents erlauben nur Buchstaben, Ziffern und Unterstrich, z. B. de.nall.chan.elro => de_nall_chan_elro_Total.
     *
     * @param string $Bundle Bundle-ID des Moduls
     * @param string $Kind   Variables::Total oder Variables::Monthly
     *
     * @return string
     */
    public static function Ident(string $Bundle, string $Kind): string
    {
        return preg_replace('/[^a-zA-Z0-9_]/', '_', $Bundle) . '_' . $Kind;
    }
}

/* @} */
