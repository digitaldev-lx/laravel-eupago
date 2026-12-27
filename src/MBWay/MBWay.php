<?php

declare(strict_types=1);

namespace DigitaldevLx\LaravelEupago\MBWay;

use DigitaldevLx\LaravelEupago\EuPago;
use DigitaldevLx\LaravelEupago\Events\MBWayReferenceCreated;
use DigitaldevLx\LaravelEupago\Events\MBWayReferenceCreationFailed;
use GuzzleHttp\Client;

class MBWay extends EuPago
{
    public const string URI = '/api/v1.02/mbway/create';

    /**
     * @param  string  $alias  Phone number: "912345678", "351912345678", "+351912345678" or "351#912345678".
     *                         Without a country code, Portugal (+351) is assumed.
     * @param  string|null  $description  Kept for backwards compatibility: the v1.02 endpoint has no such field.
     */
    public function __construct(
        protected readonly float $value,
        protected readonly int $id,
        protected readonly string $alias,
        protected readonly ?string $description = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function create(): array
    {
        $response = $this->client()->post(self::URI, $this->getParams());

        $decoded = json_decode($response->getBody()->getContents(), true);

        /** @var array<string, mixed> $referenceData */
        $referenceData = is_array($decoded) ? $decoded : [];

        $mappedData = $this->mappedReferenceKeys($referenceData);

        if (! $mappedData['success']) {
            $this->addError(
                (string) ($referenceData['code'] ?? $response->getStatusCode()),
                (string) ($referenceData['text'] ?? $referenceData['message'] ?? 'Unknown error')
            );

            event(new MBWayReferenceCreationFailed(
                $this->errors,
                [
                    'value' => $this->value,
                    'id' => $this->id,
                    'alias' => $this->alias,
                ]
            ));
        } else {
            event(new MBWayReferenceCreated($mappedData));
        }

        return $mappedData;
    }

    /**
     * euPago answers refusals with 4xx and a JSON body, so HTTP errors are read instead of thrown.
     */
    protected function client(): Client
    {
        return new Client(['base_uri' => $this->getBaseUri(), 'http_errors' => false]);
    }

    /**
     * Same keys as the classic endpoint, so existing consumers keep working.
     *
     * @param  array<string, mixed>  $referenceData
     * @return array<string, mixed>
     */
    protected function mappedReferenceKeys(array $referenceData): array
    {
        $success = ($referenceData['transactionStatus'] ?? null) === 'Success'
            && ! empty($referenceData['reference']);

        return [
            'success' => $success,
            'state' => $success ? 0 : ($referenceData['code'] ?? null),
            'response' => $referenceData['text'] ?? $referenceData['transactionStatus'] ?? null,
            'reference' => $referenceData['reference'] ?? null,
            'value' => $this->value,
            'alias' => $this->alias,
            'transaction_id' => $referenceData['transactionID'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getParams(): array
    {
        [$countryCode, $phone] = $this->splitPhone();

        return [
            'headers' => [
                'Authorization' => 'ApiKey '.config('eupago.api_key'),
                'Accept' => 'application/json',
            ],
            'json' => [
                'payment' => [
                    'identifier' => (string) $this->id,
                    'amount' => [
                        'value' => $this->value,
                        'currency' => 'EUR',
                    ],
                    'customerPhone' => $phone,
                    'countryCode' => $countryCode,
                ],
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitPhone(): array
    {
        $alias = (string) preg_replace('/[^\d#]/', '', $this->alias);

        if (str_contains($alias, '#')) {
            [$countryCode, $phone] = explode('#', $alias, 2);

            return ['+'.$countryCode, $phone];
        }

        if (strlen($alias) === 12 && str_starts_with($alias, '351')) {
            $alias = substr($alias, 3);
        }

        return ['+351', $alias];
    }
}
