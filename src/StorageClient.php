<?php

namespace OneToMany\StorageBundle;

use OneToMany\StorageBundle\Contract\Client\FileClientInterface;
use OneToMany\StorageBundle\Contract\StorageClientInterface;
use OneToMany\StorageBundle\Resource\Registry;

final readonly class StorageClient implements StorageClientInterface
{
    public FileClientInterface $files;

    /**
     * @param non-empty-lowercase-string $vendor
     */
    public function __construct(
        public string $vendor,
        Registry $registry,
    ) {
        $this->files = $registry->get($vendor);
    }
}
