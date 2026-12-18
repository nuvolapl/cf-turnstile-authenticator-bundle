<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public const DEFAULT_CF_TRUNSTILE_ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('cf_turnstile_authenticator');
        $treeBuilder->getRootNode()
            ->children()
            ->booleanNode('enabled')->defaultTrue()->end()
            ->scalarNode('endpoint')->cannotBeEmpty()->defaultValue(self::DEFAULT_CF_TRUNSTILE_ENDPOINT)->end()
            ->scalarNode('secret_key')->isRequired()->cannotBeEmpty()->end()
            ->scalarNode('header_name')->cannotBeEmpty()->defaultValue('x-cf-turnstile-response')->end()
            ->scalarNode('hostname')->defaultNull()->end()
            ->booleanNode('strict')->defaultFalse()->end()
            ->booleanNode('skip_authenticated')->defaultFalse()->end()
            ->scalarNode('http_client')->defaultNull()->end()
            ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
