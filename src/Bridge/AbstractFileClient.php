<?php

namespace OneToMany\StorageBundle\Bridge;

use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Resource\File\UploadResponse;

use function is_file;
use function is_readable;
use function ltrim;
use function rtrim;
use function sprintf;
use function trim;

abstract readonly class AbstractFileClient implements FileClientInterface
{
    protected const int MAX_LIFETIME = 604800;

    public function __construct(
        protected string $bucket,
        protected ?string $customUrl = null,
        protected int $signedUrlLifetime = 3600,
    ) {
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function uploadPublic(
        string $localPath,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse {
        return $this->upload($localPath, $remoteKey, $mimeType, true);
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function uploadPrivate(
        string $localPath,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse {
        return $this->upload($localPath, $remoteKey, $mimeType, false);
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the path is empty
     * @throws InvalidArgumentException when the path is not a readable file
     */
    protected function validatePath(string $path): string
    {
        if ('' === $path = trim($path)) {
            throw new InvalidArgumentException('The path cannot be empty.');
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The file "%s" is not readable.', $path));
        }

        return $path;
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the key is empty
     */
    protected function validateKey(string $key): string
    {
        if ('' === $key = ltrim(trim($key), '/')) {
            throw new InvalidArgumentException('The key cannot be empty.');
        }

        return $key;
    }

    /**
     * @return int<1, self::MAX_LIFETIME>
     *
     * @throws InvalidArgumentException when the lifetime is less than one second or greater than seven days
     */
    protected function validateLifetime(?int $lifetime): int
    {
        $lifetime ??= $this->signedUrlLifetime;

        if ($lifetime < 1 || $lifetime > self::MAX_LIFETIME) {
            throw new InvalidArgumentException(sprintf('The lifetime must be between 1 and %d seconds, %d provided.', self::MAX_LIFETIME, $lifetime));
        }

        return $lifetime;
    }

    /**
     * @param non-empty-string $url
     * @param non-empty-string $key
     *
     * @return non-empty-string
     */
    protected function generateUrl(string $url, string $key): string
    {
        $customUrl = rtrim(trim((string) $this->customUrl), '/');

        return '' !== $customUrl ? "{$customUrl}/{$key}" : $url;
    }
}
