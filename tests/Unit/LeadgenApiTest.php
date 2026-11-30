<?php

namespace Anibalealvarezs\FacebookGraphApi\Tests\Unit;

use Anibalealvarezs\FacebookGraphApi\Enums\TokenSample;
use Anibalealvarezs\FacebookGraphApi\FacebookGraphApi;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class LeadgenApiTest extends TestCase
{
    public function testGetPageLeadgenFormsIncludesPaginationAndFields(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['data' => [['id' => 'form_1', 'name' => 'Lead Form']]])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new Client(['handler' => $stack]);

        $api = new FacebookGraphApi(
            userId: 'user_1',
            pageAccessToken: 'page_token',
            guzzleClient: $client
        );

        $result = $api->getPageLeadgenForms('page_123', 50, 'cursor_abc', 'id,name,status');

        $this->assertSame('form_1', $result['data'][0]['id']);
        $this->assertCount(1, $history);
        $uri = (string) $history[0]['request']->getUri();
        $this->assertStringContainsString('page_123/leadgen_forms', $uri);
        $this->assertStringContainsString('limit=50', $uri);
        $this->assertStringContainsString('after=cursor_abc', $uri);
        $this->assertStringContainsString('fields=id%2Cname%2Cstatus', $uri);
    }

    public function testGetFormLeadsIncludesFieldsAndFiltering(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['data' => [['id' => 'lead_1']]])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new Client(['handler' => $stack]);

        $api = new FacebookGraphApi(
            userId: 'user_1',
            pageAccessToken: 'page_token',
            guzzleClient: $client
        );

        $filtering = [
            ['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => 1700000000],
        ];
        $result = $api->getFormLeads(
            'form_1',
            100,
            'cursor_xyz',
            'id,created_time,ad_id,adset_id,campaign_id,form_id,platform,field_data',
            $filtering
        );

        $this->assertSame('lead_1', $result['data'][0]['id']);
        $this->assertCount(1, $history);
        $uri = (string) $history[0]['request']->getUri();
        $this->assertStringContainsString('form_1/leads', $uri);
        $this->assertStringContainsString('after=cursor_xyz', $uri);
        $this->assertStringContainsString('fields=id%2Ccreated_time', $uri);
        $this->assertStringContainsString('filtering=', $uri);
    }
}
