<?php

namespace OneToMany\StorageBundle\Contract;

use OneToMany\StorageBundle\Contract\Client\FileClientInterface;

interface StorageClientInterface
{
    /**
     * @var non-empty-lowercase-string
     */
    public string $vendor { get; }

    public FileClientInterface $files { get; }
}
