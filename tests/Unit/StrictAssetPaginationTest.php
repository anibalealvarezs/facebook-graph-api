<?php

declare(strict_types=1);

use Anibalealvarezs\FacebookGraphApi\FacebookGraphApi;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class StrictAssetPaginationTest extends TestCase
{
    private function client(array $responses): FacebookGraphApi
    {
        return new FacebookGraphApi(userId: 'user', appId: 'app', appSecret: 'secret', redirectUrl: 'https://example.test',
            longLivedUserAccessToken: 'token', guzzleClient: new Client(['handler' => HandlerStack::create(new MockHandler($responses))]), sleep: 0);
    }

    public function test_strict_asset_discovery_rejects_a_repeated_cursor(): void
    {
        $page = json_encode(['data' => [['id' => '1', 'name' => 'Asset']], 'paging' => ['cursors' => ['after' => 'same']]]);
        $client = $this->client([new Response(200, [], $page), new Response(200, [], $page)]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('pagination did not advance');
        $client->getAdAccounts(userId: 'user', strictPagination: true);
    }

    public function test_strict_asset_discovery_rejects_a_malformed_page(): void
    {
        $client = $this->client([new Response(200, [], '{"unexpected":true}')]);
        $this->expectException(RuntimeException::class);
        $client->getPages(userId: 'user', strictPagination: true);
    }

    public function test_strict_asset_discovery_accepts_a_complete_multi_page_response(): void
    {
        $first = json_encode(['data' => [['id' => '1', 'name' => 'First']], 'paging' => ['cursors' => ['after' => 'next']]]);
        $last = json_encode(['data' => [['id' => '2', 'name' => 'Second']]]);
        $client = $this->client([new Response(200, [], $first), new Response(200, [], $last)]);
        self::assertSame(['1', '2'], array_column($client->getPages(userId: 'user', strictPagination: true)['data'], 'id'));
    }
}
