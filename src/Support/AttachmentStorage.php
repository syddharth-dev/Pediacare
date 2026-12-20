<?php

declare(strict_types=1);

namespace Pediacare\Support;

use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * Spec 002 §4.3 / plan §4.2: attachment files live outside public/ under random names without extensions.
 */
class AttachmentStorage
{
    private readonly Closure $move;

    /** @param (Closure(string, string): bool)|null $move defaults to move_uploaded_file */
    public function __construct(private readonly string $directory, ?Closure $move = null)
    {
        $this->move = $move ?? static fn (string $from, string $to): bool => move_uploaded_file($from, $to);
    }

    /** Moves an uploaded file into storage and returns its new random name. */
    public function store(string $uploadedPath): string
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Attachment storage is not available.');
        }
        $name = bin2hex(random_bytes(32));
        $target = $this->path($name);
        if (!($this->move)($uploadedPath, $target)) {
            throw new RuntimeException('The uploaded file could not be saved.');
        }
        chmod($target, 0600);

        return $name;
    }

    public function read(string $name): string
    {
        $bytes = is_file($this->path($name)) ? file_get_contents($this->path($name)) : false;
        if ($bytes === false) {
            throw new RuntimeException('Attachment file is missing.');
        }

        return $bytes;
    }

    public function delete(string $name): void
    {
        $path = $this->path($name);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function path(string $name): string
    {
        if (preg_match('/\A[0-9a-f]{64}\z/', $name) !== 1) {
            throw new InvalidArgumentException('Attachment name is invalid.');
        }

        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . $name;
    }
}
