<?php

declare(strict_types=1);
/**
 * @addtogroup modulestorehistory
 * @{
 *
 * @file          StoreClient.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.01
 */

namespace ModuleStoreHistory;

/**
 * Fehler beim Abruf aus dem Module Store.
 * Der Code nennt die Art des Fehlers, Detail den Text der Gegenstelle (nie das Token).
 */
class StoreException extends \Exception
{
    /** Keine HTTP-Antwort (z. B. Verbindung zurückgesetzt, Zeitüberschreitung). */
    public const Connection = 1;
    /** Token abgelehnt (HTTP 401/403). */
    public const Unauthorized = 2;
    /** Der Store meldet einen Fehler (HTTP-Status, JSON-RPC-Fehler oder Fehler des Werkzeugs). */
    public const Request = 3;
    /** Die Antwort hat nicht den erwarteten Aufbau. */
    public const Data = 4;

    /** Englische Texte (Übersetzungsschlüssel) je Code. */
    public const Messages = [
        self::Connection   => 'Connection to the Module Store failed.',
        self::Unauthorized => 'The Module Store rejected the MCP token.',
        self::Request      => 'The Module Store reported an error.',
        self::Data         => 'The Module Store returned unexpected data.'
    ];

    private string $Detail;

    public function __construct(int $Code, string $Detail = '')
    {
        parent::__construct(self::Messages[$Code], $Code);
        $this->Detail = mb_substr(trim($Detail), 0, 200);
    }

    public function GetDetail(): string
    {
        return $this->Detail;
    }
}

/**
 * Liest die Downloadzahlen aller Module eines Accounts über den MCP-Server des Module Store.
 *
 * Es wird ausschließlich das lesende Werkzeug publish_my_modules aufgerufen.
 * Die Klasse hat keine Abhängigkeit zu Symcon.
 */
class StoreClient
{
    public const Url = 'https://api.symcon.de/mcp';
    public const Tool = 'publish_my_modules';
    public const Timeout = 15;

    /**
     * Ersatz für den HTTP-Aufruf (nur für Tests): function (string $Url, array $Headers, string $Body): array.
     * Rückgabe wie Send(): [HTTP-Status, Body].
     *
     * @var callable|null
     */
    public static $Transport = null;

    /**
     * Fragt die Module eines Accounts ab.
     *
     * @param string $Token    MCP-Token des Store-Accounts
     * @param string $Account  Login eines verwalteten Accounts, leer = Account des Tokens
     * @param string $Language Sprache der Modulnamen (de oder en)
     *
     * @throws StoreException
     *
     * @return array Liste mit je Modul: Bundle (string), Name (string), Total (int), Monthly (int)
     */
    public static function RequestModules(string $Token, string $Account, string $Language): array
    {
        $Arguments = ['language' => $Language];
        if ($Account !== '') {
            $Arguments['account'] = $Account;
        }
        $Body = json_encode([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/call',
            'params'  => ['name' => self::Tool, 'arguments' => $Arguments]
        ]);
        $Headers = [
            'Authorization: Bearer ' . $Token,
            'Content-Type: application/json',
            'Accept: application/json, text/event-stream'
        ];
        $Transport = self::$Transport ?? [self::class, 'Send'];
        [$Status, $Response] = $Transport(self::Url, $Headers, $Body);
        return self::ParseResponse((int) $Status, (string) $Response);
    }

    /**
     * Wertet die Antwort des MCP-Servers aus.
     *
     * @param int    $Status HTTP-Status, 0 = keine HTTP-Antwort
     * @param string $Body   Body der Antwort bzw. Fehlertext der Verbindung
     *
     * @throws StoreException
     *
     * @return array Liste mit je Modul: Bundle (string), Name (string), Total (int), Monthly (int)
     */
    public static function ParseResponse(int $Status, string $Body): array
    {
        if ($Status === 0) {
            throw new StoreException(StoreException::Connection, $Body);
        }
        if (($Status === 401) || ($Status === 403)) {
            throw new StoreException(StoreException::Unauthorized, 'HTTP ' . $Status);
        }
        if ($Status !== 200) {
            throw new StoreException(StoreException::Request, 'HTTP ' . $Status . ' ' . $Body);
        }
        $Response = json_decode(self::ExtractJson($Body), true);
        if (!is_array($Response)) {
            throw new StoreException(StoreException::Data, 'no JSON');
        }
        if (isset($Response['error'])) {
            throw new StoreException(StoreException::Request, (string) ($Response['error']['message'] ?? ''));
        }
        $Text = $Response['result']['content'][0]['text'] ?? null;
        if (!is_string($Text)) {
            throw new StoreException(StoreException::Data, 'no content');
        }
        if ($Response['result']['isError'] ?? false) {
            throw new StoreException(StoreException::Request, $Text);
        }
        $List = json_decode($Text, true);
        if (!is_array($List) || !array_is_list($List)) {
            throw new StoreException(StoreException::Data, 'no module list');
        }
        $Modules = [];
        foreach ($List as $Entry) {
            $Bundle = $Entry['bundle'] ?? null;
            $Total = $Entry['statistics']['downloadsTotal'] ?? null;
            $Monthly = $Entry['statistics']['downloadsMonthly'] ?? null;
            // Alles oder nichts: Ein unvollständiger Eintrag würde die Summen verfälschen.
            if (!is_string($Bundle) || ($Bundle === '') || !is_int($Total) || !is_int($Monthly)) {
                throw new StoreException(StoreException::Data, 'invalid module entry');
            }
            $Name = $Entry['name'] ?? '';
            $Modules[] = [
                'Bundle'  => $Bundle,
                'Name'    => (is_string($Name) && ($Name !== '')) ? $Name : $Bundle,
                'Total'   => $Total,
                'Monthly' => $Monthly
            ];
        }
        return $Modules;
    }

    /**
     * Liefert den JSON-Text der Antwort. Der Server antwortet mit JSON; sollte er einen Event-Stream senden,
     * steht das JSON in der letzten data-Zeile.
     *
     * @param string $Body Body der Antwort
     *
     * @return string
     */
    private static function ExtractJson(string $Body): string
    {
        $Body = trim($Body);
        if (str_starts_with($Body, '{')) {
            return $Body;
        }
        $Json = '';
        foreach (preg_split('/\r\n|\r|\n/', $Body) as $Line) {
            if (str_starts_with($Line, 'data:')) {
                $Json = trim(substr($Line, 5));
            }
        }
        return $Json;
    }

    /**
     * Sendet die Anfrage per cURL.
     *
     * @param string $Url     Adresse
     * @param array  $Headers HTTP-Header
     * @param string $Body    Body der Anfrage
     *
     * @return array [HTTP-Status, Body]; Status 0 = keine HTTP-Antwort, Body enthält dann den Fehlertext.
     */
    private static function Send(string $Url, array $Headers, string $Body): array
    {
        $Curl = curl_init($Url);
        curl_setopt_array($Curl, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $Body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $Headers,
            CURLOPT_TIMEOUT        => self::Timeout
        ]);
        $Response = curl_exec($Curl);
        if ($Response === false) {
            return [0, curl_error($Curl)];
        }
        return [curl_getinfo($Curl, CURLINFO_RESPONSE_CODE), $Response];
    }
}

/* @} */
