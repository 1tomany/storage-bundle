# Storage Bundle for Symfony

This bundle makes it easy to upload files to remote storage services like Amazon S3, Cloudflare R2, Google Cloud Storage, and Azure Blob Storage. Additionally, it provides a mock storage client to easily test your integrations without requiring a network connection.

## Installation

Install the bundle using Composer:

```sh
composer require 1tomany/storage-bundle
```

If you're using Amazon S3 or an S3 compatible provider like Cloudflare R2, you'll also need to install the AWS SDK bundle provided by Amazon:

```
composer require aws/aws-sdk-php-symfony
```

Going forward, any mention of Amazon S3 or AWS assumes you're using Amazon S3 itself or a compatible provider.

## Configuration

Below is the complete configuration for this bundle. To customize it for your Symfony application, create a file named `onetomany_storage.yaml` in `config/packages/` and make the necessary changes.

```yaml
onetomany_storage:
    vendor: 'amazon'
    bucket: 'storage-bucket'
    custom_url: ~

    amazon_client:
        bucket: 'amazon-bucket'
        custom_url: 'https://dev.app-cdn.com'
        s3_client: 's3_client_service_id'

    mock_client:
        bucket: 'mock-bucket'
        custom_url: 'https://mock.app-cdn.com'
```

#### `onetomany_storage.vendor`

The storage vendor to use. Possible values are:

- `amazon` Amazon S3 compatible client
- `mock` A mock client for testing (default)

You can also [add your own vendor](#adding-a-vendor).

The AWS SDK bundle is only required when the vendor is `amazon` or an environment variable, like `'%env(STORAGE_VENDOR)%'`.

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

### Configuring Amazon S3

Installing the `aws/aws-sdk-php-symfony` package will create a file named `config/packages/aws.yaml` and update the `.env` file with following section:

```env
###> aws/aws-sdk-php-symfony ###
AWS_KEY=not-a-real-key
AWS_SECRET=@@not-a-real-secret
###< aws/aws-sdk-php-symfony ###
```

You should add the following environment variable for modern versions of Symfony as well:

```env
AWS_MERGE_CONFIG=true
```

I highly recommend taking advantage of [Symfony secrets](https://symfony.com/doc/current/configuration/secrets.html) to store encrypted values of the `AWS_KEY` and `AWS_SECRET` environment variables and removing them directly from the `.env` file.

### Configuring Cloudflare R2

The Cloudflare R2 service is an Amazon S3 compatible provider, which means you can use the AWS SDK and bundle **as is** with one additional environment variable:

```env
AWS_ENDPOINT="https://<account_id>.r2.cloudflarestorage.com"
```

Replace `<account_id>` with the account ID found in the Cloudflare R2 dashboard; it's usually a 32 character hexadecimal string like `45242ae44b7b9f01930a43d617f9f7a8`.

You'll also have to update the `config/packages/aws.yaml` file to use a different region and this environment variable. Change the `region` key from `us-east-1` to `auto`, and add the `endpoint` key:

```yaml
aws:
    version: latest
    region: auto
    endpoint: '%env(AWS_ENDPOINT)%'
    credentials:
        key: '%env(AWS_KEY)%'
        secret: '%env(AWS_SECRET)%'
```

## Usage

Inject the `OneToMany\StorageBundle\Contract\StorageClientInterface` interface into any service. The Symfony container will create a storage client that uses the vendor defined by the `onetomany_storage.vendor` option.

```php
<?php

namespace App\File\Action\Handler;

use OneToMany\StorageBundle\Contract\StorageClientInterface;

final readonly class UploadFileHandler
{
    public function __construct(private StorageClientInterface $storageClient)
    {
    }

    public function __invoke(string $localPath, string $remoteKey, string $mimeType): string
    {
        return $this->storageClient->files->uploadPublic($localPath, $remoteKey, $mimeType)->getUrl();
    }
}
```

The storage client has two properties:

- `$vendor` The name of the vendor being used
- `$files` The client used to upload, download, and delete files

### Uploading files

```php
$response = $this->storageClient->files->upload($localPath, $remoteKey, $mimeType, $isPublic);

// https://files.app-cdn.com/users/10/files/avatar.png
$response->getUrl();
```

The `$mimeType` argument is optional. If it's empty, the Amazon client will guess it from the extension of the local file.

Files are public unless `$isPublic` is `false`. Use the `uploadPublic()` and `uploadPrivate()` methods to be explicit:

```php
$this->storageClient->files->uploadPublic($localPath, $remoteKey, $mimeType);
$this->storageClient->files->uploadPrivate($localPath, $remoteKey, $mimeType);
```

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

- `OneToMany\StorageBundle\Exception\InvalidArgumentException` The local file is not readable, the remote key is empty, or the vendor does not exist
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

## Upgrading from 3.x

Version 4.0 is not backward compatible with 3.x. See the [changelog](CHANGELOG.md) for the complete list of changes.

## Credits

- [Vic Cherubini](https://github.com/viccherubini), [1:N Labs, LLC](https://1tomany.com)

## License

The MIT License
