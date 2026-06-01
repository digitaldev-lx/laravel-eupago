<?php

declare(strict_types=1);

namespace DigitaldevLx\LaravelEupago\Http\Requests;

use Closure;
use DigitaldevLx\LaravelEupago\Enums\PaymentMethod;
use DigitaldevLx\LaravelEupago\Events\InvalidCallbackReceived;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'valor' => ['required', 'numeric'],
            'canal' => [
                'required',
                Rule::in([config('eupago.channel')]),
            ],
            'referencia' => ['required'],
            'transacao' => ['required'],
            'identificador' => ['required', 'integer'],
            'mp' => ['required', Rule::enum(PaymentMethod::class)],
            'chave_api' => [
                'required',
                $this->validApiKey(),
            ],
            'data' => ['required', 'date_format:Y-m-d:H:i:s'],
            'entidade' => ['required'],
            'comissao' => ['required', 'numeric'],
            'local' => ['nullable'],
        ];
    }

    /**
     * Constant-time comparison of the supplied API key against the configured one.
     *
     * Using hash_equals() avoids the timing side-channel that a plain string
     * comparison (e.g. Rule::in) would expose.
     */
    protected function validApiKey(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $expected = (string) config('eupago.api_key');

            if ($expected === '' || ! is_string($value) || ! hash_equals($expected, $value)) {
                $fail('The :attribute is invalid.');
            }
        };
    }

    protected function passedValidation(): void
    {
        if (! config('eupago.log_callbacks', true)) {
            return;
        }

        // Never log the full URL or payload: both carry the API key in clear text.
        Log::info('EuPago callback received', [
            'referencia' => $this->input('referencia'),
            'mp' => $this->input('mp'),
            'transacao' => $this->input('transacao'),
            'valor' => $this->input('valor'),
        ]);
    }

    /**
     * Return a generic 422 for any validation failure.
     *
     * This is a server-to-server webhook, so we reply with JSON instead of the
     * default redirect, and we deliberately do not disclose which field failed
     * in the HTTP response (it would let an attacker probe the API key /
     * channel). Listeners can still inspect the failure via the
     * InvalidCallbackReceived event, whose payload has the API key redacted.
     */
    protected function failedValidation(Validator $validator): void
    {
        event(new InvalidCallbackReceived(
            Arr::except($this->all(), ['chave_api', 'canal']),
            $validator->errors()->toArray(),
        ));

        throw new HttpResponseException(
            response()->json(['response' => 'Invalid callback request'], 422)
        );
    }
}
