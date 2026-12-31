<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files\Tests\Unit;

use CFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Proand\Bitrix\Files\LocalFileSaver;
use Proand\Bitrix\Files\Tests\Fixtures\FileApi;
use Proand\Bitrix\Files\Tests\Fixtures\RecordingLogger;
use LogicException;
use RuntimeException;

final class LocalFileSaverTest extends TestCase
{
    private string $path;

    #[\Override]
    protected function setUp(): void
    {
        $path = tempnam(directory: sys_get_temp_dir(), prefix: 'catalog-');
        if ($path === false) {
            throw new RuntimeException(message: 'Could not create fixture.');
        }

        $this->path = $path . '.txt';
        rename(from: $path, to: $this->path);
        $path = $this->path;
        file_put_contents(filename: $path, data: 'test attachment');
        FileApi::$prepared = ['name' => 'attachment.txt', 'tmp_name' => $path, 'size' => 15, 'type' => 'text/plain'];
        FileApi::$saved = 42;
        FileApi::$prepareCalls = [];
        FileApi::$saveCalls = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (isset($this->path)) {
            unlink(filename: $this->path);
        }
    }

    public function testImportsWithCanonicalPathAndTechnicalLog(): void
    {
        $this->installFileApi();
        $logger = new RecordingLogger();
        $saver = new LocalFileSaver(logger: $logger);

        $this->assertSame(expected: 42, actual: $saver->saveFromPath(
            absolutePath: dirname(path: $this->path) . '/./' . basename(path: $this->path),
            subdir: 'iblock/materials',
            moduleId: 'iblock',
        ));
        $this->assertSame(expected: [['path' => $this->path, 'skipInternal' => true]], actual: FileApi::$prepareCalls);
        $this->assertSame(expected: [[
            'file' => [
                'name' => 'attachment.txt',
                'tmp_name' => $this->path,
                'size' => 15,
                'type' => 'text/plain',
                'MODULE_ID' => 'iblock',
            ],
            'subdir' => 'iblock/materials',
            'random' => true,
        ]], actual: FileApi::$saveCalls);
        $this->assertSame(expected: [
            ['level' => 'debug', 'message' => 'bitrix-files.import', 'context' => ['stage' => 'validate', 'outcome' => 'started']],
            ['level' => 'info', 'message' => 'bitrix-files.import', 'context' => ['stage' => 'save', 'outcome' => 'saved']],
        ], actual: $logger->records);
    }

