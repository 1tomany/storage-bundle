<?php

namespace OneToMany\StorageBundle\Tests;

use OneToMany\StorageBundle\Bridge\AbstractFileClient;
use OneToMany\StorageBundle\Bridge\Amazon\FileClient as AmazonFileClient;
use OneToMany\StorageBundle\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use OneToMany\StorageBundle\Contract\StorageClientInterface;
use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\SignUrlResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;
use OneToMany\StorageBundle\StorageBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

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
            [['vendor' => 'amazon', 'amazon_client' => ['credentials' => ['key' => 'key', 'secret' => 'secret']]], 'amazon', AmazonFileClient::class],
        ];

        return $provider;
    }

    #[DataProvider('providerMissingCredentials')]
    public function testStorageClientRequiresCredentialsWhenVendorIsAmazon(?string $key, ?string $secret): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key and secret used to sign requests cannot be empty.');

        $this->createStorageClient([
            'vendor' => 'amazon',
            'amazon_client' => [
                'credentials' => [
                    'key' => $key,
                    'secret' => $secret,
                ],
            ],
        ]);
    }

    /**
     * @return list<array{?string, ?string}>
     */
    public static function providerMissingCredentials(): array
    {
        return [
            [null, null],
            ['key', null],
            [null, 'secret'],
        ];
    }

    public function testAmazonClientSupportsAwsSdkOptions(): void
    {
        $container = $this->createContainer([
            'vendor' => 'amazon',
            'bucket' => 'default',
            'amazon_client' => [
                'version' => 'latest',
                'region' => 'auto',
                'endpoint' => 'https://storage.example',
                'use_path_style_endpoint' => true,
                'credentials' => [
                    'key' => 'key',
                    'secret' => 'secret',
                    'token' => 'token',
                ],
                'retries' => 0,
                'http' => [
                    'connect_timeout' => 5,
                    'timeout' => 30,
                ],
            ],
        ]);

        $response = new MockResponse();
        $container->register('http_client', MockHttpClient::class)->setArguments([$response]);

        $this->getStorageClient($container)->files->upload(__DIR__.'/../data/label.jpeg', 'label.jpeg');

        $options = $response->getRequestOptions();
        $this->assertIsArray($options['normalized_headers']);

        $this->assertEquals('https://storage.example/default/label.jpeg', $response->getRequestUrl());
        $this->assertEquals(['x-amz-security-token: token'], $options['normalized_headers']['x-amz-security-token']);
        $this->assertEquals(5.0, $options['max_connect_duration']);
        $this->assertEquals(30.0, $options['max_duration']);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('providerConfigAndSignedUrlLifetime')]
    public function testSignedUrlLifetimeIsConfigurable(
        array $config,
        int $lifetime,
    ): void {
        $_ENV['SIGNED_URL_LIFETIME'] = '120';

        try {
            $url = $this->createStorageClient($config)->files->signUrl('label.jpeg')->getUrl();
        } finally {
            unset($_ENV['SIGNED_URL_LIFETIME']);
        }

        $this->assertStringEndsWith("?lifetime={$lifetime}", $url);
    }

    /**
     * @return list<
     *   array{
     *     array<string, mixed>,
     *     positive-int,
     *   },
     * >
     */
    public static function providerConfigAndSignedUrlLifetime(): array
    {
        $provider = [
            [[], 3600],
            [['signed_url_lifetime' => 60], 60],
            [['signed_url_lifetime' => 60, 'mock_client' => ['signed_url_lifetime' => 90]], 90],
            [['signed_url_lifetime' => '%env(int:SIGNED_URL_LIFETIME)%'], 120],
        ];

        return $provider;
    }

    #[DataProvider('providerInvalidSignedUrlLifetime')]
    public function testSignedUrlLifetimeMustBeValid(int $lifetime): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('onetomany_storage.signed_url_lifetime');

        $this->createStorageClient(['signed_url_lifetime' => $lifetime]);
    }

    /**
     * @return list<array{int}>
     */
    public static function providerInvalidSignedUrlLifetime(): array
    {
        return [
            [0],
            [604801],
        ];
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
                'amazon_client' => ['credentials' => ['key' => 'key', 'secret' => 'secret']],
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

            #[\Override]
            public function signUrl(
                string $remoteKey,
                ?int $lifetime = null,
            ): SignUrlResponse {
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
