<?php

namespace OneToMany\StorageBundle\Bridge\Amazon;

use Aws\S3\S3ClientInterface;
use OneToMany\StorageBundle\Bridge\AbstractFileClient;
use OneToMany\StorageBundle\Exception\RuntimeException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use function is_dir;
use function is_string;
use function is_writable;
use function sprintf;
use function strtolower;
use function sys_get_temp_dir;
use function trim;

final readonly class FileClient extends AbstractFileClient
{
    private const string PREFIX = '__onetomany__storage_';

    public function __construct(
        private S3ClientInterface $s3Client,
        string $bucket,
        ?string $customUrl = null,
    ) {
        parent::__construct($bucket, $customUrl);
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function upload(
        string $localPath,
        string $remoteKey,
        ?string $mimeType = null,
        bool $isPublic = true,
    ): UploadResponse {
        $path = $this->validatePath($localPath);
        $key = $this->validateKey($remoteKey);

        $object = [
            'Bucket' => $this->bucket,
            'Key' => $key,
            'ACL' => $isPublic ? 'public-read' : 'private',
            'SourceFile' => $path,
        ];

        // The AWS SDK guesses the type from the file extension without this
        if ('' !== $mimeType = strtolower(trim((string) $mimeType))) {
            $object['ContentType'] = $mimeType;
        }

        try {
            $url = $this->s3Client->putObject($object)->get('ObjectURL');
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Uploading the file "%s" to "%s" failed.', $path, $key), previous: $e);
        }

        if (!is_string($url) || '' === $url) {
            throw new RuntimeException(sprintf('Uploading the file "%s" to "%s" failed because an invalid URL was returned.', $path, $key));
        }

        return new UploadResponse($this->generateUrl($url, $key));
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function download(
        string $remoteKey,
        ?string $localDirectory = null,
    ): DownloadResponse {
        $key = $this->validateKey($remoteKey);

        try {
            $body = $this->s3Client->getObject(['Bucket' => $this->bucket, 'Key' => $key])->get('Body');
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Downloading the file "%s" failed.', $key), previous: $e);
        }

        if (!$body instanceof StreamInterface) {
            throw new RuntimeException(sprintf('Downloading the file "%s" failed because the remote server failed to stream the contents.', $key));
        }

        $directory = trim((string) $localDirectory);

        if (!is_dir($directory) || !is_writable($directory)) {
            $directory = sys_get_temp_dir();
        }

        $filesystem = new Filesystem();
        $extension = Path::getExtension($key, true);

        try {
            /** @var non-empty-string $path */
            $path = $filesystem->tempnam($directory, self::PREFIX, '' !== $extension ? ".{$extension}" : '');
        } catch (FilesystemExceptionInterface $e) {
            throw new RuntimeException(sprintf('Downloading the file "%s" failed because a temporary file could not be created.', $key), previous: $e);
        }

        try {
            $filesystem->dumpFile($path, $body->getContents());
        } catch (\Exception $e) {
            $filesystem->remove($path);

            throw new RuntimeException(sprintf('Downloading the file "%s" failed because the file contents could not be written to "%s".', $key, $path), previous: $e);
        }

        return new DownloadResponse($path);
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function delete(string $remoteKey): DeleteResponse
    {
        $key = $this->validateKey($remoteKey);

        try {
            $this->s3Client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Deleting the file "%s" failed.', $key), previous: $e);
        }

        return new DeleteResponse($key);
    }
}