    #[DataProvider(methodName: 'invalidPaths')]
    public function testRejectsInvalidSourceBeforeCallingBitrix(string $path): void
    {
        $this->installFileApi();
        $logger = new RecordingLogger();

        $this->expectException(exception: RuntimeException::class);
        $this->expectExceptionMessage(message: 'Expected');

        try {
            (new LocalFileSaver(logger: $logger))->saveFromPath(absolutePath: $path, subdir: 'iblock', moduleId: 'iblock');
        } finally {
            $this->assertSame(expected: [], actual: FileApi::$prepareCalls);
            $this->assertSame(expected: 'warning', actual: $logger->records[1]['level']);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPaths(): iterable
    {
        yield 'relative' => ['attachment.txt'];
        yield 'URL' => ['https://shop.example/attachment.txt'];
        yield 'stream wrapper' => ['file:///tmp/attachment.txt'];
        yield 'NUL' => ["/tmp/attachment\0.txt"];
        yield 'backslash' => ['/tmp/attachment\\.txt'];
        yield 'directory' => [sys_get_temp_dir()];
        yield 'missing' => ['/missing-test-file.txt'];
    }

    #[DataProvider(methodName: 'invalidDestinations')]
    public function testRejectsInvalidDestinationBeforeCallingBitrix(string $subdir, string $moduleId): void
    {
        $this->installFileApi();
        $this->expectException(exception: RuntimeException::class);
        $this->expectExceptionMessage(message: 'relative upload directory');

        try {
            (new LocalFileSaver())->saveFromPath(absolutePath: $this->path, subdir: $subdir, moduleId: $moduleId);
        } finally {
            $this->assertSame(expected: [], actual: FileApi::$prepareCalls);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidDestinations(): iterable
    {
        yield 'long directory' => [str_repeat(string: 'a', times: 252), 'iblock'];
        yield 'long module' => ['iblock', str_repeat(string: 'a', times: 51)];
        yield 'traversal' => ['iblock/../private', 'iblock'];
        yield 'absolute' => ['/iblock', 'iblock'];
        yield 'encoded separators' => ['iblock%2Fprivate', 'iblock'];
        yield 'empty module' => ['iblock', ''];
        yield 'invalid module' => ['iblock', 'catalog/module'];
    }

    /** @param array<string, mixed>|false|null $prepared */
    #[DataProvider(methodName: 'invalidPreparedFiles')]
    public function testRejectsMalformedFileArray(array|false|null $prepared): void
    {
        $this->installFileApi();
        FileApi::$prepared = is_array(value: $prepared) ? $prepared + ['tmp_name' => $this->path] : $prepared;

        $this->expectException(exception: RuntimeException::class);
        $this->expectExceptionMessage(message: 'did not prepare');

        try {
            (new LocalFileSaver())->saveFromPath(absolutePath: $this->path, subdir: 'iblock', moduleId: 'iblock');
        } finally {
            $this->assertSame(expected: [], actual: FileApi::$saveCalls);
        }
    }

    /** @return iterable<string, array{array<string, mixed>|false|null}> */
    public static function invalidPreparedFiles(): iterable
    {
        yield 'null' => [null];
        yield 'false' => [false];
        yield 'empty file' => [['name' => 'file.txt', 'size' => 0]];
        yield 'empty name' => [['name' => '', 'size' => 1]];
        yield 'switched source' => [['name' => 'file.txt', 'size' => 1, 'tmp_name' => '/tmp/different.txt']];
        yield 'upload error' => [['name' => 'file.txt', 'size' => 1, 'error' => UPLOAD_ERR_PARTIAL]];
    }

    #[DataProvider(methodName: 'invalidSavedIds')]
    public function testRejectsFailedSave(mixed $savedId): void
    {
        $this->installFileApi();
        FileApi::$saved = $savedId;
        $logger = new RecordingLogger();

        $this->expectException(exception: RuntimeException::class);
        $this->expectExceptionMessage(message: 'did not return a valid');

        try {
            (new LocalFileSaver(logger: $logger))->saveFromPath(absolutePath: $this->path, subdir: 'iblock', moduleId: 'iblock');
        } finally {
            $this->assertSame(expected: [
                'level' => 'error',
                'message' => 'bitrix-files.import',
                'context' => ['stage' => 'save', 'outcome' => 'rejected'],
            ], actual: $logger->records[1]);
        }
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidSavedIds(): iterable
    {
        yield 'false' => [false];
        yield 'true' => [true];
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'float' => [1.1];
        yield 'malformed' => ['42missing'];
        yield 'overflow' => [PHP_INT_MAX . '0'];
    }

    public function testUsesNumericIdDespiteLoggerFailure(): void
    {
        $this->installFileApi();
        FileApi::$saved = '42';

        $this->assertSame(expected: 42, actual: (new LocalFileSaver(logger: new RecordingLogger(fails: true)))
            ->saveFromPath(absolutePath: $this->path, subdir: 'iblock', moduleId: 'catalog.import'));
    }

    #[DataProvider(methodName: 'failureStages')]
    public function testWrapsBitrixExceptionWithoutLoggingItsMessage(string $stage): void
    {
        $this->installFileApi();
        $cause = new LogicException(message: $this->path);
        if ($stage === 'prepare') {
            FileApi::$prepared = $cause;
        } else {
            FileApi::$saved = $cause;
        }
        $logger = new RecordingLogger();

        try {
            (new LocalFileSaver(logger: $logger))->saveFromPath(absolutePath: $this->path, subdir: 'iblock', moduleId: 'iblock');
            self::fail(message: 'Expected a Bitrix import exception.');
        } catch (RuntimeException $exception) {
            $this->assertSame(expected: $cause, actual: $exception->getPrevious());
            $this->assertStringNotContainsString(needle: $this->path, haystack: $exception->getMessage());
            $this->assertSame(
                expected: ['level' => 'error', 'message' => 'bitrix-files.import', 'context' => ['stage' => $stage, 'outcome' => 'exception']],
                actual: $logger->records[1],
            );
        }
    }

    /** @return iterable<array{string}> */
    public static function failureStages(): iterable
    {
        yield ['prepare'];
        yield ['save'];
    }

    #[RunInSeparateProcess]
    public function testRequiresInitializedBitrix(): void
    {
        $this->expectException(exception: LogicException::class);
        $this->expectExceptionMessage(message: 'Initialize the Bitrix runtime');

        (new LocalFileSaver())->saveFromPath(absolutePath: $this->path, subdir: 'iblock', moduleId: 'iblock');
    }

    private function installFileApi(): void
    {
        if (!class_exists(class: CFile::class, autoload: false)) {
            class_alias(class: FileApi::class, alias: CFile::class);
        }
    }
}
