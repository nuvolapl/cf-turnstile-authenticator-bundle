<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\DependencyInjection;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\DependencyInjection\CloudflareTurnstileAuthenticatorExtension;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\RequiredCaptchaSubscriber;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\TurnstileVerifier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class CloudflareTurnstileAuthenticatorExtensionTest extends TestCase
{
    public function testLoadInternal(): void
    {
        $container = new ContainerBuilder();
        $extension = new CloudflareTurnstileAuthenticatorExtension();

        $mergedConfig = [
            'endpoint'    => 'http://turnstile.cloudflare.localhost/verify',
            'secret_key'  => 'secret-key',
            'header_name' => 'x-custom-header',
            'hostname'    => 'api.example.com',
            'strict'      => true,
        ];

        $extension->loadInternal($mergedConfig, $container);

        $definition = $container->getDefinition(TurnstileVerifier::class);

        $this->assertSame('http://turnstile.cloudflare.localhost/verify', $definition->getArgument(1));
        $this->assertSame('secret-key', $definition->getArgument(2));
        $this->assertSame('api.example.com', $definition->getArgument(3));
        $this->assertTrue($definition->getArgument(4));

        $subscriber = $container->getDefinition(RequiredCaptchaSubscriber::class);

        $this->assertSame('x-custom-header', $subscriber->getArgument(1));
    }

    public function testGetAlias(): void
    {
        $extension = new CloudflareTurnstileAuthenticatorExtension();

        $this->assertSame('cf_turnstile_authenticator', $extension->getAlias());
    }
}
