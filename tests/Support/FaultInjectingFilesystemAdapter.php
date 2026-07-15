<?php

namespace Tests\Support;

use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;

class FaultInjectingFilesystemAdapter implements FilesystemAdapter
{
    public function __construct(
        private readonly FilesystemAdapter $delegate,
        private ?string $failure = null,
        private string $reason = 'Injected storage failure.'
    ) {}

    public function failOn(?string $failure, string $reason = 'Injected storage failure.'): void
    {
        $this->failure = $failure;
        $this->reason = $reason;
    }

    public function fileExists(string $path): bool
    {
        return $this->delegate->fileExists($path);
    }

    public function directoryExists(string $path): bool
    {
        return $this->delegate->directoryExists($path);
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->throwIf('write', UnableToWriteFile::atLocation($path, $this->reason));
        $this->delegate->write($path, $contents, $config);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->throwIf('write', UnableToWriteFile::atLocation($path, $this->reason));
        $this->delegate->writeStream($path, $contents, $config);
    }

    public function read(string $path): string
    {
        $this->throwIf('read', UnableToReadFile::fromLocation($path, $this->reason));

        return $this->delegate->read($path);
    }

    public function readStream(string $path)
    {
        $this->throwIf('read', UnableToReadFile::fromLocation($path, $this->reason));

        return $this->delegate->readStream($path);
    }

    public function delete(string $path): void
    {
        $this->throwIf('delete', UnableToDeleteFile::atLocation($path, $this->reason));
        $this->delegate->delete($path);
    }

    public function deleteDirectory(string $path): void
    {
        $this->throwIf('delete', UnableToDeleteFile::atLocation($path, $this->reason));
        $this->delegate->deleteDirectory($path);
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->delegate->createDirectory($path, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->delegate->setVisibility($path, $visibility);
    }

    public function visibility(string $path): FileAttributes
    {
        return $this->delegate->visibility($path);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->delegate->mimeType($path);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->delegate->lastModified($path);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->delegate->fileSize($path);
    }

    /** @return iterable<StorageAttributes> */
    public function listContents(string $path, bool $deep): iterable
    {
        return $this->delegate->listContents($path, $deep);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->delegate->move($source, $destination, $config);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->delegate->copy($source, $destination, $config);
    }

    private function throwIf(string $operation, \Throwable $exception): void
    {
        if ($this->failure === $operation) {
            throw $exception;
        }
    }
}
