# Storage Bundle for Symfony

This bundle makes it easy to upload files to remote storage services like Amazon S3, Cloudflare R2, Google Cloud Storage, and Azure Blob Storage. Additionally, it provides a mock storage client to easily test your integrations without requiring a network connection.

## Installation

Install the bundle using Composer:

```sh
composer require 1tomany/storage-bundle
```

The AWS SDK is not required. Amazon S3 and S3 compatible providers like Cloudflare R2 are supported with a small client built on the [Symfony HttpClient component](https://symfony.com/doc/current/http_client.html).

Going forward, any mention of Amazon S3 or AWS assumes you're using Amazon S3 itself or a compatible provider.

## Configuration

Below is the complete configuration for this bundle. To customize it for your Symfony application, create a file named `onetomany_storage.yaml` in `config/packages/` and make the necessary changes.

```yaml
onetomany_storage:
    vendor: 'amazon'
    bucket: 'storage-bucket'
    custom_url: ~
    signed_url_lifetime: 3600

    amazon_client:
        bucket: 'amazon-bucket'
        custom_url: 'https://dev.app-cdn.com'
        signed_url_lifetime: 900
        version: latest
        region: us-east-1
        endpoint: ~
        use_path_style_endpoint: false
        credentials:
            key: '%env(AWS_KEY)%'
            secret: '%env(AWS_SECRET)%'
            token: ~
        retries: 3
        http:
            connect_timeout: ~
            timeout: ~

    mock_client:
        bucket: 'mock-bucket'
        custom_url: 'https://mock.app-cdn.com'
        signed_url_lifetime: 900
```

#### `onetomany_storage.vendor`

The storage vendor to use. Possible values are:

- `amazon` Amazon S3 compatible client
- `mock` A mock client for testing (default)

You can also [add your own vendor](#adding-a-vendor).

#### `onetomany_storage.bucket`

The bucket where files will be uploaded.

#### `onetomany_storage.custom_url`

The URL used to reference the uploaded file instead of the canonical URL returned by the storage service. Set this value if you use Amazon CloudFront or a public Cloudflare R2 bucket domain to get a publicly accessible file URL:

```yaml
onetomany_storage:
    custom_url: 'https://files.app-cdn.com'
```

When set, if an object with the key `users/10/files/avatar.png` was uploaded, the following URL would be returned:

```
https://files.app-cdn.com/users/10/files/avatar.png
```

#### `onetomany_storage.signed_url_lifetime`

The default number of seconds a [signed URL](#signing-urls) is valid, from 1 to 604800 (seven days).

### Configuring Amazon S3

The options in the `amazon_client` section have the same names and format as the ones in the `aws` section used by the `aws/aws-sdk-php-symfony` package:

| Option                    | Default     | Description                                                               |
| ------------------------- | ----------- | ------------------------------------------------------------------------- |
| `version`                 | `latest`    | Only exists for compatibility and has no effect                           |
| `region`                  | `us-east-1` | The region of the bucket                                                  |
| `endpoint`                |             | The URL of an S3 compatible provider                                      |
| `use_path_style_endpoint` | `false`     | Add the bucket to the path of the URL instead of the host                 |
| `credentials.key`         |             | The access key ID                                                         |
| `credentials.secret`      |             | The secret access key                                                     |
| `credentials.token`       |             | The session token, only required with temporary credentials               |
| `retries`                 | `3`         | How many times to retry a request that fails because of a temporary error |
| `http.connect_timeout`    |             | The number of seconds to wait to connect                                  |
| `http.timeout`            |             | The number of seconds a request can take, including sending the file      |

The credentials must be configured explicitly. Unlike the AWS SDK, they are not found automatically from a shared credentials file, or an IAM role attached to an EC2 instance, ECS task, or EKS pod.

I highly recommend taking advantage of [Symfony secrets](https://symfony.com/doc/current/configuration/secrets.html) to store encrypted values of the `AWS_KEY` and `AWS_SECRET` environment variables.

Requests are sent with the `http_client` service if your application has one, so any default options you've configured for it, like a proxy, are used. Set `retries` to `0` if it already retries failed requests.

The regions in China have a different domain and require the `endpoint` option, for example, `https://s3.cn-north-1.amazonaws.com.cn`.

### Configuring Cloudflare R2

The Cloudflare R2 service is an Amazon S3 compatible provider. Change the region to `auto` and set the endpoint:

```yaml
onetomany_storage:
    vendor: 'amazon'
    bucket: 'storage-bucket'

    amazon_client:
        region: auto
        endpoint: 'https://<account_id>.r2.cloudflarestorage.com'
        credentials:
            key: '%env(AWS_KEY)%'
            secret: '%env(AWS_SECRET)%'
```

Replace `<account_id>` with the account ID found in the Cloudflare R2 dashboard; it's usually a 32 character hexadecimal string like `45242ae44b7b9f01930a43d617f9f7a8`.

Cloudflare R2 does not support making individual files public or private. Use a public bucket and the `custom_url` option for public files, and a private bucket with [signed URLs](#signing-urls) for private files.

### Configuring other providers

Most self-hosted providers, like MinIO, don't have a subdomain for each bucket and require the `use_path_style_endpoint` option:

```yaml
onetomany_storage:
    amazon_client:
        endpoint: 'http://localhost:9000'
        use_path_style_endpoint: true
```

## Usage

Inject the `OneToMany\StorageBundle\Contract\StorageClientInterface` interface into any service. The Symfony container will create a storage client that uses the vendor defined by the `onetomany_storage.vendor` option.

```php
<?php

namespace App\File\Action\Handler;

use OneToMany\StorageBundle\Contract\StorageClientInterface;

final readonly class UploadFileHandler
{
    public function __construct(
        private StorageClientInterface $storageClient,
    ) {
    }

    public function __invoke(
        string $localPath,
        string $remoteKey,
        string $mimeType,
    ): string {
        return $this->storageClient->files->uploadPublic($localPath, $remoteKey, $mimeType)->getUrl();
    }
}
```

The storage client has two properties:

- `$vendor` The name of the vendor being used
- `$files` The client used to upload, download, delete, and sign the URLs of files

### Uploading files

```php
$response = $this->storageClient->files->upload($localPath, $remoteKey, $mimeType, $isPublic);

// https://files.app-cdn.com/users/10/files/avatar.png
$response->getUrl();
```

The `$mimeType` argument is optional. If it's empty, the Amazon client will guess it from the contents of the local file, or use `application/octet-stream` if that fails. Some text formats, like CSS, CSV, and Markdown, are detected as `text/plain`, so provide the MIME type when it matters.

Files are public unless `$isPublic` is `false`. Use the `uploadPublic()` and `uploadPrivate()` methods to be explicit:

```php
$this->storageClient->files->uploadPublic($localPath, $remoteKey, $mimeType);
$this->storageClient->files->uploadPrivate($localPath, $remoteKey, $mimeType);
```

The URL of a private file is permanent, but can't be accessed without a signature. Store the remote key and [sign the URL](#signing-urls) each time it's needed.

### Signing URLs

Create a temporary URL that gives anyone who has it access to a private file:

```php
// Uses the `signed_url_lifetime` option
$response = $this->storageClient->files->signUrl($remoteKey);

// Valid for five minutes
$response = $this->storageClient->files->signUrl($remoteKey, 300);

// https://storage-bucket.s3.amazonaws.com/users/10/files/avatar.png?X-Amz-Algorithm=...
$response->getUrl();
```

The lifetime can't be longer than seven days. A URL signed with temporary credentials also stops working when the credentials expire.

Signing a URL doesn't make a network request, so it doesn't verify the file exists. The `custom_url` option is not used because the signature is only valid for the host of the storage service.

### Downloading files

```php
$response = $this->storageClient->files->download($remoteKey, $localDirectory);

// /path/to/directory/__onetomany__storage_1a2b3c4d.png
$response->getPath();
```

The file is given a unique name with the same extension as the remote key. The system temporary directory is used if `$localDirectory` is empty, does not exist, or is not writable. You are responsible for deleting the file when you're finished with it.

The mock client does not support downloading files and will throw an exception.

### Deleting files

```php
$response = $this->storageClient->files->delete($remoteKey);

// users/10/files/avatar.png
$response->getKey();
```

### Handling errors

Every exception thrown by the storage client implements the `OneToMany\StorageBundle\Contract\Exception\ExceptionInterface` interface:

- `OneToMany\StorageBundle\Exception\InvalidArgumentException` The local file is not readable, the remote key is empty, the lifetime is invalid, the credentials are missing, or the vendor does not exist
- `OneToMany\StorageBundle\Exception\RuntimeException` The storage service failed to upload, download, or delete the file

## Adding a vendor

Create a class that implements the `OneToMany\StorageBundle\Contract\Client\FileClientInterface` interface and use the `#[AsTaggedItem]` attribute to name the vendor. You can extend the `OneToMany\StorageBundle\Bridge\AbstractFileClient` class to avoid writing the `uploadPublic()` and `uploadPrivate()` methods.

```php
<?php

namespace App\Storage;

use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem('dropbox')]
final readonly class DropboxFileClient implements FileClientInterface
{
    // ...
}
```

Next, set the `onetomany_storage.vendor` option to the name of the vendor:

```yaml
onetomany_storage:
    vendor: 'dropbox'
```

If your service isn't autoconfigured, tag it with `onetomany.storage.file_client` and set the `vendor` attribute to the name of the vendor.

## Upgrading from 4.x

Version 5.0 is not backward compatible with 4.x. See the [changelog](CHANGELOG.md) for the complete list of changes.

## Credits

- [Vic Cherubini](https://github.com/viccherubini), [1:N Labs, LLC](https://1tomany.com)

## License

The MIT License
