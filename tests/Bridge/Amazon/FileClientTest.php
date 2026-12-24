<?php

namespace OneToMany\StorageBundle\Tests\Bridge\Amazon;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Utils;
use OneToMany\StorageBundle\Bridge\Amazon\FileClient;
use OneToMany\StorageBundle\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_exists;
use function pathinfo;
use function realpath;
use function sys_get_temp_dir;
use function unlink;

use const PATHINFO_EXTENSION;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('AmazonTests')]
final class FileClientTest extends TestCase
{
    private const string PATH = __DIR__.'/../../../data/label.jpeg';

    private MockHandler $handler;

    /** @var list<string> */
    private array $paths = [];

    protected function setUp(): void
    {
        $this->handler = new MockHandler();
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    public function testUploadingFileIsPublicByDefault(): void
    {
        $this->handler->append(new Result());

        $response = $this->createClient()->upload(self::PATH, 'ab/label.jpeg');

        $this->assertStringEndsWith('/ab/label.jpeg', $response->getUrl());
        $this->assertEquals('PutObject', $this->handler->getLastCommand()->getName());
        $this->assertEquals('test-bucket', $this->handler->getLastCommand()['Bucket']);
        $this->assertEquals('ab/label.jpeg', $this->handler->getLastCommand()['Key']);
        $this->assertEquals('public-read', $this->handler->getLastRequest()?->getHeaderLine('x-amz-acl'));
    }

    public function testUploadingPublicFile(): void
    {
        $this->handler->append(new Result());

        $this->createClient()->uploadPublic(self::PATH, 'label.jpeg', 'image/jpeg');

        $this->assertEquals('public-read', $this->handler->getLastRequest()?->getHeaderLine('x-amz-acl'));
    }

    public function testUploadingPrivateFile(): void
    {
        $this->handler->append(new Result());

        $this->createClient()->uploadPrivate(self::PATH, 'label.jpeg', 'image/jpeg');

        $this->assertEquals('private', $this->handler->getLastRequest()?->getHeaderLine('x-amz-acl'));
    }

    #[DataProvider('providerMimeTypeAndContentType')]
    public function testUploadingFileSetsContentType(
        ?string $mimeType,
        string $contentType,
    ): void {
        $this->handler->append(new Result());

        $this->createClient()->upload(self::PATH, 'label.jpeg', $mimeType);

        $this->assertEquals($contentType, $this->handler->getLastRequest()?->getHeaderLine('Content-Type'));
    }

    /**
     * @return list<array{?string, non-empty-string}>
     */
    public static function providerMimeTypeAndContentType(): array
    {
        $provider = [
            [null, 'image/jpeg'],
            ['', 'image/jpeg'],
            ['image/webp', 'image/webp'],
            [' IMAGE/WEBP ', 'image/webp'],
        ];

        return $provider;
    }

    public function testUploadingFileWithCustomUrl(): void
    {
        $this->handler->append(new Result());

        $response = $this->createClient('https://custom-url.example/')->upload(self::PATH, 'label.jpeg');

        $this->assertEquals('https://custom-url.example/label.jpeg', $response->getUrl());
    }

    public function testUploadingFileWrapsExceptions(): void
    {
        $this->handler->append(new \Exception('Failed!'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('to "label.jpeg" failed.');

        $this->createClient()->upload(self::PATH, 'label.jpeg');
    }

    #[DataProvider('providerKeyAndExtension')]
    public function testDownloadingFile(
        string $key,
        string $extension,
    ): void {
        $this->handler->append(new Result([
            'Body' => Utils::streamFor('contents'),
        ]));

        $path = $this->download($key);

        $this->assertStringEqualsFile($path, 'contents');
        $this->assertEquals($extension, pathinfo($path, PATHINFO_EXTENSION));
        $this->assertEquals($key, $this->handler->getLastCommand()['Key']);
    }

    /**
     * @return list<array{non-empty-string, string}>
     */
    public static function providerKeyAndExtension(): array
    {
        $provider = [
            ['label', ''],
            ['label.jpeg', 'jpeg'],
            ['ab/label.JPEG', 'jpeg'],
        ];

        return $provider;
    }

    public function testDownloadingFileToLocalDirectory(): void
    {
        $this->handler->append(new Result([
            'Body' => Utils::streamFor('contents'),
        ]));

        $directory = dirname(__DIR__, 3).'/var';

        $this->assertEquals($directory, dirname($this->download('label.jpeg', $directory)));
    }

    #[DataProvider('providerInvalidDirectory')]
    public function testDownloadingFileToInvalidDirectoryUsesSystemTempDirectory(?string $directory): void
    {
        $this->handler->append(new Result([
            'Body' => Utils::streamFor('contents'),
        ]));

        $this->assertEquals(realpath(sys_get_temp_dir()), realpath(dirname($this->download('label.jpeg', $directory))));
    }

    /**
     * @return list<array{?string}>
     */
    public static function providerInvalidDirectory(): array
    {
        return [
            [null],
            [''],
            [__FILE__],
            [__DIR__.'/missing'],
        ];
    }

    public function testDownloadingFileRequiresStream(): void
    {
        $this->handler->append(new Result());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('failed to stream the contents');

        $this->createClient()->download('label.jpeg');
    }

    public function testDownloadingFileWrapsExceptions(): void
    {
        $this->handler->append(new \Exception('Failed!'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Downloading the file "label.jpeg" failed.');

        $this->createClient()->download('label.jpeg');
    }

    public function testDeletingFile(): void
    {
        $this->handler->append(new Result());

        $this->assertEquals('ab/label.jpeg', $this->createClient()->delete('/ab/label.jpeg')->getKey());
        $this->assertEquals('DeleteObject', $this->handler->getLastCommand()->getName());
        $this->assertEquals('ab/label.jpeg', $this->handler->getLastCommand()['Key']);
    }

    public function testDeletingFileWrapsExceptions(): void
    {
        $this->handler->append(new \Exception('Failed!'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Deleting the file "label.jpeg" failed.');

        $this->createClient()->delete('label.jpeg');
    }

    private function createClient(?string $customUrl = null): FileClient
    {
        $s3Client = new S3Client([
            'region' => 'us-east-1',
            'credentials' => [
                'key' => 'key',
                'secret' => 'secret',
            ],
            'handler' => $this->handler,
        ]);

        return new FileClient($s3Client, 'test-bucket', $customUrl);
    }

    private function download(
        string $key,
        ?string $directory = null,
    ): string {
        return $this->paths[] = $this->createClient()->download($key, $directory)->getPath();
    }
}
