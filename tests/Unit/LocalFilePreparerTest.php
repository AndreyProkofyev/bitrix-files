<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files\Tests\Unit;

use CFile;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Proand\Bitrix\Files\FilePolicy;
use Proand\Bitrix\Files\LocalFilePreparer;
use Proand\Bitrix\Files\LocalFileSaver;
use Proand\Bitrix\Files\Tests\Fixtures\FileApi;
use Proand\Bitrix\Files\Tests\Fixtures\RecordingLogger;
use RuntimeException;

final class LocalFilePreparerTest extends TestCase
{
    private string $path;

    #[\Override]
    protected function setUp(): void
    {
        if (!class_exists(class: CFile::class, autoload: false)) {
            class_alias(class: FileApi::class, alias: CFile::class);
        }

        $this->path = sys_get_temp_dir() . '/' . bin2hex(string: random_bytes(length: 12)) . '.png';
        file_put_contents(filename: $this->path, data: 'test attachment');
        FileApi::$prepared = [
            'name' => basename(path: $this->path), 'tmp_name' => $this->path,
            'size' => 15, 'type' => 'image/png', 'del' => 'Y', 'old_file' => 42,
        ];
        FileApi::$prepareCalls = [];
        FileApi::$saveCalls = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        unlink(filename: $this->path);
    }

    public function testPreparesOnlyFileFieldsWithoutSaving(): void
    {
        $service = new LocalFilePreparer();
        $this->assertSame(expected: basename(path: $this->path), actual: $service->fromPath(absolutePath: $this->path)['name']);
        $this->assertSame(expected: [
            'name' => 'cover.PNG', 'tmp_name' => $this->path, 'size' => 15, 'type' => 'image/png',
        ], actual: $service->fromPath(absolutePath: $this->path, name: 'cover.PNG'));
        $this->assertSame(expected: [], actual: FileApi::$saveCalls);
    }

    #[DataProvider(methodName: 'badNames')]
    public function testRejectsUnsafeRename(string $name): void
    {
        $this->expectException(exception: RuntimeException::class);
        try {
            (new LocalFilePreparer())->fromPath(absolutePath: $this->path, name: $name);
        } finally {
            $this->assertSame(expected: [], actual: FileApi::$prepareCalls);
        }
    }

    /** @return iterable<array{string}> */
    public static function badNames(): iterable
    {
        foreach (['', '.', '..', '/x.png', 'a/b.png', '..\\x.png', "a\0.png", "a\n.png", 'x.php', 'x', 'x.png ', 'C:x.png'] as $name) {
            yield [$name];
        }
    }

    public function testRejectsEmptySource(): void
    {
        file_put_contents(filename: $this->path, data: '');
        $this->rejectPath(path: $this->path);
    }

    public function testRejectsTraversalEvenWhenItResolvesToOriginal(): void
    {
        $this->rejectPath(path: dirname(path: $this->path) . '/..' . $this->path);
    }

    public function testRejectsSymlinkAndSymlinkedParent(): void
    {
        $link = $this->path . '-link.png';
        foreach ([$this->path, dirname(path: $this->path)] as $target) {
            symlink(target: $target, link: $link);
            try {
                $this->rejectPath(path: $target === $this->path ? $link : $link . '/' . basename(path: $this->path));
            } finally {
                unlink(filename: $link);
            }
        }
    }

    private function rejectPath(string $path): void
    {
        try {
            (new LocalFilePreparer())->fromPath(absolutePath: $path);
            self::fail(message: 'Expected rejection before calling Bitrix.');
        } catch (RuntimeException) {
            $this->assertSame(expected: [], actual: FileApi::$prepareCalls);
        }
    }

    #[DataProvider(methodName: 'badMetadata')]
    public function testRejectsChangedMetadata(string $key, mixed $value): void
    {
        FileApi::$prepared = [$key => $value] + [
            'tmp_name' => $this->path, 'size' => 15, 'name' => 'source.png', 'type' => 'image/png',
        ];
        $this->expectException(exception: RuntimeException::class);
        (new LocalFilePreparer())->fromPath(absolutePath: $this->path);
    }

    /** @return iterable<array{string, mixed}> */
    public static function badMetadata(): iterable
    {
        yield ['size', 16];
        yield ['type', ''];
        yield ['type', false];
        yield ['name', 'a.php'];
        yield ['name', 'folder/a.png'];
        yield ['error', UPLOAD_ERR_PARTIAL];
    }

    #[RequiresPhpExtension(extension: 'fileinfo')]
    public function testPolicyUsesContentAtExactLimitInBothServices(): void
    {
        $preparer = new LocalFilePreparer(policy: new FilePolicy(maxBytes: 15, allowedMimeTypes: ['text/plain']));
        $this->assertSame(expected: 'text/plain', actual: $preparer->fromPath(absolutePath: $this->path)['type']);
        FileApi::$saved = 42;
        (new LocalFileSaver(preparer: $preparer))->saveFromPath(absolutePath: $this->path, subdir: 'iblock', moduleId: 'iblock');
        $this->assertSame(expected: 'text/plain', actual: FileApi::$saveCalls[0]['file']['type']);
    }

    #[RequiresPhpExtension(extension: 'fileinfo')]
    #[DataProvider(methodName: 'policies')]
    public function testRejectedFileNeverReachesBitrix(int $limit, string $mime): void
    {
        $logger = new RecordingLogger();
        $preparer = new LocalFilePreparer(policy: new FilePolicy(maxBytes: $limit, allowedMimeTypes: [$mime]));
        $this->expectException(exception: RuntimeException::class);
        try {
            (new LocalFileSaver(logger: $logger, preparer: $preparer))->saveFromPath(
                absolutePath: $this->path, subdir: 'iblock', moduleId: 'iblock',
            );
        } finally {
            $this->assertSame(expected: [], actual: FileApi::$prepareCalls);
            $this->assertSame(expected: [], actual: FileApi::$saveCalls);
            $this->assertSame(expected: ['stage' => 'prepare', 'outcome' => 'rejected'], actual: $logger->records[1]['context']);
        }
    }

    /** @return iterable<array{int, string}> */
    public static function policies(): iterable
    {
        yield [14, 'text/plain'];
        yield [15, 'image/png'];
    }

    /** @param list<string> $types */
    #[DataProvider(methodName: 'badPolicies')]
    public function testRejectsIncompletePolicy(int $limit, array $types): void
    {
        $this->expectException(exception: InvalidArgumentException::class);
        new FilePolicy(maxBytes: $limit, allowedMimeTypes: $types);
    }

    /** @return iterable<array{int, list<string>}> */
    public static function badPolicies(): iterable
    {
        yield [0, ['image/png']];
        yield [10, []];
        yield [10, ['image/*']];
        yield [10, ['']];
    }
}
