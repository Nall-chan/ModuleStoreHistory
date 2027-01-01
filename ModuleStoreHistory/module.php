<?php

declare(strict_types=1);
/**
 * @addtogroup modulestorehistory
 * @{
 *
 * @file          module.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.04
 */
require_once __DIR__ . '/../libs/ModuleStoreHistoryTraits.php';  // Konstanten, Store-Client und Helper

use ModuleStoreHistory\Archive;
use ModuleStoreHistory\Attribute;
use ModuleStoreHistory\Property;
use ModuleStoreHistory\Status;
use ModuleStoreHistory\StoreClient;
use ModuleStoreHistory\StoreException;
use ModuleStoreHistory\Tile;
use ModuleStoreHistory\TileStatistics;
use ModuleStoreHistory\Timer;
use ModuleStoreHistory\Variables;

/**
 * ModuleStoreHistory liest regelmäßig die Downloadzahlen aller Module eines Accounts aus dem Module Store
 * und schreibt sie in Statusvariablen. Der Verlauf entsteht über das Archiv von Symcon.
 * Erweitert IPSModuleStrict.
 *
 * @property int $Retries Anzahl der kurzfristigen Wiederholungen nach einem Verbindungsabbruch
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 * @method bool IsReplicationStandby()
 * @method int FindIDForIdent(string $Ident)
 */
class ModuleStoreHistory extends IPSModuleStrict
{
    use \ModuleStoreHistory\BufferHelper;
    use \ModuleStoreHistory\DebugHelper;
    use \ModuleStoreHistory\ReplicationStandby;
    use \ModuleStoreHistory\VariableHelper;

