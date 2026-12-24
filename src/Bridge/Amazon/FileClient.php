<?php

namespace OneToMany\StorageBundle\Bridge\Amazon;

use OneToMany\StorageBundle\Bridge\AbstractFileClient;
use OneToMany\StorageBundle\Exception\RuntimeException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\SignUrlResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Mime\MimeTypes;

use function is_dir;
use function is_writable;
use function sprintf;
use function strtolower;
use function sys_get_temp_dir;
use function trim;

final readonly class FileClient extends AbstractFileClient
{
    private const string PREFIX = '__onetomany__storage_';

    public function __construct(
        private S3Client $s3Client,
        string $bucket,
        ?string $customUrl = null,
        int $signedUrlLifetime = 3600,
    ) {
        parent::__construct($bucket, $customUrl, $signedUrlLifetime);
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
        $key = $this->validateKey($remoteKey);
        $path = $this->validatePath($localPath);

        if ('' === $mimeType = strtolower(trim((string) $mimeType))) {
            $mimeType = MimeTypes::getDefault()->getMimeTypes(Path::getExtension($path))[0] ?? 'application/octet-stream';
        }

        try {
            $this->s3Client->putObject($this->bucket, $key, $path, $mimeType, $isPublic ? 'public-read' : 'private');
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Uploading the file "%s" to "%s" failed.', $path, $key), previous: $e);
        }

        return new UploadResponse($this->generateUrl($this->s3Client->getObjectUrl($this->bucket, $key), $key));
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

        $directory = trim((string) $localDirectory);

        if (!is_dir($directory) || !is_writable($directory)) {
            $directory = sys_get_temp_dir();
        }

        $filesystem = new Filesystem();

        if ('' !== $extension = Path::getExtension($key, true)) {
            $extension = sprintf('.%s', $extension);
        }

        try {
            /** @var non-empty-string $path */
            $path = $filesystem->tempnam($directory, self::PREFIX, $extension);
        } catch (FilesystemExceptionInterface $e) {
            throw new RuntimeException(sprintf('Downloading the file "%s" failed because a temporary file could not be created.', $key), previous: $e);
        }

        try {
            $this->s3Client->getObject($this->bucket, $key, $path);
        } catch (\Exception $e) {
            $filesystem->remove($path);

            throw new RuntimeException(sprintf('Downloading the file "%s" failed.', $key), previous: $e);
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
            $this->s3Client->deleteObject($this->bucket, $key);
        } catch (\Exception $e) {
            throw new RuntimeException(sprintf('Deleting the file "%s" failed.', $key), previous: $e);
        }

        return new DeleteResponse($key);
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function signUrl(
        string $remoteKey,
        ?int $lifetime = null,
    ): SignUrlResponse {
        $key = $this->validateKey($remoteKey);
        $lifetime = $this->validateLifetime($lifetime);

        return new SignUrlResponse($this->s3Client->getSignedObjectUrl($this->bucket, $key, $lifetime));
    }
}
