<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/StoreClientTest.php';

use ModuleStoreHistory\StoreClient;
use PHPUnit\Framework\TestCase;

/**
 * Zustand der Replikation; die Test-Stubs kennen diese Funktionen nicht.
 */
class ReplicationState
{
    public static bool $Active = false;
    public static int $Mode = 1;
    public static bool $Failover = false;

    public static function Set(bool $Active, bool $Failover = false, int $Mode = 1): void
    {
        self::$Active = $Active;
        self::$Failover = $Failover;
        self::$Mode = $Mode;
    }
}

if (!function_exists('IPS_IsReplicationActive')) {
    function IPS_IsReplicationActive(): bool
    {
        return ReplicationState::$Active;
    }
    function IPS_GetReplicationMode(): int
    {
        return ReplicationState::$Mode;
    }
    function IPS_IsReplicationFailoverActive(): bool
    {
        return ReplicationState::$Failover;
    }
}

/**
 * Prüft, dass die Instanz auf dem Slave einer Replikation im StandBy nichts abruft und nichts schreibt.
 */
class ReplicationTest extends TestCase
{
    private const ModuleID = '{F08A9EFA-756F-4CEA-9ED5-76F800DD8E8D}';
    private const ArchiveID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    private const Standby = 106;

    private int $Archive = 0;
    private int $Requests = 0;

    protected function setUp(): void
    {
        ReplicationState::Set(false);
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
        $this->Archive = IPS_CreateInstance(self::ArchiveID);
        $this->Requests = 0;
    }

    protected function tearDown(): void
    {
        ReplicationState::Set(false);
        StoreClient::$Transport = null;
        parent::tearDown();
    }

    public function testStandbyPromoteDemote(): void
    {
        $Iid = $this->CreateWithData();
        $Before = $this->Snapshot($Iid);

        ReplicationState::Set(true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(self::Standby, $this->InstanceStatus($Iid));
        $this->assertSame($Before, $this->Snapshot($Iid));

        ReplicationState::Set(true, true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(IS_ACTIVE, $this->InstanceStatus($Iid));
        $this->assertTrue(MSH_Update($Iid));

        ReplicationState::Set(true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(self::Standby, $this->InstanceStatus($Iid));
    }

    /**
     * Ein überfälliger Abruf wird nach dem Befördern nachgeholt.
     */
    public function testOverdueQueryAfterPromotion(): void
    {
        ReplicationState::Set(true);
        $Iid = $this->CreateConfigured();
        $this->assertSame(0, $this->Snapshot($Iid)['Timer']);
        ReplicationState::Set(true, true);
        IPS_ApplyChanges($Iid);
        $this->assertSame(5000, $this->Snapshot($Iid)['Timer']);
    }

    public function testStandbyWithoutTokenIsInactive(): void
    {
        ReplicationState::Set(true);
        $this->assertSame(IS_INACTIVE, $this->InstanceStatus(IPS_CreateInstance(self::ModuleID)));
    }

    public function testKernelStart(): void
    {
        $Iid = $this->CreateWithData();
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $SetTimer = new ReflectionMethod($Intf, 'SetTimerInterval');
        $SetTimer->invoke($Intf, 'Update', 0);
        $Intf->MessageSink(0, 0, IPS_KERNELSTARTED, []);
        $this->assertGreaterThan(0, $this->Snapshot($Iid)['Timer']);

        ReplicationState::Set(true);
        $Intf->MessageSink(0, 0, IPS_KERNELSTARTED, []);
        $this->assertSame(self::Standby, $this->InstanceStatus($Iid));
    }

    /**
     * Die Prüfung gilt auch ohne vorheriges ApplyChanges.
     */
    public function testUpdateIsRejected(): void
    {
        $Iid = $this->CreateWithData();
        $Before = $this->Snapshot($Iid);
        $Requests = $this->Requests;
        ReplicationState::Set(true);
        $this->ExpectStandbyMessage($Iid);
        $this->assertFalse(MSH_Update($Iid));
        $this->assertSame($Requests, $this->Requests);
        $this->assertSame($Before, $this->Snapshot($Iid));
    }

    public function testEnableLoggingIsRejected(): void
    {
        $Iid = $this->CreateWithData();
        ReplicationState::Set(true);
        $this->ExpectStandbyMessage($Iid);
        $this->assertFalse(MSH_EnableLogging($Iid));
        $this->assertFalse(AC_GetLoggingStatus($this->Archive, IPS_GetObjectIDByIdent('Total', $Iid)));
    }

    /**
     * Wird das System während der Anfrage zurückgestuft, schreibt die Instanz weder Werte noch einen Fehlerstatus.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ResponseCodes')]
    public function testDemotedDuringRequest(int $Code): void
    {
        $Iid = $this->CreateWithData();
        $Before = $this->Snapshot($Iid);
        $this->Respond(999, $Code, true);
        $this->ExpectStandbyMessage($Iid);
        $this->assertFalse(MSH_Update($Iid));
        $this->assertSame($Before, $this->Snapshot($Iid));
        $this->assertSame(IS_ACTIVE, $this->InstanceStatus($Iid));
    }

    public static function ResponseCodes(): array
    {
        return ['OK' => [200], 'Unauthorized' => [401]];
    }

    public function testParallelReplicationIsNoStandby(): void
    {
        ReplicationState::Set(true, false, 0);
        $this->assertSame(IS_ACTIVE, $this->InstanceStatus($this->CreateWithData()));
    }

    /**
     * Objekt-IDs kommen nur über FindIDForIdent, nicht über das unterdrückte GetIDForIdent.
     */
    public function testNoSuppressedOwnCalls(): void
    {
        $this->assertStringNotContainsString('@$this->', file_get_contents(__DIR__ . '/../ModuleStoreHistory/module.php'));
    }

    private function CreateConfigured(): int
    {
        $Iid = IPS_CreateInstance(self::ModuleID);
        IPS_SetConfiguration($Iid, json_encode(['Token' => 'very-secret-token']));
        IPS_ApplyChanges($Iid);
        return $Iid;
    }

    private function CreateWithData(): int
    {
        $Iid = $this->CreateConfigured();
        $this->Respond(10);
        $this->assertTrue(MSH_Update($Iid));
        return $Iid;
    }

    private function Respond(int $Total, int $Code = 200, bool $Demote = false): void
    {
        StoreClient::$Transport = function (string $Url, array $Headers, string $Body) use ($Total, $Code, $Demote): array
        {
            $this->Requests++;
            if ($Demote) {
                ReplicationState::Set(true);
            }
            return [$Code, $Code === 200 ? StoreClientTest::McpResponse([StoreClientTest::Entry('a.b', 'AB', $Total, 1)]) : ''];
        };
    }

    private function ExpectStandbyMessage(int $Iid): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($Intf->Translate('This system is in standby, nothing is changed.') . PHP_EOL);
    }

    private function InstanceStatus(int $Iid): int
    {
        return IPS_GetInstance($Iid)['InstanceStatus'];
    }

    /**
     * Alles, was im StandBy unverändert bleiben muss.
     */
    private function Snapshot(int $Iid): array
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
        return [
            'Values'     => array_map(fn (int $Vid): array => [$Vid, GetValue($Vid)], IPS_GetChildrenIDs($Iid)),
            'Attributes' => $Intf->GetPersistence()['attributes'],
            'Timer'      => (new ReflectionMethod($Intf, 'GetTimerInterval'))->invoke($Intf, 'Update')
        ];
    }
}
