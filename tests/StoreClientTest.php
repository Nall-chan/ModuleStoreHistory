<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/StoreClient.php';

use ModuleStoreHistory\StoreClient;
use ModuleStoreHistory\StoreException;
use PHPUnit\Framework\TestCase;

/**
 * Prüft Anfrage und Auswertung der Antwort des MCP-Servers (ohne Netzwerk).
 * Der Aufbau der Antworten entspricht der am 04.12.2026 geprüften Schnittstelle.
 */
class StoreClientTest extends TestCase
{
    public function tearDown(): void
    {
        StoreClient::$Transport = null;
    }

    /**
     * Antwort des MCP-Servers: Die Modulliste steht als JSON-Text in result.content[0].text.
     */
    public static function McpResponse(array $List, bool $IsError = false): string
    {
        $Result = ['content' => [['type' => 'text', 'text' => json_encode($List)]]];
        if ($IsError) {
            $Result['isError'] = true;
        }
        return json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $Result]);
    }

    public static function Entry(string $Bundle, string $Name, int $Total, int $Monthly): array
    {
        return [
            'bundle'     => $Bundle,
            'name'       => $Name,
            'statistics' => ['downloadsTotal' => $Total, 'downloadsMonthly' => $Monthly],
            'stable'     => ['status' => 'released', 'version' => '1.0', 'build' => 1, 'date' => 0]
        ];
    }

    public function testParseModules(): void
    {
        $Body = self::McpResponse([
            self::Entry('de.nall.chan.elro', 'ELRO', 318, 7),
            self::Entry('de.nall.chan.map5000', 'MAP5000', 0, 0)
        ]);
        $this->assertSame([
            ['Bundle' => 'de.nall.chan.elro', 'Name' => 'ELRO', 'Total' => 318, 'Monthly' => 7],
            ['Bundle' => 'de.nall.chan.map5000', 'Name' => 'MAP5000', 'Total' => 0, 'Monthly' => 0]
        ], StoreClient::ParseResponse(200, $Body));
    }

    public function testParseEventStream(): void
    {
        $Body = "event: message\ndata: " . self::McpResponse([self::Entry('a.b', 'AB', 1, 1)]) . "\n\n";
        $this->assertCount(1, StoreClient::ParseResponse(200, $Body));
    }

    public function testMissingNameFallsBackToBundle(): void
    {
        $Entry = self::Entry('a.b', '', 1, 1);
        unset($Entry['name']);
        $this->assertSame('a.b', StoreClient::ParseResponse(200, self::McpResponse([$Entry]))[0]['Name']);
    }

    public function testEmptyList(): void
    {
        $this->assertSame([], StoreClient::ParseResponse(200, self::McpResponse([])));
    }

    public static function ErrorProvider(): array
    {
        $NoStatistics = self::Entry('a.b', 'AB', 1, 1);
        unset($NoStatistics['statistics']);
        return [
            'connection reset'   => [0, 'Connection was reset', StoreException::Connection],
            'unauthorized'       => [401, '{"message":"Unauthorized"}', StoreException::Unauthorized],
            'forbidden'          => [403, '', StoreException::Unauthorized],
            'server error'       => [500, '"Some Accounts do not exist"', StoreException::Request],
            'json-rpc error'     => [200, '{"jsonrpc":"2.0","id":1,"error":{"code":-32602,"message":"Unknown tool"}}', StoreException::Request],
            'tool error'         => [200, self::McpResponse(['x']), StoreException::Data],
            'isError'            => [200, json_encode(['result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => 'Some Accounts do not exist']]]]), StoreException::Request],
            'no json'            => [200, '<html>', StoreException::Data],
            'no content'         => [200, '{"jsonrpc":"2.0","id":1,"result":{}}', StoreException::Data],
            'object, not a list' => [200, self::McpResponse(['bundle' => 'a.b']), StoreException::Data],
            'missing statistics' => [200, self::McpResponse([$NoStatistics]), StoreException::Data]
        ];
    }

    /**
     * @dataProvider ErrorProvider
     */
    #[PHPUnit\Framework\Attributes\DataProvider('ErrorProvider')]
    public function testErrors(int $Status, string $Body, int $Code): void
    {
        try {
            StoreClient::ParseResponse($Status, $Body);
            $this->fail('no exception');
        } catch (StoreException $Exception) {
            $this->assertSame($Code, $Exception->getCode());
            $this->assertSame(StoreException::Messages[$Code], $Exception->getMessage());
        }
    }

    public function testDetailIsKept(): void
    {
        try {
            StoreClient::ParseResponse(0, 'Connection was reset');
        } catch (StoreException $Exception) {
            $this->assertSame('Connection was reset', $Exception->GetDetail());
        }
    }

    public function testRequestOnlyCallsReadingTool(): void
    {
        $Captured = [];
        StoreClient::$Transport = function (string $Url, array $Headers, string $Body) use (&$Captured): array
        {
            $Captured = [$Url, $Headers, json_decode($Body, true)];
            return [200, StoreClientTest::McpResponse([])];
        };
        StoreClient::RequestModules('secret', '', 'de');
        $this->assertSame('https://api.symcon.de/mcp', $Captured[0]);
        $this->assertContains('Authorization: Bearer secret', $Captured[1]);
        $this->assertSame('tools/call', $Captured[2]['method']);
        $this->assertSame('publish_my_modules', $Captured[2]['params']['name']);
        $this->assertSame(['language' => 'de'], $Captured[2]['params']['arguments']);

        StoreClient::RequestModules('secret', 'froema', 'en');
        $this->assertSame(['language' => 'en', 'account' => 'froema'], $Captured[2]['params']['arguments']);
    }
}
