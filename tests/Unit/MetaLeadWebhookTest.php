<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Webkul\MetaLead\Http\Controllers\WebhookController;
use Webkul\MetaLead\Jobs\ProcessMetaLeadWebhookJob;

beforeEach(function () {
    Queue::fake();

    $this->controller = new WebhookController;
});

it('verifies meta webhook subscription challenge', function () {
    config(['meta_lead.verify_token' => 'test-verify-token']);

    $request = Request::create('/webhook', 'GET', [
        'hub_mode'         => 'subscribe',
        'hub_verify_token' => 'test-verify-token',
        'hub_challenge'    => 'challenge-123',
    ]);

    $response = $this->controller->handle($request);

    expect($response->getContent())->toBe('challenge-123')
        ->and($response->getStatusCode())->toBe(200);
});

it('rejects invalid meta webhook verification token', function () {
    config(['meta_lead.verify_token' => 'expected-token']);

    $request = Request::create('/webhook', 'GET', [
        'hub_mode'         => 'subscribe',
        'hub_verify_token' => 'wrong-token',
        'hub_challenge'    => 'challenge-123',
    ]);

    $response = $this->controller->handle($request);

    expect($response->getStatusCode())->toBe(403);
});

it('accepts signed meta webhook payloads', function () {
    config(['meta_lead.app_secret' => 'super-secret', 'meta_lead.page_id' => '42']);

    $payload = json_encode([
        'entry' => [
            [
                'changes' => [
                    [
                        'field' => 'leadgen',
                        'value' => [
                            'leadgen_id' => '123456789',
                            'page_id'    => 42,
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $signature = 'sha256='.hash_hmac('sha256', $payload, 'super-secret');

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'HTTP_X-Hub-Signature-256' => $signature,
        'CONTENT_TYPE'             => 'application/json',
    ], $payload);

    $response = $this->controller->handle($request);

    expect($response->getContent())->toBe('EVENT_RECEIVED')
        ->and($response->getStatusCode())->toBe(200);

    Queue::assertPushed(ProcessMetaLeadWebhookJob::class);
});

it('rejects unsigned meta webhook payloads when secret is configured', function () {
    config(['meta_lead.app_secret' => 'super-secret']);

    $request = Request::create('/webhook', 'POST', [
        'entry' => [],
    ]);

    $response = $this->controller->handle($request);

    expect($response->getStatusCode())->toBe(403);
});

it('fails closed with missing secrets, and rejects blank verification tokens', function () {
    config(['meta_lead.app_secret' => null, 'meta_lead.verify_token' => null]);
    expect($this->controller->handle(Request::create('/webhook', 'POST'))->getStatusCode())->toBe(403)
        ->and($this->controller->handle(Request::create('/webhook', 'GET', [
            'hub_mode' => 'subscribe', 'hub_verify_token' => '', 'hub_challenge' => 'challenge',
        ]))->getStatusCode())->toBe(403);
});

it('ignores signed event payloads for an unconfigured page', function () {
    config(['meta_lead.app_secret' => 'super-secret', 'meta_lead.page_id' => '42']);
    $body = json_encode(['entry' => [['id' => '43', 'changes' => [
        ['field' => 'leadgen', 'value' => ['leadgen_id' => '123456789', 'page_id' => '43']],
    ]]]]);
    $request = Request::create('/webhook', 'POST', [], [], [], [
        'HTTP_X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'super-secret'),
        'CONTENT_TYPE' => 'application/json',
    ], $body);
    expect($this->controller->handle($request)->getStatusCode())->toBe(200);
    Queue::assertNothingPushed();
});
