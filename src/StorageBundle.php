<?php

namespace OneToMany\StorageBundle;

use OneToMany\StorageBundle\Bridge\Amazon\FileClient as AmazonFileClient;
use OneToMany\StorageBundle\Bridge\Amazon\S3Client;
use OneToMany\StorageBundle\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use OneToMany\StorageBundle\Contract\StorageClientInterface;
use OneToMany\StorageBundle\Resource\Registry;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

class StorageBundle extends AbstractBundle
{
    protected string $extensionAlias = 'onetomany_storage';

    /**
     * @see Symfony\Component\HttpKernel\Bundle\BundleInterface
     */
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container
            ->registerForAutoconfiguration(FileClientInterface::class)
            ->addTag('onetomany.storage.file_client');
    }

    /**
     * @see Symfony\Component\Config\Definition\ConfigurableInterface
     *
     * @param DefinitionConfigurator<'array'> $definition
     */
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition
            ->rootNode()
                ->addDefaultsIfNotSet()
                ->children()
                    ->stringNode('vendor')
                        ->cannotBeEmpty()
                        ->defaultValue('mock')
                    ->end()
                    ->stringNode('bucket')
                        ->cannotBeEmpty()
                        ->defaultValue('@@not-a-real-bucket')
                    ->end()
                    ->stringNode('custom_url')
                        ->defaultNull()
                    ->end()
                    ->integerNode('signed_url_lifetime')
                        ->min(1)
                        ->max(604800)
                        ->defaultValue(3600)
                    ->end()
                    ->arrayNode('amazon_client')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->stringNode('bucket')
                                ->cannotBeEmpty()
                                ->defaultNull()
                            ->end()
                            ->stringNode('custom_url')
                                ->defaultNull()
                            ->end()
                            ->integerNode('signed_url_lifetime')
                                ->min(1)
                                ->max(604800)
                                ->defaultNull()
                            ->end()
                            ->enumNode('version')
                                ->info('Only exists for compatibility with the AWS SDK, S3 has a single version')
                                ->values(['latest', '2006-03-01'])
                                ->defaultValue('latest')
                            ->end()
                            ->stringNode('region')
                                ->cannotBeEmpty()
                                ->defaultValue('us-east-1')
                            ->end()
                            ->stringNode('endpoint')
                                ->defaultNull()
                            ->end()
                            ->booleanNode('use_path_style_endpoint')
                                ->defaultFalse()
                            ->end()
                            ->arrayNode('credentials')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->stringNode('key')
                                        ->defaultNull()
                                    ->end()
                                    ->stringNode('secret')
                                        ->defaultNull()
                                    ->end()
                                    ->stringNode('token')
                                        ->defaultNull()
                                    ->end()
                                ->end()
                            ->end()
                            ->integerNode('retries')
                                ->min(0)
                                ->defaultValue(3)
                            ->end()
                            ->arrayNode('http')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->floatNode('connect_timeout')
                                        ->min(0)
                                        ->defaultNull()
                                    ->end()
                                    ->floatNode('timeout')
                                        ->min(0)
                                        ->defaultNull()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('mock_client')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->stringNode('bucket')
                                ->cannotBeEmpty()
                                ->defaultNull()
                            ->end()
                            ->stringNode('custom_url')
                                ->defaultNull()
                            ->end()
                            ->integerNode('signed_url_lifetime')
                                ->min(1)
                                ->max(604800)
                                ->defaultNull()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @see Symfony\Component\DependencyInjection\Extension\ConfigurableExtensionInterface
     *
     * @param array{
     *   vendor: non-empty-lowercase-string,
     *   bucket: non-empty-string,
     *   custom_url: ?non-empty-string,
     *   signed_url_lifetime: positive-int,
     *   amazon_client: array{
     *     bucket: ?non-empty-string,
     *     custom_url: ?non-empty-string,
     *     signed_url_lifetime: ?positive-int,
     *     version: 'latest'|'2006-03-01',
     *     region: non-empty-string,
     *     endpoint: ?string,
     *     use_path_style_endpoint: bool,
     *     credentials: array{
     *       key: ?string,
     *       secret: ?string,
     *       token: ?string,
     *     },
     *     retries: non-negative-int,
     *     http: array{
     *       connect_timeout: ?float,
     *       timeout: ?float,
     *     },
     *   },
     *   mock_client: array{
     *     bucket: ?non-empty-string,
     *     custom_url: ?non-empty-string,
     *     signed_url_lifetime: ?positive-int,
     *   },
     * } $config
     */
    #[\Override]
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        $container
            ->services()
                // Storage Client
                ->set(Registry::class)
                    ->arg('$files', tagged_locator('onetomany.storage.file_client', 'vendor'))
                ->set(StorageClient::class)
                    ->arg('$vendor', $config['vendor'])
                    ->arg('$registry', service(Registry::class))
                    ->alias(StorageClientInterface::class, service(StorageClient::class))

                // Amazon S3
                ->set(S3Client::class)
                    ->arg('$region', $config['amazon_client']['region'])
                    ->arg('$key', $config['amazon_client']['credentials']['key'])
                    ->arg('$secret', $config['amazon_client']['credentials']['secret'])
                    ->arg('$token', $config['amazon_client']['credentials']['token'])
                    ->arg('$endpoint', $config['amazon_client']['endpoint'])
                    ->arg('$usePathStyleEndpoint', $config['amazon_client']['use_path_style_endpoint'])
                    ->arg('$retries', $config['amazon_client']['retries'])
                    ->arg('$connectTimeout', $config['amazon_client']['http']['connect_timeout'])
                    ->arg('$timeout', $config['amazon_client']['http']['timeout'])
                    ->arg('$httpClient', service('http_client')->nullOnInvalid())

                // File Clients
                ->set(AmazonFileClient::class)
                    ->tag('onetomany.storage.file_client', ['vendor' => 'amazon'])
                    ->arg('$s3Client', service(S3Client::class))
                    ->arg('$bucket', $config['amazon_client']['bucket'] ?? $config['bucket'])
                    ->arg('$customUrl', $config['amazon_client']['custom_url'] ?? $config['custom_url'])
                    ->arg('$signedUrlLifetime', $config['amazon_client']['signed_url_lifetime'] ?? $config['signed_url_lifetime'])
                ->set(MockFileClient::class)
                    ->tag('onetomany.storage.file_client', ['vendor' => 'mock'])
                    ->arg('$bucket', $config['mock_client']['bucket'] ?? $config['bucket'])
                    ->arg('$customUrl', $config['mock_client']['custom_url'] ?? $config['custom_url'])
                    ->arg('$signedUrlLifetime', $config['mock_client']['signed_url_lifetime'] ?? $config['signed_url_lifetime'])
        ;
    }
}
