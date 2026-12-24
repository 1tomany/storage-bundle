<?php

namespace OneToMany\StorageBundle\Contract\Client;

use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Exception\RuntimeException;
use OneToMany\StorageBundle\Resource\File\DeleteResponse;
use OneToMany\StorageBundle\Resource\File\DownloadResponse;
use OneToMany\StorageBundle\Resource\File\SignUrlResponse;
use OneToMany\StorageBundle\Resource\File\UploadResponse;

interface FileClientInterface
{
    /**
     * @throws InvalidArgumentException when the local path is not a readable file
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function upload(string $localPath, string $remoteKey, ?string $mimeType = null, bool $isPublic = true): UploadResponse;

    /**
     * @throws InvalidArgumentException when the local path is not a readable file
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function uploadPublic(string $localPath, string $remoteKey, ?string $mimeType = null): UploadResponse;

    /**
     * @throws InvalidArgumentException when the local path is not a readable file
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function uploadPrivate(string $localPath, string $remoteKey, ?string $mimeType = null): UploadResponse;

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

    /**
     * Creates a temporary URL to download a private file. The URL is created
     * without verifying the file exists, and never uses the custom URL because
     * the signature is only valid for the host of the storage service.
     *
     * @param ?int $lifetime the number of seconds the URL is valid, or null to use the default
     *
     * @throws InvalidArgumentException when the remote key is empty
     * @throws InvalidArgumentException when the lifetime is less than one second or greater than seven days
     */
    public function signUrl(string $remoteKey, ?int $lifetime = null): SignUrlResponse;
}
