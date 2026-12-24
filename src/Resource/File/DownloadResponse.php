<?php

namespace OneToMany\StorageBundle\Resource\File;

final readonly class DownloadResponse
{
    /**
     * @param non-empty-string $path
     */
    public function __construct(
        public string $path,
    ) {
    }

    /**
     * @return non-empty-string
     */
    public function getPath(): string
    {
        return $this->path;
    }
}
