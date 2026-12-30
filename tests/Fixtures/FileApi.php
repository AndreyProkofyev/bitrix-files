<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files\Tests\Fixtures;

use Throwable;

final class FileApi
{
    /** @var array<string, mixed>|false|null|Throwable */
    public static array|false|null|Throwable $prepared = null;
    public static mixed $saved = false;

    /** @var list<array{path: string, skipInternal: bool}> */
    public static array $prepareCalls = [];

    /** @var list<array{file: array<string, mixed>, subdir: string, random: bool}> */
    public static array $saveCalls = [];

    /** @return array<string, mixed>|false|null */
    public static function MakeFileArray(string $path, bool $skipInternal): array|false|null
    {
        self::$prepareCalls[] = ['path' => $path, 'skipInternal' => $skipInternal];
        if (self::$prepared instanceof Throwable) {
            throw self::$prepared;
        }

        return self::$prepared;
    }

    /** @param array<string, mixed> $arFile */
    public static function SaveFile(array $arFile, string $strSavePath, bool $forceRandom): mixed
    {
        self::$saveCalls[] = ['file' => $arFile, 'subdir' => $strSavePath, 'random' => $forceRandom];
        if (self::$saved instanceof Throwable) {
            throw self::$saved;
        }

        return self::$saved;
    }
}
