<?php

declare(strict_types=1);

use DigitaldevLx\LaravelEupago\Events\MBWayReferenceCreated;
use DigitaldevLx\LaravelEupago\Events\MBWayReferenceCreationFailed;
use DigitaldevLx\LaravelEupago\MBWay\MBWay;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    Event::fake();
    config(['eupago.api_key' => 'test-key', 'eupago.env' => 'test']);
    $this->history = [];
});

function fakeMbway(Response $response, array &$history, string $alias = '912345678'): MBWay
{
    $stack = HandlerStack::create(new MockHandler([$response]));
    $stack->push(Middleware::history($history));

    $mbway = new class(50.00, 7, $alias, 'Test payment') extends MBWay
    {
        public ?HandlerStack $stack = null;

        protected function client(): Client
        {
            return new Client([...parent::client()->getConfig(), 'handler' => $this->stack]);
        }
    };
    $mbway->stack = $stack;

    return $mbway;
}

it('creates a reference on the v1.02 endpoint', function () {
    $mbway = fakeMbway(new Response(201, [], json_encode([
        'transactionStatus' => 'Success',
        'transactionID' => 'abc123',
        'reference' => '938447',
    ])), $this->history);

    $result = $mbway->create();

    expect($result)->toMatchArray([
        'success' => true,
        'state' => 0,
        'reference' => '938447',
        'value' => 50.00,
        'alias' => '912345678',
        'transaction_id' => 'abc123',
    ])->and($mbway->hasErrors())->toBeFalse();

    $request = $this->history[0]['request'];

    expect((string) $request->getUri())->toBe('https://sandbox.eupago.pt/api/v1.02/mbway/create')
        ->and($request->getHeaderLine('Authorization'))->toBe('ApiKey test-key')
        ->and(json_decode((string) $request->getBody(), true))->toEqual(['payment' => [
            'identifier' => '7',
            'amount' => ['value' => 50, 'currency' => 'EUR'],
            'customerPhone' => '912345678',
            'countryCode' => '+351',
        ]]);

    Event::assertDispatched(MBWayReferenceCreated::class);
});

it('reports a refusal without throwing', function (Response $response, string $code, string $text) {
    $mbway = fakeMbway($response, $this->history);

    $result = $mbway->create();

    expect($result['success'])->toBeFalse()
        ->and($result['reference'])->toBeNull()
        ->and($mbway->getErrors())->toEqual([$code => $text]);

    Event::assertDispatched(MBWayReferenceCreationFailed::class);
    Event::assertNotDispatched(MBWayReferenceCreated::class);
})->with([
    'rejected' => [new Response(400, [], '{"transactionStatus":"Rejected","code":"PHONE_INVALID","text":"Invalid phone"}'), 'PHONE_INVALID', 'Invalid phone'],
    'not json' => [new Response(404, [], '<html>Not Found</html>'), '404', 'Unknown error'],
]);

it('splits the country code from the phone number', function (string $alias, string $countryCode, string $phone) {
    $mbway = fakeMbway(new Response(201, [], '{"transactionStatus":"Success","reference":"1"}'), $this->history, $alias);
    $mbway->create();

    $payment = json_decode((string) $this->history[0]['request']->getBody(), true)['payment'];

    expect($payment['countryCode'])->toBe($countryCode)
        ->and($payment['customerPhone'])->toBe($phone);
})->with([
    ['912345678', '+351', '912345678'],
    ['351912345678', '+351', '912345678'],
    ['+351 912 345 678', '+351', '912345678'],
    ['351#912345678', '+351', '912345678'],
    ['34#612345678', '+34', '612345678'],
]);
