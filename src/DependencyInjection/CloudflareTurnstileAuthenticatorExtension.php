<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\DependencyInjection;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\RequiredCaptchaSubscriber;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\TurnstileVerifier;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\DependencyInjection\ConfigurableExtension;

final class CloudflareTurnstileAuthenticatorExtension extends ConfigurableExtension
{
    public function loadInternal(array $mergedConfig, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader(
            $container,
            new FileLocator(__DIR__.'/../Resources/config')
        );

        $loader->load('services.yaml');

        $definition = $container->getDefinition(TurnstileVerifier::class);
        $definition->replaceArgument(1, $mergedConfig['endpoint']);
        $definition->replaceArgument(2, $mergedConfig['secret_key']);
        $definition->replaceArgument(3, $mergedConfig['hostname']);
        $definition->replaceArgument(4, $mergedConfig['strict']);

        if (null !== ($mergedConfig['http_client'] ?? null)) {
            $definition->replaceArgument(0, new Reference($mergedConfig['http_client']));
        }

        $definition = $container->getDefinition(RequiredCaptchaSubscriber::class);
        $definition->replaceArgument(1, $mergedConfig['header_name']);
        $definition->replaceArgument(2, $mergedConfig['skip_authenticated'] ?? false);
        $definition->replaceArgument(4, $mergedConfig['enabled'] ?? true);
    }

    public function getAlias(): string
    {
        return 'cf_turnstile_authenticator';
    }
}
