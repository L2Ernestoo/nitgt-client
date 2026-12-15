<?php

namespace Lc\Nit;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use SensitiveParameter;

final readonly class NitClient
{
    public function __construct(
        private Factory $http,
        private string $url,
        #[SensitiveParameter] private string $token = '',
        private int $timeout = 12,
    ) {}

    public function withToken(#[SensitiveParameter] string $token): self
    {
        return new self($this->http, $this->url, $token, $this->timeout);
    }

    public function normalize(string $nit): string
    {
        return NitNumber::normalize($nit);
    }

    public function isValid(string $nit): bool
    {
        return NitNumber::isValid($nit);
    }

    public function lookup(string $nit): NitResult
    {
        $nit = $this->normalize($nit);
        if ($nit === 'CF') {
            return new NitResult('CF', 'Consumidor Final', null);
        }
        if (! $this->isValid($nit)) {
            throw new NitException('invalid_format');
        }
        $base = rtrim($this->url, '/');
        if (! preg_match('~^(?:https://[a-z0-9.-]+|http://(?:localhost|127[.]0[.]0[.]1))(?::[0-9]+)?(?:/[a-z0-9._/-]*)?$~iD', $base)
            || ! preg_match('/^[!-~]+$/D', $this->token) || $this->timeout < 1) {
            throw new NitException('configuration');
        }
        try {
            $response = $this->http->acceptJson()->withToken($this->token)
                ->withoutRedirecting()->connectTimeout(3)->timeout($this->timeout)
                ->post($base.'/api/v1/nit/lookup', ['nit' => $nit]);
        } catch (ConnectionException) {
            throw new NitException('unavailable');
        }
        $status = $response->status();
        if ($status !== 200) {
            $reason = match ($status) {
                401 => 'unauthenticated',
                403 => 'forbidden',
                429 => 'rate_limited',
                422 => in_array($response->json('code'), ['invalid_format', 'invalid_nit'], true) ? $response->json('code') : 'unexpected_response',
                503 => $response->json('code') === 'provider_unavailable' ? 'provider_unavailable' : 'unavailable',
                default => $status >= 500 ? 'unavailable' : 'unexpected_response',
            };
            $delay = $response->header('Retry-After');
            throw new NitException($reason, $status, ctype_digit((string) $delay) ? (int) $delay : null);
        }
        $data = $response->json('data');
        if ($response->json('success') !== true || ($data['nit'] ?? null) !== $nit || ! is_string($data['name'] ?? null)
            || trim($data['name']) === '' || ! is_string($data['verified_at'] ?? null)
            || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $data['verified_at'])) {
            throw new NitException('unexpected_response', $status);
        }

        return new NitResult($nit, $data['name'], $data['verified_at']);
    }
}
