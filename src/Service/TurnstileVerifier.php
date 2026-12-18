<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Service;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\CaptchaVerificationException;
use Symfony\Component\HttpClient\HttpOptions;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class TurnstileVerifier implements CaptchaVerifierInterface
{
    private const CONNECT_TIMEOUT = 3.0;

    private const TOTAL_TIMEOUT = 5.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $endpoint,
        private string $secretKey,
        private ?string $hostname = null,
        private bool $strict = false,
    ) {}

    public function verify(string $response, ?string $remoteIp = null, ?string $action = null): void
    {
        $data = [
            'secret' => $this->secretKey,
            'response' => $response,
            'idempotency_key' => Uuid::v5(Uuid::fromString(Uuid::NAMESPACE_DNS), hash('ripemd160', $response))->toRfc4122(),
        ];

        if (null !== $remoteIp) {
            $data['remoteip'] = $remoteIp;
        }

        $options = (new HttpOptions())
            ->setBody($data)
            ->setMaxDuration(self::TOTAL_TIMEOUT)
        ;

        // max_connect_duration is available since Symfony 8.1
        if (method_exists(HttpOptions::class, 'setMaxConnectDuration')) {
            $options->setMaxConnectDuration(self::CONNECT_TIMEOUT);
        }

        try {
            $result = $this->httpClient->request('POST', $this->endpoint, $options->toArray())->toArray();
        } catch (ExceptionInterface $e) {
            throw new CaptchaVerificationException('Turnstile verification failed.', 0, $e);
        }

        if (!($result['success'] ?? false)) {
            throw new CaptchaVerificationException(
                implode(', ', $result['error-codes'] ?? ['Unexpected error.'])
            );
        }

        if (!$this->strict) {
            return;
        }

        if (null !== $action && ($result['action'] ?? null) !== $action) {
            throw new CaptchaVerificationException(sprintf('Action mismatch: expected "%s".', $action));
        }

        if (null !== $this->hostname && ($result['hostname'] ?? null) !== $this->hostname) {
            throw new CaptchaVerificationException(sprintf('Hostname mismatch: expected "%s".', $this->hostname));
        }
    }
}
