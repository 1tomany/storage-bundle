<?php

namespace OneToMany\StorageBundle\Bridge\Mock;

use OneToMany\StorageBundle\Bridge\AbstractFileClient;
use OneToMany\StorageBundle\Exception\RuntimeException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;

use function sprintf;

final readonly class FileClient extends AbstractFileClient
{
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
        $this->validatePath($localPath);

        $key = $this->validateKey($remoteKey);
        $url = sprintf('https://mock-storage.service/%s/%s', $this->bucket, $key);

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
        throw new RuntimeException('Not implemented!');
    }

    /**
     * @see OneToMany\StorageBundle\Contract\Client\FileClientInterface
     */
    #[\Override]
    public function delete(string $remoteKey): DeleteResponse
    {
        return new DeleteResponse($this->validateKey($remoteKey));
    }
}
