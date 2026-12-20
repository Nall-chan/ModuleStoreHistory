<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/StoreClientTest.php';

use ModuleStoreHistory\StoreClient;
use ModuleStoreHistory\Timer;
use ModuleStoreHistory\Variables;
use PHPUnit\Framework\TestCase;

/**
 * Instanz-Tests des Moduls mit den Symcon-Stubs. Der HTTP-Aufruf wird über StoreClient::$Transport ersetzt.
 */
class ModuleStoreHistoryTest extends TestCase
{
    private const ModuleID = '{F08A9EFA-756F-4CEA-9ED5-76F800DD8E8D}';
    private const ArchiveID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    private const Token = 'very-secret-token';

    private int $Archive = 0;

    /** @var array Aufrufe des Transports: [Headers, Body] */
    private array $Requests = [];

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
        $this->Archive = IPS_CreateInstance(self::ArchiveID);
        $this->Requests = [];
    }

    public function tearDown(): void
    {
        StoreClient::$Transport = null;
    }

    public function testCreateWithoutTokenIsInactive(): void
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame(0, $this->GetTimerInterval($Iid));
        $this->assertSame(3, IPS_GetProperty($Iid, 'Interval'));
        $this->assertFalse(IPS_GetProperty($Iid, 'MonthlyVariables'));
        // Vor dem ersten Abruf gibt es keine Variablen.
        $this->assertCount(0, IPS_GetChildrenIDs($Iid));
        $this->expectOutputString(IPS\InstanceManager::getInstanceInterface($Iid)->Translate('No MCP token configured.') . PHP_EOL);
        $this->assertFalse(MSH_Update($Iid));
    }

    public function testOverdueQueryStartsShortly(): void
    {
        $Iid = $this->CreateConfigured();
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame(5000, $this->GetTimerInterval($Iid));
    }

    public function testIntervalZeroDisablesTimer(): void
    {
        $Iid = $this->CreateConfigured(['Interval' => 0]);
        $this->assertSame(0, $this->GetTimerInterval($Iid));
    }

    public function testUpdateWritesVariablesAndSums(): void
    {
        $Iid = $this->CreateConfigured();
        $this->Respond([
            StoreClientTest::Entry('de.nall.chan.elro', 'ELRO', 318, 7),
            StoreClientTest::Entry('de.nall.chan.visu.dynamic', 'Dynamic Visu Control', 1453, 58)
        ]);
        $this->assertTrue(MSH_Update($Iid));
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);

        $this->assertSame(318, $this->Value($Iid, 'de_nall_chan_elro_Total'));
        $this->assertSame(7, $this->Value($Iid, 'de_nall_chan_elro_Monthly'));
        $this->assertSame(1453, $this->Value($Iid, 'de_nall_chan_visu_dynamic_Total'));
        $this->assertSame(1771, $this->Value($Iid, 'Total'));
        $this->assertSame(65, $this->Value($Iid, 'Monthly'));

        $Vid = IPS_GetObjectIDByIdent('de_nall_chan_elro_Total', $Iid);
        $this->assertSame(sprintf($Intf->Translate(Variables::NameTotal), 'ELRO'), IPS_GetName($Vid));
        $this->assertSame(VARIABLETYPE_INTEGER, IPS_GetVariable($Vid)['VariableType']);
        $this->assertSame($Intf->Translate(Variables::NameSumTotal), IPS_GetName(IPS_GetObjectIDByIdent('Total', $Iid)));

        // Nach dem Abruf läuft der Timer im eingestellten Intervall, der nächste Start richtet sich nach dem letzten Abruf.
        $this->AssertRegularDelay($Iid);
        IPS_ApplyChanges($Iid);
        $this->AssertRegularDelay($Iid);
    }

    public function testDelayFollowsIntervalAndDayEnd(): void
    {
        $Noon = strtotime('2026-12-10 12:00:00');
        $DayEnd = strtotime('2026-12-10 23:55:00');
        // Regulär: ein Intervall nach dem letzten Abruf, ein überfälliger Abruf nach der kleinsten Wartezeit.
        $this->assertSame(3 * 3600, Timer::Delay($Noon, $Noon, 3 * 3600, 100));
        $this->assertSame(3600, Timer::Delay($Noon, $Noon - 2 * 3600, 3 * 3600, 100));
        $this->assertSame(Timer::MinDelay, Timer::Delay($Noon, 0, 3 * 3600, 100));
        $this->assertSame(0, Timer::Delay($Noon, $Noon, 0, 100));
        // Der Abruf zum Tageswechsel liegt vor dem regulären Abruf.
        $this->assertSame(55 * 60 + 100, Timer::Delay($DayEnd - 55 * 60, $DayEnd - 55 * 60, 3 * 3600, 100));
        $this->assertSame($DayEnd + 255 - $Noon, Timer::Delay($Noon, $Noon, 24 * 3600, 255));
        // Im Zeitfenster ohne Abruf zum Tageswechsel: gleich nachholen.
        $this->assertSame(Timer::MinDelay, Timer::Delay($DayEnd + 200, $DayEnd - 60, 3 * 3600, 100));
        // Nach dem Abruf zum Tageswechsel gilt wieder das Intervall bzw. der Tageswechsel des Folgetags, kein zweiter Abruf im Zeitfenster.
        $this->assertSame(3 * 3600, Timer::Delay($DayEnd + 100, $DayEnd + 100, 3 * 3600, 250));
        $this->assertSame(24 * 3600 - 100 + 250, Timer::Delay($DayEnd + 100, $DayEnd + 100, 48 * 3600, 250));
    }

    public function testNewVariablesAreNotLoggedByDefault(): void
    {
        $Iid = $this->CreateConfigured();
        $this->assertFalse(IPS_GetProperty($Iid, 'AutoLogging'));
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        foreach (['Total', 'Monthly', 'a_b_Total', 'a_b_Monthly'] as $Ident) {
            $this->assertFalse(AC_GetLoggingStatus($this->Archive, IPS_GetObjectIDByIdent($Ident, $Iid)), $Ident);
        }
        // Der Button holt die Archivierung nach.
        $this->assertTrue(MSH_EnableLogging($Iid));
        foreach (['Total' => 1, 'Monthly' => 0, 'a_b_Total' => 1, 'a_b_Monthly' => 0] as $Ident => $Aggregation) {
            $Vid = IPS_GetObjectIDByIdent($Ident, $Iid);
            $this->assertTrue(AC_GetLoggingStatus($this->Archive, $Vid), $Ident);
            $this->assertSame($Aggregation, AC_GetAggregationType($this->Archive, $Vid), $Ident);
        }
    }

    public function testCopiedBearerPrefixIsRemoved(): void
    {
        $Iid = $this->CreateConfigured(['Token' => ' Bearer ' . self::Token . ' ']);
        $this->Respond([]);
        MSH_Update($Iid);
        $this->assertContains('Authorization: Bearer ' . self::Token, $this->Requests[0][0]);
    }

    public function testNewVariablesAreLoggedWithAutoLogging(): void
    {
        $Iid = $this->CreateConfigured(['AutoLogging' => true]);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        foreach (['Total' => 1, 'Monthly' => 0, 'a_b_Total' => 1, 'a_b_Monthly' => 0] as $Ident => $Aggregation) {
            $Vid = IPS_GetObjectIDByIdent($Ident, $Iid);
            $this->assertTrue(AC_GetLoggingStatus($this->Archive, $Vid), $Ident);
            $this->assertSame($Aggregation, AC_GetAggregationType($this->Archive, $Vid), $Ident);
        }
    }

    public function testLoggingDisabledByUserStaysDisabled(): void
    {
        $Iid = $this->CreateConfigured(['AutoLogging' => true]);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $Vid = IPS_GetObjectIDByIdent('a_b_Total', $Iid);
        AC_SetLoggingStatus($this->Archive, $Vid, false);
        MSH_Update($Iid);
        IPS_ApplyChanges($Iid);
        $this->assertFalse(AC_GetLoggingStatus($this->Archive, $Vid));
        // Erst der Button schaltet sie wieder ein.
        $this->assertTrue(MSH_EnableLogging($Iid));
        $this->assertTrue(AC_GetLoggingStatus($this->Archive, $Vid));
    }

    public function testEnableLoggingKeepsUserAggregation(): void
    {
        $Iid = $this->CreateConfigured(['AutoLogging' => true]);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $Vid = IPS_GetObjectIDByIdent('a_b_Total', $Iid);
        AC_SetAggregationType($this->Archive, $Vid, 0);
        MSH_EnableLogging($Iid);
        $this->assertSame(0, AC_GetAggregationType($this->Archive, $Vid));
    }

    public function testWithoutArchive(): void
    {
        IPS_DeleteInstance($this->Archive);
        $Iid = $this->CreateConfigured();
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        $this->assertTrue(MSH_Update($Iid));
        $this->expectOutputString(IPS\InstanceManager::getInstanceInterface($Iid)->Translate('No archive instance found.') . PHP_EOL);
        $this->assertFalse(MSH_EnableLogging($Iid));
    }

    public function testNamesAreNotChangedAndMissingModulesKeepTheirVariables(): void
    {
        $Iid = $this->CreateConfigured();
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1), StoreClientTest::Entry('c.d', 'CD', 5, 2)]);
        MSH_Update($Iid);
        $Vid = IPS_GetObjectIDByIdent('a_b_Total', $Iid);
        IPS_SetName($Vid, 'My name');

        // Modul c.d wurde übertragen, a.b im Store umbenannt.
        $this->Respond([StoreClientTest::Entry('a.b', 'Renamed', 12, 3)]);
        MSH_Update($Iid);
        IPS_ApplyChanges($Iid);
        $this->assertSame('My name', IPS_GetName($Vid));
        $this->assertSame(12, GetValue($Vid));
        $this->assertSame(5, $this->Value($Iid, 'c_d_Total'));
        $this->assertSame(12, $this->Value($Iid, 'Total'));
    }

    public function testDeletedVariableIsRecreated(): void
    {
        $Iid = $this->CreateConfigured();
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        IPS_DeleteVariable(IPS_GetObjectIDByIdent('a_b_Monthly', $Iid));
        IPS_DeleteVariable(IPS_GetObjectIDByIdent('Total', $Iid));
        MSH_Update($Iid);
        $this->assertSame(1, $this->Value($Iid, 'a_b_Monthly'));
        $this->assertSame(10, $this->Value($Iid, 'Total'));
    }

    public function testWithoutMonthlyVariables(): void
    {
        $Iid = $this->CreateConfigured(['MonthlyVariables' => false]);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $this->assertFalse(@IPS_GetObjectIDByIdent('a_b_Monthly', $Iid));
        $this->assertFalse(@IPS_GetObjectIDByIdent('Monthly', $Iid));
        $this->assertSame(10, $this->Value($Iid, 'a_b_Total'));

        // Nachträglich eingeschaltet: Der nächste Abruf legt sie mit ihrem Wert an.
        IPS_SetProperty($Iid, 'MonthlyVariables', true);
        IPS_ApplyChanges($Iid);
        $this->assertFalse(@IPS_GetObjectIDByIdent('a_b_Monthly', $Iid));
        MSH_Update($Iid);
        $this->assertSame(1, $this->Value($Iid, 'a_b_Monthly'));
        $this->assertIsInt(IPS_GetObjectIDByIdent('a_b_Monthly', $Iid));
        $this->assertIsInt(IPS_GetObjectIDByIdent('Monthly', $Iid));
    }

    public function testEmptyListDoesNotResetSums(): void
    {
        $Iid = $this->CreateConfigured();
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $this->Respond([]);
        $this->assertTrue(MSH_Update($Iid));
        $this->assertSame(10, $this->Value($Iid, 'Total'));
    }

    public function testAccountAndLanguageAreSent(): void
    {
        $Iid = $this->CreateConfigured(['Account' => ' FroeMa ']);
        $this->Respond([]);
        MSH_Update($Iid);
        $Arguments = json_decode($this->Requests[0][1], true)['params']['arguments'];
        $this->assertSame(['language' => 'de', 'account' => 'froema'], $Arguments);
        $this->assertContains('Authorization: Bearer ' . self::Token, $this->Requests[0][0]);
    }

    public function testRejectedTokenStopsTimer(): void
    {
        $Iid = $this->CreateConfigured();
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $this->RespondRaw(401, '{"message":"Unauthorized"}');
        ob_start();
        $Result = MSH_Update($Iid);
        $Output = ob_get_clean();
        $this->assertFalse($Result);
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->assertStringStartsWith($Intf->Translate('The Module Store rejected the MCP token.'), $Output);
        $this->assertSame(201, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame(0, $this->GetTimerInterval($Iid));
        $this->assertSame(10, $this->Value($Iid, 'Total'));

        // Ein erfolgreicher Abruf (z. B. Button nach neuem Token) aktiviert die Instanz wieder.
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 11, 1)]);
        $this->assertTrue(MSH_Update($Iid));
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
    }

    public function testConnectionErrorRetriesThreeTimes(): void
    {
        $Iid = $this->CreateConfigured();
        $this->RespondRaw(0, 'Connection was reset');
        ob_start();
        for ($Try = 1; $Try <= 3; $Try++) {
            $this->assertFalse(MSH_Update($Iid));
            $this->assertSame(30000, $this->GetTimerInterval($Iid), 'try ' . $Try);
        }
        // Vierter Fehler in Folge: bis zum regulären Intervall aufgeben, danach beginnt die Zählung neu.
        $this->assertFalse(MSH_Update($Iid));
        $this->AssertRegularDelay($Iid);
        $this->assertFalse(MSH_Update($Iid));
        $this->assertSame(30000, $this->GetTimerInterval($Iid));
        $Output = ob_get_clean();
        // Jeder Fehler wird gemeldet.
        $this->assertSame(5, substr_count($Output, 'Connection was reset'));
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Iid)['InstanceStatus']);
    }

    public function testConnectionErrorWithoutIntervalDoesNotRetry(): void
    {
        $Iid = $this->CreateConfigured(['Interval' => 0]);
        $this->RespondRaw(0, 'Connection was reset');
        ob_start();
        MSH_Update($Iid);
        ob_end_clean();
        $this->assertSame(0, $this->GetTimerInterval($Iid));
    }

    public function testStoreErrorKeepsValues(): void
    {
        $Iid = $this->CreateConfigured();
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $this->RespondRaw(500, '"Some Accounts do not exist"');
        ob_start();
        $this->assertFalse(MSH_Update($Iid));
        $Output = ob_get_clean();
        $this->assertStringContainsString('Some Accounts do not exist', $Output);
        $this->assertSame(10, $this->Value($Iid, 'a_b_Total'));
        $this->AssertRegularDelay($Iid);
    }

    public function testTokenIsNeverSentToDebugOrOutput(): void
    {
        $Iid = $this->CreateConfigured();
        IPS_EnableDebug($Iid, 600);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        ob_start();
        MSH_Update($Iid);
        $this->RespondRaw(0, 'Connection was reset');
        MSH_Update($Iid);
        $this->RespondRaw(401, '');
        MSH_Update($Iid);
        $Output = ob_get_clean();
        $Debug = json_encode(IPS\DebugServer::getDebugMessages($Iid));
        $this->assertNotSame('[]', $Debug);
        $this->assertStringNotContainsString(self::Token, $Debug);
        $this->assertStringNotContainsString(self::Token, $Output);
        $this->assertStringNotContainsString(self::Token, file_get_contents(__DIR__ . '/../ModuleStoreHistory/module.php'));
    }

    public function testTileDataWithoutArchiveValues(): void
    {
        $Iid = $this->CreateConfigured(['MonthlyVariables' => false]);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 1)]);
        MSH_Update($Iid);
        $Data = $this->TileData($Iid);
        $this->assertFalse($Data['monthly']);
        $this->assertFalse($Data['logged']);
        $this->assertCount(30, $Data['days']);
        $this->assertSame(date('Y-m-d'), $Data['days'][29]);
        $this->assertSame('AB', $Data['modules'][0]['name']);
        $this->assertSame(10, $Data['modules'][0]['total']);
        $this->assertNull($Data['modules'][0]['monthly']);
        $this->assertSame(array_fill(0, 30, 0), $Data['modules'][0]['d']);
    }

    public function testTileDataWithArchiveValues(): void
    {
        $Iid = $this->CreateConfigured(['AutoLogging' => true]);
        $this->Respond([StoreClientTest::Entry('a.b', 'AB', 10, 4)]);
        MSH_Update($Iid);
        $Vid = IPS_GetObjectIDByIdent('a_b_Total', $Iid);
        $Today = strtotime('today');
        $Yesterday = strtotime('yesterday');
        AC_StubsAddAggregatedValues($this->Archive, $Vid, 1, [
            ['TimeStamp' => $Yesterday, 'Avg' => 3.0, 'Duration' => 86400, 'Max' => 0, 'MaxTime' => 0, 'Min' => 0, 'MinTime' => 0, 'LastTime' => 0],
            ['TimeStamp' => $Today, 'Avg' => 2.0, 'Duration' => 86400, 'Max' => 0, 'MaxTime' => 0, 'Min' => 0, 'MinTime' => 0, 'LastTime' => 0]
        ]);
        $Data = $this->TileData($Iid);
        $this->assertTrue($Data['monthly']);
        $this->assertTrue($Data['logged']);
        $this->assertSame(4, $Data['modules'][0]['monthly']);
        $this->assertSame([3, 2], array_slice($Data['modules'][0]['d'], -2));
        $this->assertSame(5, array_sum($Data['modules'][0]['d']));
    }

    public function testTileReloadAndUnknownAction(): void
    {
        $Iid = $this->CreateConfigured();
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        ob_start();
        $Intf->RequestAction('TileReload', true);
        $this->assertSame('', ob_get_clean());
        $this->expectOutputString($Intf->Translate('Invalid Ident') . PHP_EOL);
        $Intf->RequestAction('Unknown', true);
    }

    public function testTileHtmlIsComplete(): void
    {
        $Iid = $this->CreateConfigured();
        $Html = IPS\InstanceManager::getInstanceInterface($Iid)->GetVisualizationTile();
        $this->assertStringNotContainsString('/*CONFIG*/', $Html);
        $this->assertStringNotContainsString('/*STYLE*/', $Html);
        $this->assertStringNotContainsString('/*SCRIPT*/', $Html);
        $this->assertStringContainsString('window.handleMessage', $Html);
        $this->assertStringNotContainsString(self::Token, $Html);
    }

    public function testTileTextsAreTranslatedAndListed(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../ModuleStoreHistory/locale.json'), true)['translations']['de'];
        foreach (ModuleStoreHistory\Tile::TextKeys as $Text) {
            $this->assertArrayHasKey($Text, $Locale, 'Tile text not translated: ' . $Text);
        }
        // Jeder Text des Kachel-Skripts (T('…')) muss in Tile::TextKeys stehen
        preg_match_all("/T\\('([^']+)'\\)/", file_get_contents(__DIR__ . '/../ModuleStoreHistory/tile.js'), $Matches);
        $this->assertNotEmpty($Matches[1]);
        foreach (array_unique($Matches[1]) as $Text) {
            $this->assertContains($Text, ModuleStoreHistory\Tile::TextKeys, 'Tile text missing in Tile::TextKeys: ' . $Text);
        }
    }

    public function testTileBlocksPinchZoomInApp(): void
    {
        // Symcon-App (Android) zoomt die Kachel sonst mit zwei Fingern und verschiebt den Ausschnitt
        $Dir = __DIR__ . '/../ModuleStoreHistory/';
        $this->assertStringContainsString('user-scalable=no', file_get_contents($Dir . 'tile.html'));
        $this->assertStringContainsString('touch-action: pan-x pan-y', file_get_contents($Dir . 'tile.css'));
        $Js = file_get_contents($Dir . 'tile.js');
        $this->assertStringContainsString("addEventListener('touchmove', blockPinch, { passive: false, capture: true })", $Js);
        $this->assertStringContainsString('e.touches.length > 1', $Js);
        // Der Inhalt folgt einem verschobenen Ausschnitt (visualViewport)
        $this->assertStringContainsString("vv.addEventListener('scroll', follow)", $Js);
        $this->assertStringContainsString("vv.addEventListener('resize', follow)", $Js);
    }

    public function testKernelVisualizationConstantsAreNotUsedDirectly(): void
    {
        // Vor Symcon 9.1 fehlen diese Konstanten: nur per defined('…') abfragen, nie direkt verwenden.
        foreach (['ModuleStoreHistory/module.php', 'libs/ModuleStoreHistoryConstants.php'] as $File) {
            $Source = file_get_contents(__DIR__ . '/../' . $File);
            $this->assertSame(0, preg_match("/(?<!')INSTANCE_VISUALIZATION_TYPE_\\w+/", $Source), $File);
            $this->assertStringNotContainsString('define(', str_replace('defined(', '', $Source), $File);
        }
    }

    public function testDayKeysAndSeries(): void
    {
        $Now = mktime(10, 0, 0, 3, 31, 2026);
        $Keys = ModuleStoreHistory\TileStatistics::DayKeys($Now, 3);
        $this->assertSame(['2026-03-29', '2026-03-30', '2026-03-31'], $Keys);
        $Rows = [
            ['TimeStamp' => mktime(0, 0, 0, 3, 30, 2026), 'Avg' => 4.4],
            ['TimeStamp' => mktime(0, 0, 0, 3, 31, 2026), 'Avg' => -2],
            ['TimeStamp' => mktime(0, 0, 0, 3, 1, 2026), 'Avg' => 99],
            ['Avg' => 5]
        ];
        $this->assertSame([0, 4, 0], ModuleStoreHistory\TileStatistics::Series($Rows, $Keys));
    }

    public function testPresentationParameters(): void
    {
        $Presentations = json_decode(file_get_contents(__DIR__ . '/presentations.json'), true);
        $Presentation = Variables::Presentation;
        $Guid = $Presentation['PRESENTATION'];
        $this->assertArrayHasKey($Guid, $Presentations);
        $Allowed = $Presentations[$Guid]['common'];
        foreach ($Presentations[$Guid]['groups'] as $Group) {
            if (in_array(VARIABLETYPE_INTEGER, $Group['variableType'], true)) {
                $Allowed = array_merge($Allowed, $Group['parameters']);
            }
        }
        foreach (array_keys($Presentation) as $Parameter) {
            if ($Parameter !== 'PRESENTATION') {
                $this->assertContains($Parameter, $Allowed);
            }
        }
    }

    public function testTextsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../ModuleStoreHistory/locale.json'), true)['translations']['de'];
        $Module = json_decode(file_get_contents(__DIR__ . '/../ModuleStoreHistory/module.json'), true);
        // Der Modulname wird nur übersetzt, wenn er als Schlüssel in der locale.json steht.
        $this->assertArrayHasKey($Module['name'], $Locale);
        $this->assertSame([], $Module['aliases']);
        $Texts = array_values(ModuleStoreHistory\StoreException::Messages);
        $Texts[] = Variables::NameSumTotal;
        $Texts[] = Variables::NameSumMonthly;
        $Texts[] = Variables::NameTotal;
        $Texts[] = Variables::NameMonthly;
        // Alle Translate('…') der Modulklasse
        preg_match_all("/Translate\\('([^']+)'\\)/", file_get_contents(__DIR__ . '/../ModuleStoreHistory/module.php'), $Matches);
        $Texts = array_merge($Texts, $Matches[1]);
        // Alle Beschriftungen des Formulars
        $Form = json_decode(file_get_contents(__DIR__ . '/../ModuleStoreHistory/form.json'), true);
        array_walk_recursive($Form, function ($Value, $Key) use (&$Texts)
        {
            if (in_array($Key, ['caption', 'suffix', 'confirm'], true)) {
                $Texts[] = $Value;
            }
        });
        foreach (array_unique($Texts) as $Text) {
            $this->assertArrayHasKey($Text, $Locale, 'not translated: ' . $Text);
        }
    }

    public function testInstanceFunctionsDoNotCollideWithPhpFunctions(): void
    {
        $Module = json_decode(file_get_contents(__DIR__ . '/../ModuleStoreHistory/module.json'), true);
        $Class = new ReflectionClass('ModuleStoreHistory');
        $Count = 0;
        foreach ($Class->getMethods(ReflectionMethod::IS_PUBLIC) as $Method) {
            if ($Method->getDeclaringClass()->getName() !== $Class->getName()) {
                continue;
            }
            $Function = $Module['prefix'] . '_' . $Method->getName();
            $IsInternal = function_exists($Function) && (new ReflectionFunction($Function))->isInternal();
            $this->assertFalse($IsInternal, $Function . ' collides with a PHP function');
            $Count++;
        }
        $this->assertGreaterThan(0, $Count);
    }

    /**
     * Legt eine Instanz mit Token und Variablen für die letzten 30 Tage an und übernimmt die Einstellungen.
     */
    private function CreateConfigured(array $Configuration = []): int
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        IPS_SetConfiguration($Iid, json_encode(array_merge(['Token' => self::Token, 'MonthlyVariables' => true], $Configuration)));
        IPS_ApplyChanges($Iid);
        return $Iid;
    }

    /**
     * Nächste Antworten des Stores: Modulliste.
     */
    private function Respond(array $List): void
    {
        $this->RespondRaw(200, StoreClientTest::McpResponse($List));
    }

    /**
     * Nächste Antworten des Stores: HTTP-Status und Body.
     */
    private function RespondRaw(int $Status, string $Body): void
    {
        StoreClient::$Transport = function (string $Url, array $Headers, string $Request) use ($Status, $Body): array
        {
            $this->Requests[] = [$Headers, $Request];
            return [$Status, $Body];
        };
    }

    /**
     * Daten der Kachel, wie sie GetVisualizationTile einbettet.
     */
    private function TileData(int $Iid): array
    {
        $Html = IPS\InstanceManager::getInstanceInterface($Iid)->GetVisualizationTile();
        $this->assertSame(1, preg_match('/window\.MSH_CONFIG = (.*);<\/script>/', $Html, $Match));
        return json_decode($Match[1], true)['data'];
    }

    private function Value(int $Iid, string $Ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($Ident, $Iid));
    }

    /**
     * Prüft, dass der Timer auf den nächsten regulären Abruf steht: ein Intervall nach jetzt,
     * spätestens der Abruf zum Tageswechsel mit seiner zufälligen Verzögerung.
     */
    private function AssertRegularDelay(int $Iid, int $Hours = 3): void
    {
        $Now = time();
        $Timer = $this->GetTimerInterval($Iid);
        $this->assertGreaterThanOrEqual((Timer::Delay($Now, $Now, $Hours * 3600, 0) - 5) * 1000, $Timer);
        $this->assertLessThanOrEqual(Timer::Delay($Now, $Now, $Hours * 3600, Timer::DayEndMaxOffset) * 1000, $Timer);
    }

    private function GetTimerInterval(int $Iid): int
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $Method = new ReflectionMethod($Intf, 'GetTimerInterval');
        return $Method->invoke($Intf, 'Update');
    }
}
