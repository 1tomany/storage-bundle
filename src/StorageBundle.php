<?php

namespace OneToMany\StorageBundle;

use OneToMany\StorageBundle\Bridge\Amazon\FileClient as AmazonFileClient;
use OneToMany\StorageBundle\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use OneToMany\StorageBundle\Contract\StorageClientInterface;
use OneToMany\StorageBundle\DependencyInjection\Compiler\AmazonFileClientPass;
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

        $container->addCompilerPass(new AmazonFileClientPass());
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
                            ->stringNode('s3_client')
                                ->cannotBeEmpty()
                                ->defaultValue('aws.s3')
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
     *   amazon_client: array{
     *     bucket: ?non-empty-string,
     *     custom_url: ?non-empty-string,
     *     s3_client: non-empty-string,
     *   },
     *   mock_client: array{
     *     bucket: ?non-empty-string,
     *     custom_url: ?non-empty-string,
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

                // File Clients
                ->set(MockFileClient::class)
                    ->tag('onetomany.storage.file_client', ['vendor' => 'mock'])
                    ->arg('$bucket', $config['mock_client']['bucket'] ?? $config['bucket'])
                    ->arg('$customUrl', $config['mock_client']['custom_url'] ?? $config['custom_url'])
        ;

        // The value of an environment variable isn't known until runtime
        $builder->resolveEnvPlaceholders($config['vendor'], null, $envVars);

        if ('amazon' === $config['vendor'] || [] !== ($envVars ?? [])) {
            $container
                ->services()
                    ->set(AmazonFileClient::class)
                        ->tag('onetomany.storage.file_client', ['vendor' => 'amazon'])
                        ->arg('$s3Client', service($config['amazon_client']['s3_client']))
                        ->arg('$bucket', $config['amazon_client']['bucket'] ?? $config['bucket'])
                        ->arg('$customUrl', $config['amazon_client']['custom_url'] ?? $config['custom_url'])
            ;
        }
    }
}
