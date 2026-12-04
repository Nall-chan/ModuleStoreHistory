<?php

declare(strict_types=1);
/**
 * @addtogroup modulestorehistory
 * @{
 *
 * @file          TileStatistics.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.00
 */

namespace ModuleStoreHistory;

/**
 * Bereitet die Tageswerte aus dem Archiv für die Kachel auf.
 * Die Klasse hat keine Abhängigkeit zu Symcon.
 */
class TileStatistics
{
    /**
     * Liefert die Tage des Verlaufs, ältester zuerst, heute zuletzt.
     *
     * @param int $Now  Aktueller Zeitpunkt (Unix-Zeitstempel)
     * @param int $Days Anzahl der Tage
     *
     * @return string[] Datum im Format Y-m-d
     */
    public static function DayKeys(int $Now, int $Days): array
    {
        $Keys = [];
        for ($Index = $Days - 1; $Index >= 0; $Index--) {
            // Über den Kalender rechnen, nicht über 86400 Sekunden (Sommerzeit).
            $Keys[] = date('Y-m-d', mktime(12, 0, 0, (int) date('n', $Now), (int) date('j', $Now) - $Index, (int) date('Y', $Now)));
        }
        return $Keys;
    }

    /**
     * Ordnet die Tageswerte des Archivs (AC_GetAggregatedValues, Stufe Tag) den Tagen zu.
     * Bei der Aggregation Zähler steht in Avg der Zuwachs des Tages. Tage ohne Wert sind 0.
     *
     * @param array    $Rows    Zeilen des Archivs mit TimeStamp und Avg
     * @param string[] $DayKeys Ergebnis von DayKeys()
     *
     * @return int[] Downloads je Tag, in der Reihenfolge von $DayKeys
     */
    public static function Series(array $Rows, array $DayKeys): array
    {
        $Series = array_fill_keys($DayKeys, 0);
        foreach ($Rows as $Row) {
            if (!isset($Row['TimeStamp'], $Row['Avg'])) {
                continue;
            }
            $Key = date('Y-m-d', (int) $Row['TimeStamp']);
            if (array_key_exists($Key, $Series)) {
                $Series[$Key] += max(0, (int) round((float) $Row['Avg']));
            }
        }
        return array_values($Series);
    }
}

/* @} */
