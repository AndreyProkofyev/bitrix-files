<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files;

use CFile;
use LogicException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use RuntimeException;
use Throwable;

final readonly class LocalFileSaver
{
    private LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    /** @return positive-int */
    public function saveFromPath(string $absolutePath, string $subdir, string $moduleId): int
    {
        $this->log(level: LogLevel::DEBUG, stage: 'validate', outcome: 'started');

        if (!preg_match(pattern: '~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', subject: $subdir)
            || !preg_match(pattern: '/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', subject: $moduleId)
        ) {
            $this->log(level: LogLevel::WARNING, stage: 'validate', outcome: 'invalid_destination');
            throw new RuntimeException(message: 'Expected a relative upload directory and a valid module ID.');
        }

        $path = $this->resolveSource(absolutePath: $absolutePath);

        if (!class_exists(class: CFile::class)) {
            $this->log(level: LogLevel::ERROR, stage: 'prepare', outcome: 'missing_runtime');
            throw new LogicException(message: 'Initialize the Bitrix runtime before importing a file.');
        }

        try {
            $file = CFile::MakeFileArray(path: $path, skipInternal: true);
        } catch (Throwable $exception) {
            $this->log(level: LogLevel::ERROR, stage: 'prepare', outcome: 'exception');
            throw new RuntimeException(message: 'Bitrix could not prepare the local file.', previous: $exception);
        }

        if (!is_array(value: $file) || ($file['tmp_name'] ?? null) !== $path
            || !is_string(value: $file['name'] ?? null) || $file['name'] === ''
            || !is_int(value: $file['size'] ?? null) || $file['size'] <= 0
            || ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK
        ) {
            $this->log(level: LogLevel::ERROR, stage: 'prepare', outcome: 'rejected');
            throw new RuntimeException(message: 'Bitrix did not prepare a non-empty local file.');
        }

        $file['MODULE_ID'] = $moduleId;

        try {
            $id = CFile::SaveFile(arFile: $file, strSavePath: $subdir, forceRandom: true);
        } catch (Throwable $exception) {
            $this->log(level: LogLevel::ERROR, stage: 'save', outcome: 'exception');
            throw new RuntimeException(message: 'Bitrix could not save the local file.', previous: $exception);
        }

        $fileId = match (true) {
            is_int(value: $id) => $id,
            is_string(value: $id) && (string) (int) $id === $id => (int) $id,
            default => 0,
        };
        if ($fileId < 1) {
            $this->log(level: LogLevel::ERROR, stage: 'save', outcome: 'rejected');
            throw new RuntimeException(message: 'Bitrix did not return a valid saved file ID.');
        }

        $this->log(level: LogLevel::INFO, stage: 'save', outcome: 'saved');

        return $fileId;
    }

    private function resolveSource(string $absolutePath): string
    {
        if (!str_starts_with(haystack: $absolutePath, needle: '/')
            || str_contains(haystack: $absolutePath, needle: "\0")
            || str_contains(haystack: $absolutePath, needle: '\\')
        ) {
            $this->log(level: LogLevel::WARNING, stage: 'validate', outcome: 'invalid_path');
            throw new RuntimeException(message: 'Expected an absolute local file path.');
        }

        clearstatcache(clear_realpath_cache: true);
        $path = realpath(path: $absolutePath);
        if ($path === false || str_contains(haystack: $path, needle: '\\')
            || !is_file(filename: $path) || !is_readable(filename: $path)
        ) {
            $this->log(level: LogLevel::WARNING, stage: 'validate', outcome: 'unreadable_source');
            throw new RuntimeException(message: 'Expected a readable local file.');
        }

        return $path;
    }

    private function log(string $level, string $stage, string $outcome): void
    {
        try {
            # PSR-3 implementations may rename their arguments.
            $this->logger->log($level, 'bitrix-files.import', ['stage' => $stage, 'outcome' => $outcome]);
        } catch (Throwable) {
            # A logger failure cannot alter the result of an import.
        }
    }
}
