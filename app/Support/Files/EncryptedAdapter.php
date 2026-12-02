<?php

namespace App\Support\Files;

use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\MimeTypeDetection\FinfoMimeTypeDetector;

/**
 * The private file store, encrypted at rest: everything written is sealed (FileCipher) and everything read is opened,
 * so the files on the server's disk (and in its backups) cannot be read without the key. Older unencrypted files are
 * read as they are until php artisan books:encrypt-files seals them.
 */
class EncryptedAdapter implements FilesystemAdapter
{
    public function __construct(private LocalFilesystemAdapter $inner) {}

    public function fileExists(string $path): bool { return $this->inner->fileExists($path); }

    public function directoryExists(string $path): bool { return $this->inner->directoryExists($path); }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->inner->write($path, FileCipher::seal($contents), $config);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        return FileCipher::open($this->inner->read($path));
    }

    public function readStream(string $path)
    {
        $s = fopen('php://temp', 'w+b');
        fwrite($s, $this->read($path));
        rewind($s);

        return $s;
    }

    public function delete(string $path): void { $this->inner->delete($path); }

    public function deleteDirectory(string $path): void { $this->inner->deleteDirectory($path); }

    public function createDirectory(string $path, Config $config): void { $this->inner->createDirectory($path, $config); }

    public function setVisibility(string $path, string $visibility): void { $this->inner->setVisibility($path, $visibility); }

    public function visibility(string $path): FileAttributes { return $this->inner->visibility($path); }

    public function mimeType(string $path): FileAttributes
    {
        $type = (new FinfoMimeTypeDetector)->detectMimeType($path, $this->read($path)) ?? 'application/octet-stream';

        return new FileAttributes($path, null, null, null, $type);
    }

    public function lastModified(string $path): FileAttributes { return $this->inner->lastModified($path); }

    public function fileSize(string $path): FileAttributes
    {
        return new FileAttributes($path, strlen($this->read($path)));
    }

    public function listContents(string $path, bool $deep): iterable { return $this->inner->listContents($path, $deep); }

    public function move(string $source, string $destination, Config $config): void { $this->inner->move($source, $destination, $config); }

    public function copy(string $source, string $destination, Config $config): void { $this->inner->copy($source, $destination, $config); }
}
