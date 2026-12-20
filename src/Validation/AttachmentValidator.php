<?php

declare(strict_types=1);

namespace Pediacare\Validation;

use Closure;
use DateTimeImmutable;
use finfo;
use InvalidArgumentException;

/** Spec 002 §7 decision 3: PDF, JPG or PNG, at most 5 MB, type detected from the file contents. */
final class AttachmentValidator
{
    public const MAX_BYTES = 5_242_880;
    public const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private readonly Closure $isUploaded;

    /** @param (Closure(string): bool)|null $isUploaded defaults to is_uploaded_file */
    public function __construct(?Closure $isUploaded = null)
    {
        $this->isUploaded = $isUploaded ?? static fn (string $path): bool => is_uploaded_file($path);
    }

    /** @return array{title: string, document_date: ?string, original_name: string, mime_type: string, size_bytes: int, tmp_name: string} */
    public function validate(array $input, mixed $file, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $title = $input['title'] ?? '';
        if (!is_string($title) || !mb_check_encoding($title, 'UTF-8') || str_contains($title, "\0")) {
            throw new InvalidArgumentException('Enter a valid title.');
        }
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 255) {
            throw new InvalidArgumentException('Enter a title within the 255-character limit.');
        }
        $date = $input['document_date'] ?? '';
        if ($date === '') {
            $date = null;
        } elseif (!is_string($date) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) !== 1
            || ($parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date)) === false
            || $parsed->format('Y-m-d') !== $date || $date < '1000-01-01' || $date > $today->format('Y-m-d')) {
            throw new InvalidArgumentException('Enter a valid document date on or before today.');
        }

        return ['title' => $title, 'document_date' => $date] + $this->file($file);
    }

    private function file(mixed $file): array
    {
        if (!is_array($file) || !is_int($file['error'] ?? null) || is_array($file['name'] ?? null)) {
            throw new InvalidArgumentException('Choose one file to upload.');
        }
        match ($file['error']) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_NO_FILE => throw new InvalidArgumentException('Choose a file to upload.'),
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw new InvalidArgumentException('The file is larger than 5 MB.'),
            default => throw new InvalidArgumentException('The file did not upload completely. Try again.'),
        };
        $path = $file['tmp_name'] ?? null;
        $size = $file['size'] ?? null;
        if (!is_string($path) || !is_int($size) || !($this->isUploaded)($path)) {
            throw new InvalidArgumentException('Choose a file to upload.');
        }
        $actual = filesize($path);
        if ($actual === false || $actual === 0) {
            throw new InvalidArgumentException('The file is empty.');
        }
        if ($actual > self::MAX_BYTES) {
            throw new InvalidArgumentException('The file is larger than 5 MB.');
        }
        // Detect the type from the contents; the browser's type and the file name can be wrong or forged.
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!is_string($mime) || !isset(self::TYPES[$mime])) {
            throw new InvalidArgumentException('Upload a PDF, JPG or PNG file.');
        }

        return ['original_name' => $this->name($file['name'] ?? '', self::TYPES[$mime]), 'mime_type' => $mime,
            'size_bytes' => $actual, 'tmp_name' => $path];
    }

    private function name(mixed $name, string $extension): string
    {
        $name = is_string($name) && mb_check_encoding($name, 'UTF-8') ? basename(str_replace('\\', '/', $name)) : '';
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f"]+/u', '', $name));

        return $name === '' ? 'attachment.' . $extension : mb_substr($name, 0, 255);
    }
}
