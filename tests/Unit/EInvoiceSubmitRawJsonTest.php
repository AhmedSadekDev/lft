<?php

namespace Tests\Unit;

use App\Services\EInvoiceService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use ReflectionClass;
use Tests\TestCase;

class EInvoiceSubmitRawJsonTest extends TestCase
{
    public function test_submit_invoice_forwards_raw_document_json_without_reencoding(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'submissionId' => 'sub-1',
                'acceptedDocuments' => [['uuid' => 'u-1']],
            ])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $service = new EInvoiceService();
        $ref = new ReflectionClass($service);
        $clientProp = $ref->getProperty('client');
        $clientProp->setAccessible(true);
        $clientProp->setValue($service, new Client(['handler' => $stack]));
        $baseProp = $ref->getProperty('baseUri');
        $baseProp->setAccessible(true);
        $baseProp->setValue($service, 'https://api.example.test');

        // Deliberate number literals that must survive unchanged.
        $documentJson = '{"internalID":"A-1","totalAmount":0.0,"netAmount":468.9,"signatures":[{"signatureType":"I","value":"SIG"}]}';

        $result = $service->submitInvoice($documentJson, 'token-xyz');

        $this->assertTrue($result['status'] ?? false);
        $this->assertCount(1, $history);
        $body = (string) $history[0]['request']->getBody();
        $this->assertSame('{"documents":['.$documentJson.']}', $body);
        $this->assertStringContainsString('"totalAmount":0.0', $body);
        $this->assertStringContainsString('"netAmount":468.9', $body);
        $this->assertStringNotContainsString('"totalAmount":0,', $body);
    }
}
