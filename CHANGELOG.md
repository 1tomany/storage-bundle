# Changelog

## 5.0.0

This release replaces the AWS SDK with a client built on the Symfony HttpClient component.

- Remove the `aws/aws-sdk-php-symfony` package and the `onetomany_storage.amazon_client.s3_client` option. Move the options from the `aws` section to the `onetomany_storage.amazon_client` section:

    ```yaml
    # Before
    aws:
        version: latest
        region: us-east-1
        credentials:
            key: '%env(AWS_KEY)%'
            secret: '%env(AWS_SECRET)%'

    # After
    onetomany_storage:
        amazon_client:
            version: latest
            region: us-east-1
            credentials:
                key: '%env(AWS_KEY)%'
                secret: '%env(AWS_SECRET)%'
    ```

    Only the `version`, `region`, `endpoint`, `use_path_style_endpoint`, `credentials`, `retries`, `http.connect_timeout`, and `http.timeout` options are supported.

- **Require the credentials to be configured.** The AWS SDK also found them in the environment, a shared credentials file, or from an IAM role.
- Add the `signUrl()` method to `OneToMany\StorageBundle\Contract\Client\FileClientInterface` to create temporary URLs for private files. Classes that implement the interface must add this method.
- Add the `onetomany_storage.signed_url_lifetime` option, which can also be set for each client
- Guess the MIME type from the contents of the local file instead of the extension when it's empty. Text formats without a distinct signature, like CSS, are now uploaded as `text/plain` unless the MIME type is provided.
- Stream downloaded files to the disk instead of reading them into memory
- Remove `OneToMany\StorageBundle\DependencyInjection\Compiler\AmazonFileClientPass`

## 4.0.0

This release replaces the action, request, and response classes with a single storage client. It is not backward compatible with 3.x.

- Add `OneToMany\StorageBundle\Contract\StorageClientInterface` with a `$files` property to upload, download, and delete files:

    ```php
    <?php

    $this->storageClient->files->upload($localPath, $remoteKey, $mimeType, $isPublic);
    $this->storageClient->files->uploadPublic($localPath, $remoteKey, $mimeType);
    $this->storageClient->files->uploadPrivate($localPath, $remoteKey, $mimeType);
    $this->storageClient->files->download($remoteKey, $localDirectory);
    $this->storageClient->files->delete($remoteKey);
    ```

    **The argument order is different.** `UploadRequest` accepted the path, format, and key. The `upload()` methods accept the path, **key, and MIME type**.

- Remove the `DeleteActionInterface`, `DownloadActionInterface`, and `UploadActionInterface` interfaces and their implementations
- Remove the `DeleteRequest`, `DownloadRequest`, and `UploadRequest` classes
- Move the `DeleteResponse`, `DownloadResponse`, and `UploadResponse` classes from `OneToMany\StorageBundle\Response` to `OneToMany\StorageBundle\Resource\File`
- Rename the `onetomany_storage.client` option to `onetomany_storage.vendor`:

    ```yaml
    onetomany_storage:
        vendor: 'amazon'
    ```

- Replace `OneToMany\StorageBundle\Contract\Client\ClientInterface` with `OneToMany\StorageBundle\Contract\Client\FileClientInterface`, which no longer has the `getBucket()` and `getCustomUrl()` methods
- Replace the `onetomany.storage.client` tag and its `key` attribute with the `onetomany.storage.file_client` tag and a `vendor` attribute. Services that implement `FileClientInterface` are tagged automatically.
- Replace `ClientFactory` with `OneToMany\StorageBundle\Resource\Registry`, and throw an `InvalidArgumentException` instead of a `CreatingClientFailedServiceNotFoundException` when the vendor does not exist
- Throw an `InvalidArgumentException` when the remote key is empty instead of using the name of the file or `__unknown_key__`
- Strip leading slashes from the remote key when uploading and downloading files. Previously, they were only stripped when deleting files.
- Fix the MIME type being ignored when uploading files to Amazon S3. Previously, it was always guessed from the extension of the local file, which is now only done when the MIME type is empty.
- Fix the names of downloaded files missing the period before the extension
- Fix the container failing to compile without the `aws.s3` service when Amazon isn't the selected vendor. The Amazon client is now only registered when the `onetomany_storage.vendor` option is `amazon` or an environment variable, because the value of an environment variable isn't known when the container is compiled.
