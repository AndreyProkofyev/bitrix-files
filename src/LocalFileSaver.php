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

    private LocalFilePreparer $preparer;

    public function __construct(?LoggerInterface $logger = null, ?LocalFilePreparer $preparer = null)
    {
        $this->logger = $logger ?? new NullLogger();
        $this->preparer = $preparer ?? new LocalFilePreparer();
    }

    /** @return positive-int */
    public function saveFromPath(string $absolutePath, string $subdir, string $moduleId): int
    {
        $this->log(level: LogLevel::DEBUG, stage: 'validate', outcome: 'started');

        if (strlen(string: $subdir) > 251 || strlen(string: $moduleId) > 50
            || !preg_match(pattern: '~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', subject: $subdir)
            || !preg_match(pattern: '/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', subject: $moduleId)
        ) {
            $this->log(level: LogLevel::WARNING, stage: 'validate', outcome: 'invalid_destination');
            throw new RuntimeException(message: 'Expected a relative upload directory and a valid module ID.');
        }

        try {
            $file = $this->preparer->fromPath(absolutePath: $absolutePath);
        } catch (InvalidSource $exception) {
            $this->log(level: LogLevel::WARNING, stage: 'validate', outcome: 'invalid_path');
            throw $exception;
        } catch (LogicException $exception) {
            $this->log(level: LogLevel::ERROR, stage: 'prepare', outcome: 'missing_runtime');
            throw $exception;
        } catch (RuntimeException $exception) {
            $outcome = $exception->getPrevious() instanceof Throwable ? 'exception' : 'rejected';
            $this->log(level: LogLevel::ERROR, stage: 'prepare', outcome: $outcome);
            throw $exception;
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
