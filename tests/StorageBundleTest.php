<?php

namespace OneToMany\StorageBundle\Tests;

use Aws\S3\S3Client;
use OneToMany\StorageBundle\Bridge\AbstractFileClient;
use OneToMany\StorageBundle\Bridge\Amazon\FileClient as AmazonFileClient;
use OneToMany\StorageBundle\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use OneToMany\StorageBundle\Contract\StorageClientInterface;
use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;
use OneToMany\StorageBundle\StorageBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;

use function assert;
use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('BundleTests')]
final class StorageBundleTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     * @param class-string<FileClientInterface> $class
     */
    #[DataProvider('providerConfigVendorAndClass')]
    public function testStorageClientUsesConfiguredVendor(
        array $config,
        string $vendor,
        string $class,
    ): void {
        $storageClient = $this->createStorageClient($config);

        $this->assertEquals($vendor, $storageClient->vendor);
        $this->assertInstanceOf($class, $storageClient->files);
    }

    /**
     * @return list<
     *   array{
     *     array<string, mixed>,
     *     non-empty-lowercase-string,
     *     class-string<FileClientInterface>,
     *   },
     * >
     */
    public static function providerConfigVendorAndClass(): array
    {
        $provider = [
            [[], 'mock', MockFileClient::class],
            [['vendor' => 'mock'], 'mock', MockFileClient::class],
            [['vendor' => 'amazon'], 'amazon', AmazonFileClient::class],
        ];

        return $provider;
    }

    public function testStorageClientDoesNotRequireAmazonS3ClientWhenVendorIsNotAmazon(): void
    {
        $container = $this->createContainer(['vendor' => 'mock']);
        $container->removeDefinition('aws.s3');

        $this->assertInstanceOf(MockFileClient::class, $this->getStorageClient($container)->files);
        $this->assertFalse($container->hasDefinition(AmazonFileClient::class));
    }

    public function testStorageClientRequiresAmazonS3ClientWhenVendorIsAmazon(): void
    {
        $container = $this->createContainer(['vendor' => 'amazon']);
        $container->removeDefinition('aws.s3');

        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessageIsOrContains('aws.s3');

        $this->getStorageClient($container);
    }

    /**
     * @param class-string<FileClientInterface> $class
     */
    #[DataProvider('providerVendorAndClass')]
    public function testStorageClientUsesVendorFromEnvironmentVariable(
        string $vendor,
        string $class,
    ): void {
        $_ENV['STORAGE_VENDOR'] = $vendor;

        try {
            $storageClient = $this->createStorageClient([
                'vendor' => '%env(STORAGE_VENDOR)%',
            ]);

            $this->assertEquals($vendor, $storageClient->vendor);
            $this->assertInstanceOf($class, $storageClient->files);
        } finally {
            unset($_ENV['STORAGE_VENDOR']);
        }
    }

    /**
     * @return list<
     *   array{
     *     non-empty-lowercase-string,
     *     class-string<FileClientInterface>,
     *   },
     * >
     */
    public static function providerVendorAndClass(): array
    {
        return [
            ['mock', MockFileClient::class],
            ['amazon', AmazonFileClient::class],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('providerConfigAndUrl')]
    public function testClientOptionsOverrideDefaultOptions(
        array $config,
        string $url,
    ): void {
        $response = $this->createStorageClient($config)->files->upload(__DIR__.'/../data/label.jpeg', 'label.jpeg');

        $this->assertEquals($url, $response->getUrl());
    }

    /**
     * @return list<
     *   array{
     *     array<string, mixed>,
     *     non-empty-string,
     *   },
     * >
     */
    public static function providerConfigAndUrl(): array
    {
        $provider = [
            [['bucket' => 'default'], 'https://mock-storage.service/default/label.jpeg'],
            [['bucket' => 'default', 'mock_client' => ['bucket' => 'mock']], 'https://mock-storage.service/mock/label.jpeg'],
            [['custom_url' => 'https://default.example'], 'https://default.example/label.jpeg'],
            [['custom_url' => 'https://default.example', 'mock_client' => ['custom_url' => 'https://mock.example']], 'https://mock.example/label.jpeg'],
        ];

        return $provider;
    }

    public function testStorageClientUsesAutoconfiguredFileClient(): void
    {
        $fileClient = new #[AsTaggedItem('custom')] readonly class('bucket') extends AbstractFileClient {
            #[\Override]
            public function upload(
                string $localPath,
                string $remoteKey,
                ?string $mimeType = null,
                bool $isPublic = true,
            ): UploadResponse {
                throw new \LogicException('Not implemented!');
            }

            #[\Override]
            public function download(
                string $remoteKey,
                ?string $localDirectory = null,
            ): DownloadResponse {
                throw new \LogicException('Not implemented!');
            }

            #[\Override]
            public function delete(string $remoteKey): DeleteResponse
            {
                throw new \LogicException('Not implemented!');
            }
        };

        $container = $this->createContainer([
            'vendor' => 'custom',
        ]);

        $container
            ->register('app.file_client', $fileClient::class)
            ->setAutoconfigured(true)
            ->setArgument('$bucket', 'bucket');

        $this->assertInstanceOf($fileClient::class, $this->getStorageClient($container)->files);
    }

    public function testStorageClientRequiresVendorToExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A storage client for the vendor "invalid" could not be found.');

        $this->createStorageClient(['vendor' => 'invalid']);
    }

    public function testClientOptionIsNotSupported(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('Unrecognized option "client"');

        $this->createStorageClient(['client' => 'mock']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createStorageClient(array $config): StorageClientInterface
    {
        return $this->getStorageClient($this->createContainer($config));
    }

    private function getStorageClient(ContainerBuilder $container): StorageClientInterface
    {
        $container->compile(true);

        $storageClient = $container->get('storage_client');
        assert($storageClient instanceof StorageClientInterface);

        return $storageClient;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createContainer(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->register('aws.s3', S3Client::class)->setArguments([['region' => 'us-east-1']]);

        $bundle = new StorageBundle();
        $bundle->build($container);

        $extension = $bundle->getContainerExtension();
        assert($extension instanceof ExtensionInterface);

        $container->registerExtension($extension);
        $container->loadFromExtension($extension->getAlias(), $config);
        $container->setAlias('storage_client', StorageClientInterface::class)->setPublic(true);

        return $container;
    }
}