    /** Flags für JSON, das in eine Script-Umgebung der Kachel eingebettet wird. */
    private const TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(Property::Token, '');
        $this->RegisterPropertyString(Property::Account, '');
        $this->RegisterPropertyInteger(Property::Interval, 3);
        $this->RegisterPropertyBoolean(Property::MonthlyVariables, false);
        $this->RegisterPropertyBoolean(Property::AutoLogging, false);
        $this->RegisterAttributeString(Attribute::Modules, '[]');
        $this->RegisterAttributeInteger(Attribute::LastUpdate, 0);
        $this->RegisterTimer(Timer::Update, 0, 'MSH_Update(' . $this->InstanceID . ');');
        $this->Retries = 0;
        // Eigene Kachel, ab Symcon 9.1 auch maximiert. Ob die Kachel oder die Liste der Variablen erscheint, stellt der Nutzer in der Visualisierung ein.
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? Tile::VisualizationTypeHTMLFullscreen : Tile::VisualizationTypeHTML);
    }

    /**
     * Interne Funktion des SDK.
     * Bedienaktionen der Kachel.
     *
     * @param string $Ident Aktion
     * @param mixed  $Value Wert
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case Tile::Reload:
                // Kachel wurde geladen: aktuelle Daten senden.
                $this->PushTile();
                return;
        }
        echo $this->Translate('Invalid Ident') . PHP_EOL;
    }

    /**
     * Interne Funktion des SDK.
     * Liefert die Kachel mit den aktuellen Daten.
     */
    public function GetVisualizationTile(): string
    {
        $Texts = [];
        foreach (Tile::TextKeys as $Text) {
            $Texts[$Text] = $this->Translate($Text);
        }
        $Config = [
            'instance' => $this->InstanceID,
            'texts'    => $Texts,
            'data'     => $this->GetTileData()
        ];
        return strtr((string) file_get_contents(__DIR__ . '/tile.html'), [
            '/*CONFIG*/null' => json_encode($Config, self::TileJsonFlags),
            '/*STYLE*/'      => (string) file_get_contents(__DIR__ . '/tile.css'),
            '/*SCRIPT*/'     => (string) file_get_contents(__DIR__ . '/tile.js')
        ]);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);

        parent::ApplyChanges();

        $this->Retries = 0;

        if ($this->IsReplicationStandby()) {
            // Slave einer Replikation: kein Abruf und keine Änderung an Variablen, beides kommt vom Master.
            // Beim Befördern ruft Symcon ApplyChanges für Instanzen im Status 106 auf. Ohne Token bleibt die Instanz inaktiv.
            // Der Timer bleibt unverändert: Symcon führt ihn nicht aus, solange das System Slave ist.
            $this->SetStatus($this->ReadPropertyString(Property::Token) === '' ? IS_INACTIVE : Status::Standby);
            return;
        }

        // Darstellung der vorhandenen Variablen pflegen. Angelegt werden Variablen nur beim Abruf (WriteStatistic):
        // Erst dort steht ihr Wert fest, und die Archivierung darf erst nach dem ersten Wert beginnen.
        $WithMonthly = $this->ReadPropertyBoolean(Property::MonthlyVariables);
        $this->RefreshStatistic(Variables::Total, $this->Translate(Variables::NameSumTotal), Variables::PositionSum);
        if ($WithMonthly) {
            $this->RefreshStatistic(Variables::Monthly, $this->Translate(Variables::NameSumMonthly), Variables::PositionSum);
        }
        foreach ($this->ReadModules() as $Bundle => $Name) {
            $this->RefreshStatistic(Variables::Ident((string) $Bundle, Variables::Total), sprintf($this->Translate(Variables::NameTotal), $Name), Variables::PositionModule);
            if ($WithMonthly) {
                $this->RefreshStatistic(Variables::Ident((string) $Bundle, Variables::Monthly), sprintf($this->Translate(Variables::NameMonthly), $Name), Variables::PositionModule);
            }
        }

        if ($this->ReadPropertyString(Property::Token) === '') {
            $this->SetTimerInterval(Timer::Update, 0);
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->SetTimerInterval(Timer::Update, 0);
            return;
        }
        $this->StartTimer();
    }

    /**
     * Nachrichten aus der Nachrichtenschlange verarbeiten.
     *
     * @param int   $TimeStamp
     * @param int   $SenderID
     * @param int   $Message
     * @param array $Data
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->UnregisterMessage(0, IPS_KERNELSTARTED);
                // Startet den Timer bzw. erkennt den StandBy einer Replikation.
                $this->ApplyChanges();
                break;
        }
    }

    //################# PUBLIC

    /**
     * IPS-Instanz Funktion MSH_Update.
     * Liest die Downloadzahlen aus dem Module Store und aktualisiert die Statusvariablen.
     *
     * @return bool True wenn die Zahlen gelesen und geschrieben wurden, sonst false.
     */
    public function Update(): bool
    {
        if (!$this->CheckStandby()) {
            return false;
        }
        // Ein mitkopiertes 'Bearer ' vor dem Token entfernen.
        $Token = trim(preg_replace('/^\s*Bearer\s+/i', '', $this->ReadPropertyString(Property::Token)));
        if ($Token === '') {
            echo $this->Translate('No MCP token configured.') . PHP_EOL;
            return false;
        }
        $Account = strtolower(trim($this->ReadPropertyString(Property::Account)));
        try {
            $Modules = StoreClient::RequestModules($Token, $Account, $this->GetLanguage());
        } catch (StoreException $Exception) {
            return $this->CheckStandby() && $this->HandleError($Exception);
        }
        if (!$this->CheckStandby()) {
            // Während der Anfrage zurückgestuft: nichts mehr schreiben.
            return false;
        }
        $this->SendDebug('Modules', $Modules, 0);
        $this->Retries = 0;
        $this->WriteStatistics($Modules);
        $this->WriteAttributeInteger(Attribute::LastUpdate, time());
        $this->SetStatus(IS_ACTIVE);
        $this->StartTimer();
        $this->PushTile();
        return true;
    }

    /**
     * IPS-Instanz Funktion MSH_EnableLogging.
     * Schaltet die Archivierung für alle Statusvariablen der Instanz ein, die noch nicht archiviert werden.
     * Die Variablen 'Downloads gesamt' erhalten die Aggregation Zähler, alle anderen die Standard-Aggregation.
     * Bereits archivierte Variablen bleiben unverändert.
     *
     * @return bool True bei Erfolg, false wenn kein Archiv vorhanden ist oder das System im StandBy ist.
     */
    public function EnableLogging(): bool
    {
        if (!$this->CheckStandby()) {
            return false;
        }
        if ($this->GetArchiveID() === 0) {
            echo $this->Translate('No archive instance found.') . PHP_EOL;
            return false;
        }
        $Idents = [Variables::Total => true, Variables::Monthly => false];
        foreach (array_keys($this->ReadModules()) as $Bundle) {
            $Idents[Variables::Ident((string) $Bundle, Variables::Total)] = true;
            $Idents[Variables::Ident((string) $Bundle, Variables::Monthly)] = false;
        }
        foreach ($Idents as $Ident => $IsCounter) {
            $VariableID = $this->FindIDForIdent((string) $Ident);
            if ($VariableID === 0) {
                continue;
            }
            $this->EnableVariableLogging($VariableID, $IsCounter);
        }
        return true;
    }

    //################# PRIVATE

    /**
     * Prüft vor dem Abruf und vor dem Schreiben, ob dieses System arbeiten darf, und meldet dem Aufrufer, wenn nicht.
     *
     * @return bool false auf dem Slave einer Replikation im StandBy
     */
    private function CheckStandby(): bool
    {
        if ($this->IsReplicationStandby()) {
            echo $this->Translate('This system is in standby, nothing is changed.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Sendet die aktuellen Daten an die Kachel.
     */
    private function PushTile(): void
    {
        $this->UpdateVisualizationValue(json_encode(['type' => 'state', 'data' => $this->GetTileData()], self::TileJsonFlags));
    }

    /**
     * Stellt die Daten der Kachel zusammen: je bekanntem Modul die aktuellen Werte und die Downloads je Tag aus dem Archiv.
     *
     * @return array days (Datum je Tag, ältester zuerst), logged (Archivdaten vorhanden), monthly (Store-Wert der
     *               letzten 30 Tage vorhanden), modules (name, total, monthly, d = Downloads je Tag)
     */
    private function GetTileData(): array
    {
        $Now = time();
        $DayKeys = TileStatistics::DayKeys($Now, Tile::Days);
        $Start = strtotime($DayKeys[0] . ' 00:00:00');
        $ArchiveID = $this->GetArchiveID();
        $WithMonthly = $this->ReadPropertyBoolean(Property::MonthlyVariables);
        $HasLogged = false;
        $Modules = [];
        foreach ($this->ReadModules() as $Bundle => $Name) {
            $TotalID = $this->FindIDForIdent(Variables::Ident((string) $Bundle, Variables::Total));
            if ($TotalID === 0) {
                continue;
            }
            $Rows = [];
            if (($ArchiveID !== 0) && AC_GetLoggingStatus($ArchiveID, $TotalID)) {
                $HasLogged = true;
                try {
                    $Rows = @AC_GetAggregatedValues($ArchiveID, $TotalID, Tile::AggregationDay, $Start, 0, 0);
                } catch (\Throwable $Exception) {
                    // Noch keine Archivdaten: Verlauf bleibt leer.
                    $Rows = [];
                }
            }
            $Monthly = null;
            if ($WithMonthly && ($this->FindIDForIdent(Variables::Ident((string) $Bundle, Variables::Monthly)) > 0)) {
                $Monthly = $this->GetValue(Variables::Ident((string) $Bundle, Variables::Monthly));
            }
            $Modules[] = [
                'name'    => $Name,
                'total'   => GetValue($TotalID),
                'monthly' => $Monthly,
                'd'       => TileStatistics::Series(is_array($Rows) ? $Rows : [], $DayKeys)
            ];
        }
        return [
            'days'    => $DayKeys,
            'logged'  => $HasLogged,
            'monthly' => $WithMonthly,
            'modules' => $Modules
        ];
    }

    /**
     * Schreibt die Zahlen aller Module und die Summen. Neue Module werden gemerkt, fehlende Variablen angelegt.
     * Variablen von Modulen, die der Store nicht mehr liefert, bleiben mit ihrem letzten Wert erhalten.
     *
     * @param array $Modules Ergebnis von StoreClient::RequestModules()
     */
    private function WriteStatistics(array $Modules): void
    {
        if (count($Modules) === 0) {
            // Eine leere Liste würde die Summen auf 0 setzen und im Zähler-Archiv beim nächsten Abruf einen Sprung erzeugen.
            $this->SendDebug('Update', 'Module list is empty, variables not updated.', 0);
            return;
        }
        $WithMonthly = $this->ReadPropertyBoolean(Property::MonthlyVariables);
        $Known = $this->ReadModules();
        $KnownBefore = $Known;
        $SumTotal = 0;
        $SumMonthly = 0;
        foreach ($Modules as $Module) {
            $Bundle = $Module['Bundle'];
            $Name = $Module['Name'];
            $Known[$Bundle] = $Name;
            $this->WriteStatistic(Variables::Ident($Bundle, Variables::Total), sprintf($this->Translate(Variables::NameTotal), $Name), Variables::PositionModule, true, $Module['Total']);
            if ($WithMonthly) {
                $this->WriteStatistic(Variables::Ident($Bundle, Variables::Monthly), sprintf($this->Translate(Variables::NameMonthly), $Name), Variables::PositionModule, false, $Module['Monthly']);
            }
            $SumTotal += $Module['Total'];
            $SumMonthly += $Module['Monthly'];
        }
        if ($Known !== $KnownBefore) {
            $this->WriteAttributeString(Attribute::Modules, json_encode($Known));
        }
        $this->WriteStatistic(Variables::Total, $this->Translate(Variables::NameSumTotal), Variables::PositionSum, true, $SumTotal);
        if ($WithMonthly) {
            $this->WriteStatistic(Variables::Monthly, $this->Translate(Variables::NameSumMonthly), Variables::PositionSum, false, $SumMonthly);
        }
    }

    /**
     * Schreibt den Wert einer Statusvariable. Fehlt sie (neues Modul oder vom Nutzer gelöscht), wird sie angelegt.
     * Eine neu angelegte Variable wird archiviert, wenn der Nutzer das in der Konfiguration gewählt hat. Die Archivierung
     * beginnt erst nach dem ersten Wert: Ein Zähler, der mit 0 beginnt, würde den ganzen Bestand als Zuwachs des ersten Tages werten.
     *
     * @param string $Ident     Ident der Variable
     * @param string $Name      Name der Variable (bereits übersetzt)
     * @param int    $Position  Position im Objektbaum
     * @param bool   $IsCounter True für die Aggregation Zähler
     * @param int    $Value     Wert
     */
    private function WriteStatistic(string $Ident, string $Name, int $Position, bool $IsCounter, int $Value): void
    {
        $IsNew = $this->FindIDForIdent($Ident) === 0;
        if ($IsNew) {
            $this->MaintainVariable($Ident, $Name, VARIABLETYPE_INTEGER, Variables::Presentation, $Position, true);
        }
        $this->SetValue($Ident, $Value);
        if ($IsNew && $this->ReadPropertyBoolean(Property::AutoLogging)) {
            $this->EnableVariableLogging($this->FindIDForIdent($Ident), $IsCounter);
        }
    }

    /**
     * Aktualisiert die Darstellung einer vorhandenen Statusvariable. Name und Position bleiben unverändert.
     *
     * @param string $Ident    Ident der Variable
     * @param string $Name     Name der Variable (bereits übersetzt)
     * @param int    $Position Position im Objektbaum
     */
    private function RefreshStatistic(string $Ident, string $Name, int $Position): void
    {
        if ($this->FindIDForIdent($Ident) > 0) {
            $this->MaintainVariable($Ident, $Name, VARIABLETYPE_INTEGER, Variables::Presentation, $Position, true);
        }
    }

    /**
     * Schaltet die Archivierung einer eigenen Variable ein. Bereits archivierte Variablen bleiben unverändert.
     *
     * @param int  $VariableID ID der Variable
     * @param bool $IsCounter  True für die Aggregation Zähler
     */
    private function EnableVariableLogging(int $VariableID, bool $IsCounter): void
    {
        $ArchiveID = $this->GetArchiveID();
        if ($ArchiveID === 0) {
            return;
        }
        if (AC_GetLoggingStatus($ArchiveID, $VariableID)) {
            return;
        }
        AC_SetLoggingStatus($ArchiveID, $VariableID, true);
        AC_SetAggregationType($ArchiveID, $VariableID, $IsCounter ? Archive::AggregationCounter : Archive::AggregationStandard);
    }

    /**
     * Liefert die ID des Archivs.
     *
     * @return int ID der Archiv-Instanz oder 0, wenn es keine gibt.
     */
    private function GetArchiveID(): int
    {
        $Archives = IPS_GetInstanceListByModuleID(Archive::ModuleID);
        return count($Archives) ? $Archives[0] : 0;
    }

    /**
     * Wertet einen Fehler des Abrufs aus, setzt Status und Timer und meldet ihn dem Aufrufer.
     * Die Variablen bleiben unverändert.
     *
     * @param StoreException $Exception Fehler des Abrufs
     *
     * @return bool Immer false.
     */
    private function HandleError(StoreException $Exception): bool
    {
        // Nächster regulärer Abruf: Der fehlgeschlagene Versuch zählt dafür wie ein Abruf.
        $Interval = $this->GetDelay(time()) * 1000;
        switch ($Exception->getCode()) {
            case StoreException::Unauthorized:
                // Nicht endlos wiederholen: Der Nutzer muss ein neues Token eintragen.
                $this->Retries = 0;
                $this->SetStatus(Status::TokenRejected);
                $this->SetTimerInterval(Timer::Update, 0);
                break;
            case StoreException::Connection:
                // api.symcon.de setzt Verbindungen gelegentlich zurück: wenige kurzfristige Versuche, dann reguläres Intervall.
                if (($Interval > 0) && ($this->Retries < Timer::MaxRetries)) {
                    $this->Retries = $this->Retries + 1;
                    $this->SetTimerInterval(Timer::Update, Timer::RetryInterval * 1000);
                } else {
                    $this->Retries = 0;
                    $this->SetTimerInterval(Timer::Update, $Interval);
                }
                break;
            default:
                $this->Retries = 0;
                $this->SetTimerInterval(Timer::Update, $Interval);
                break;
        }
        $Detail = $Exception->GetDetail();
        $this->SendDebug('Error', $Exception->getMessage() . ' ' . $Detail, 0);
        echo $this->Translate($Exception->getMessage()) . ($Detail === '' ? '' : ' (' . $Detail . ')') . PHP_EOL;
        return false;
    }

    /**
     * Startet den Timer so, dass der nächste Abruf ein Intervall nach dem letzten erfolgreichen Abruf erfolgt,
     * spätestens aber zum Tageswechsel. Damit bleibt der Rhythmus über Neustarts von Symcon erhalten;
     * ein überfälliger Abruf wird nachgeholt.
     */
    private function StartTimer(): void
    {
        $this->SetTimerInterval(Timer::Update, $this->GetDelay($this->ReadAttributeInteger(Attribute::LastUpdate)) * 1000);
    }

    /**
     * Liefert die Wartezeit bis zum nächsten Abruf. Der Abruf zum Tageswechsel wird um zufällige Sekunden verzögert.
     *
     * @param int $LastUpdate Zeit des letzten Abrufs bzw. Versuchs (Unix-Zeit)
     *
     * @return int Wartezeit in Sekunden, 0 = kein automatischer Abruf.
     */
    private function GetDelay(int $LastUpdate): int
    {
        return Timer::Delay(time(), $LastUpdate, $this->ReadPropertyInteger(Property::Interval) * 3600, random_int(0, Timer::DayEndMaxOffset));
    }

    /**
     * Liefert die bisher bekannten Module.
     *
     * @return array Bundle => Name
     */
    private function ReadModules(): array
    {
        $Modules = json_decode($this->ReadAttributeString(Attribute::Modules), true);
        return is_array($Modules) ? $Modules : [];
    }

    /**
     * Sprache für die Namen der Module im Store.
     *
     * @return string de oder en
     */
    private function GetLanguage(): string
    {
        return strtolower(substr(IPS_GetSystemLanguage(), 0, 2)) === 'de' ? 'de' : 'en';
    }
}

/* @} */
