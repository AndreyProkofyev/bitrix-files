<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files;

use CFile;
use LogicException;
use RuntimeException;
use Throwable;

final readonly class LocalFilePreparer
{
    public function __construct(private ?FilePolicy $policy = null)
    {
    }

    /** @return array{name: string, tmp_name: string, size: positive-int, type: string} */
    public function fromPath(string $absolutePath, ?string $name = null): array
    {
        $path = $this->resolveSource(absolutePath: $absolutePath);
        $size = filesize(filename: $path);
        if ($size === false || $size < 1) {
            throw new InvalidSource(message: 'Expected a non-empty local file.');
        }

        if ($name !== null && !$this->validName(name: $name, path: $path)) {
            throw new InvalidSource(message: 'Expected a file name without a path and with the original extension.');
        }
        $type = $this->policy?->check(path: $path, size: $size);

        if (!class_exists(class: CFile::class)) {
            throw new LogicException(message: 'Initialize the Bitrix runtime before importing a file.');
        }

        try {
            $file = CFile::MakeFileArray(path: $path, skipInternal: true);
        } catch (Throwable $exception) {
            throw new RuntimeException(message: 'Bitrix could not prepare the local file.', previous: $exception);
        }

        if (!is_array(value: $file) || ($file['tmp_name'] ?? null) !== $path
            || ($file['size'] ?? null) !== $size || ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK
            || !is_string(value: $file['name'] ?? null) || !$this->validName(name: $file['name'], path: $path)
            || !is_string(value: $file['type'] ?? null) || trim(string: $file['type']) === ''
        ) {
            throw new RuntimeException(message: 'Bitrix did not prepare a non-empty local file.');
        }

        return ['name' => $name ?? $file['name'], 'tmp_name' => $path, 'size' => $size, 'type' => $type ?? $file['type']];
    }

    private function validName(string $name, string $path): bool
    {
        return $name !== '' && $name === trim(string: $name) && !str_ends_with(haystack: $name, needle: '.')
            && !preg_match(pattern: '~[/\\\\:\x00-\x1f\x7f]~', subject: $name)
            && strcasecmp(
                string1: pathinfo(path: $name, flags: PATHINFO_EXTENSION),
                string2: pathinfo(path: $path, flags: PATHINFO_EXTENSION),
            ) === 0;
    }

    private function resolveSource(string $absolutePath): string
    {
        if (!str_starts_with(haystack: $absolutePath, needle: '/')
            || preg_match(pattern: '~[\\\\\x00-\x1f\x7f]|/\.\.(?:/|$)~', subject: $absolutePath)
        ) {
            throw new InvalidSource(message: 'Expected an absolute local file path without traversal.');
        }

        # Only redundant separators and single dots may disappear during canonicalization.
        $parts = array_filter(
            array: explode(separator: '/', string: $absolutePath),
            callback: static fn (string $part): bool => $part !== '' && $part !== '.',
        );
        clearstatcache(clear_realpath_cache: true);
        $path = realpath(path: $absolutePath);
        if ($path === false || $path !== '/' . implode(separator: '/', array: $parts)
            || !is_file(filename: $path) || !is_readable(filename: $path)
        ) {
            throw new InvalidSource(message: 'Expected a readable local file without symbolic links.');
        }

        return $path;
    }
}
