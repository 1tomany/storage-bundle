<?php

namespace OneToMany\StorageBundle\Tests\Bridge\Mock;

use OneToMany\StorageBundle\Bridge\Mock\FileClient;
use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('MockTests')]
final class FileClientTest extends TestCase
{
    private const string PATH = __DIR__.'/../../../data/label.jpeg';

    #[DataProvider('providerCustomUrlKeyAndUrl')]
    public function testUploadingFileGeneratesUrl(
        ?string $customUrl,
        string $key,
        string $url,
    ): void {
        $this->assertEquals($url, new FileClient('mock-bucket', $customUrl)->upload(self::PATH, $key)->getUrl());
    }

    /**
     * @return list<array{?string, non-empty-string, non-empty-string}>
     */
    public static function providerCustomUrlKeyAndUrl(): array
    {
        $provider = [
            [null, 'file.jpeg', 'https://mock-storage.service/mock-bucket/file.jpeg'],
            ['', 'file.jpeg', 'https://mock-storage.service/mock-bucket/file.jpeg'],
            [null, 'ab/12/file.jpeg', 'https://mock-storage.service/mock-bucket/ab/12/file.jpeg'],
            [null, '/ab/file.jpeg', 'https://mock-storage.service/mock-bucket/ab/file.jpeg'],
            ['https://custom-url.example', 'file.jpeg', 'https://custom-url.example/file.jpeg'],
            ['https://custom-url.example/', 'file.jpeg', 'https://custom-url.example/file.jpeg'],
            ['https://custom-url.example//', 'file.jpeg', 'https://custom-url.example/file.jpeg'],
            ['https://custom-url.example/', 'ab/12/file.jpeg', 'https://custom-url.example/ab/12/file.jpeg'],
            ['https://custom-url.example/', '/ab/file.jpeg', 'https://custom-url.example/ab/file.jpeg'],
        ];

        return $provider;
    }

    #[DataProvider('providerInvalidPath')]
    public function testUploadingFileRequiresReadableFile(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileClient('mock-bucket')->upload($path, 'label.jpeg');
    }

    /**
     * @return list<array{string}>
     */
    public static function providerInvalidPath(): array
    {
        $provider = [
            [''],
            [' '],
            [__DIR__],
            [__DIR__.'/missing.jpeg'],
        ];

        return $provider;
    }

    #[DataProvider('providerEmptyKey')]
    public function testUploadingFileRequiresNonEmptyKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key cannot be empty.');

        new FileClient('mock-bucket')->upload(self::PATH, $key);
    }

    #[DataProvider('providerEmptyKey')]
    public function testDeletingFileRequiresNonEmptyKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key cannot be empty.');

        new FileClient('mock-bucket')->delete($key);
    }

    /**
     * @return list<array{string}>
     */
    public static function providerEmptyKey(): array
    {
        return [
            [''],
            [' '],
            ['/'],
        ];
    }

    public function testDownloadingFileIsNotImplemented(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Not implemented!');

        new FileClient('mock-bucket')->download('label.jpeg');
    }

    public function testDeletingFile(): void
    {
        $this->assertEquals('label.jpeg', new FileClient('mock-bucket')->delete('/label.jpeg')->getKey());
    }
}
