<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\Service;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\CaptchaVerificationException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\TurnstileVerifier;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\HttpOptions;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class TurnstileVerifierTest extends TestCase
{
    private const ENDPOINT = 'http://turnstile.cloudflare.localhost/verify';

    private const SECRET = 'secret-key';

    private HttpClientInterface|MockObject $httpClientMock;

    protected function setUp(): void
    {
        $this->httpClientMock = $this->createMock(HttpClientInterface::class);
    }

    public function testVerifyWithSuccessfulResponse(): void
    {
        $this->mockResponse(['success' => true], 'valid-token');

        $this->verifier()->verify('valid-token');
    }

    public function testVerifyWithUnsuccessfulResponse(): void
    {
        $this->mockResponse(['success' => false, 'error-codes' => ['Invalid token.']], 'invalid-token');

        $this->expectException(CaptchaVerificationException::class);
        $this->expectExceptionMessage('Invalid token.');

        $this->verifier()->verify('invalid-token');
    }

    public function testTimeoutFailsClosed(): void
    {
        $this->httpClientMock
            ->expects(self::once())
            ->method('request')
            ->willThrowException(new TimeoutException('Connection timed out.'))
        ;

        $this->expectException(CaptchaVerificationException::class);

        $this->verifier()->verify('valid-token');
    }

    public function testStrictPassesWhenActionAndHostnameMatch(): void
    {
        $this->mockResponse(['success' => true, 'action' => 'draft', 'hostname' => 'api.nuvola.pl'], 'valid-token');

        $this->verifier(hostname: 'api.nuvola.pl', strict: true)->verify('valid-token', null, 'draft');
    }

    public function testStrictThrowsOnActionMismatch(): void
    {
        $this->mockResponse(['success' => true, 'action' => 'publish'], 'valid-token');

        $this->expectException(CaptchaVerificationException::class);
        $this->expectExceptionMessage('Action mismatch: expected "draft".');

        $this->verifier(strict: true)->verify('valid-token', null, 'draft');
    }

    public function testStrictThrowsOnHostnameMismatch(): void
    {
        $this->mockResponse(['success' => true, 'action' => 'draft', 'hostname' => 'evil.nuvola.pl'], 'valid-token');

        $this->expectException(CaptchaVerificationException::class);
        $this->expectExceptionMessage('Hostname mismatch: expected "api.nuvola.pl".');

        $this->verifier(hostname: 'api.nuvola.pl', strict: true)->verify('valid-token', null, 'draft');
    }

    private function verifier(?string $hostname = null, bool $strict = false): TurnstileVerifier
    {
        return new TurnstileVerifier($this->httpClientMock, self::ENDPOINT, self::SECRET, $hostname, $strict);
    }

    private function mockResponse(array $result, string $token): void
    {
        $responseMock = $this->createMock(ResponseInterface::class);
        $responseMock->expects(self::once())->method('toArray')->willReturn($result);

        $this->httpClientMock
            ->expects(self::once())
            ->method('request')
            ->with('POST', self::ENDPOINT, self::callback(
                static function (array $options) use ($token): bool {
                    return self::SECRET === ($options['body']['secret'] ?? null)
                        && $token === ($options['body']['response'] ?? null)
                        && !array_key_exists('idempotency_key', $options['body'])
                        && 5.0 === ($options['max_duration'] ?? null)
                        && (!method_exists(HttpOptions::class, 'setMaxConnectDuration') || 3.0 === ($options['max_connect_duration'] ?? null));
                }
            ))
            ->willReturn($responseMock)
        ;
    }
}
