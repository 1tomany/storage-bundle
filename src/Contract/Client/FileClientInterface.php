<?php

namespace OneToMany\StorageBundle\Contract\Client;

use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Exception\RuntimeException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;

interface FileClientInterface
{
    /**
     * @throws InvalidArgumentException when the local path is not a readable file
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function upload(
        string $localPath,
        string $remoteKey,
        ?string $mimeType = null,
        bool $isPublic = true,
    ): UploadResponse;

    /**
     * @throws InvalidArgumentException when the local path is not a readable file
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function uploadPublic(
        string $localPath,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse;

    /**
     * @throws InvalidArgumentException when the local path is not a readable file
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function uploadPrivate(
        string $localPath,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse;

    /**
     * The system temporary directory is used when the
     * local directory is empty, missing, or not writable.
     *
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when downloading the file fails
     */
    public function download(
        string $remoteKey,
        ?string $localDirectory = null,
    ): DownloadResponse;

    /**
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when deleting the file fails
     */
    public function delete(string $remoteKey): DeleteResponse;
}
