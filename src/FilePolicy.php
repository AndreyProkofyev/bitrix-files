<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files;

use finfo;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

final readonly class FilePolicy
{
    /** @param list<mixed> $allowedMimeTypes */
    public function __construct(private int $maxBytes, private array $allowedMimeTypes)
    {
        if ($maxBytes < 1 || $allowedMimeTypes === []) {
            throw new InvalidArgumentException(message: 'Expected a positive size limit and a MIME allowlist.');
        }

        foreach ($allowedMimeTypes as $type) {
            if (!is_string(value: $type) || !preg_match(pattern: '~^[a-z0-9][a-z0-9.+_-]*/[a-z0-9][a-z0-9.+_-]*$~D', subject: $type)) {
                throw new InvalidArgumentException(message: 'Expected a lowercase MIME type.');
            }
        }
    }

    /** @internal */
    public function check(string $path, int $size): string
    {
        if ($size > $this->maxBytes) {
            throw new RuntimeException(message: 'File exceeds the configured size limit.');
        }
        if (!class_exists(class: finfo::class)) {
            throw new LogicException(message: 'FilePolicy requires ext-fileinfo.');
        }

        $type = (new finfo(flags: FILEINFO_MIME_TYPE))->file(filename: $path);
        if ($type === false || !in_array(needle: $type, haystack: $this->allowedMimeTypes, strict: true)) {
            throw new RuntimeException(message: 'File content does not match an allowed MIME type.');
        }

        return $type;
    }
}
