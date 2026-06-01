<?php

declare(strict_types=1);

namespace DigitaldevLx\LaravelEupago\Http\Controllers;

use DigitaldevLx\LaravelEupago\Enums\PaymentMethod;
use DigitaldevLx\LaravelEupago\Events\ApplePayReferencePaid;
use DigitaldevLx\LaravelEupago\Events\CallbackReceived;
use DigitaldevLx\LaravelEupago\Events\CreditCardReferencePaid;
use DigitaldevLx\LaravelEupago\Events\GooglePayReferencePaid;
use DigitaldevLx\LaravelEupago\Events\MBReferencePaid;
use DigitaldevLx\LaravelEupago\Events\MBWayReferencePaid;
use DigitaldevLx\LaravelEupago\Http\Requests\CallbackRequest;
use DigitaldevLx\LaravelEupago\Models\ApplePayReference;
use DigitaldevLx\LaravelEupago\Models\CreditCardReference;
use DigitaldevLx\LaravelEupago\Models\GooglePayReference;
use DigitaldevLx\LaravelEupago\Models\MbReference;
use DigitaldevLx\LaravelEupago\Models\MbwayReference;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CallbackController extends Controller
{
    public function callback(CallbackRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validatedData */
        $validatedData = $request->validated();

        $paymentMethod = PaymentMethod::tryFrom((string) $validatedData['mp']);

        if ($paymentMethod === null) {
            return response()->json(['response' => 'Unsupported payment method'], 422);
        }

        // Strip the API key (and channel) before handing the payload to listeners:
        // the event is serialized to the queue store and visible to every listener.
        event(new CallbackReceived(
            Arr::except($validatedData, ['chave_api', 'canal']),
            $paymentMethod->value,
        ));

        [$modelClass, $eventClass, $updateFields] = match ($paymentMethod) {
            PaymentMethod::Multibanco => [
                MbReference::class,
                MBReferencePaid::class,
                ['state' => 1, 'transaction_id' => $validatedData['transacao']],
            ],
            PaymentMethod::MBWay => [
                MbwayReference::class,
                MBWayReferencePaid::class,
                ['state' => 1],
            ],
            PaymentMethod::CreditCard => [
                CreditCardReference::class,
                CreditCardReferencePaid::class,
                ['state' => 1, 'callback_transaction_id' => $validatedData['transacao']],
            ],
            PaymentMethod::GooglePay => [
                GooglePayReference::class,
                GooglePayReferencePaid::class,
                ['state' => 1, 'callback_transaction_id' => $validatedData['transacao']],
            ],
            PaymentMethod::ApplePay => [
                ApplePayReference::class,
                ApplePayReferencePaid::class,
                ['state' => 1, 'callback_transaction_id' => $validatedData['transacao']],
            ],
        };

        // Claim the pending reference under a row lock so two concurrent callbacks
        // cannot both pass the state == 0 check and fire the "paid" event twice.
        /** @var MbReference|MbwayReference|CreditCardReference|GooglePayReference|ApplePayReference|null $reference */
        $reference = DB::transaction(function () use ($modelClass, $validatedData, $updateFields) {
            $reference = $modelClass::query()
                ->where('reference', $validatedData['referencia'])
                ->where('value', $validatedData['valor'])
                ->where('state', 0)
                ->lockForUpdate()
                ->first();

            if ($reference === null) {
                return null;
            }

            $reference->update($updateFields);

            return $reference;
        });

        if ($reference === null) {
            return response()->json(['response' => 'No pending reference found'], 404);
        }

        if (config('eupago.log_callbacks', true)) {
            Log::info('EuPago reference paid', [
                'method' => $paymentMethod->value,
                'model' => class_basename($modelClass),
                'id' => $reference->getKey(),
                'reference' => $validatedData['referencia'],
            ]);
        }

        event(new $eventClass($reference));

        return response()->json(['response' => 'Success'], 200);
    }
}
