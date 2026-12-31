<?php

declare(strict_types=1);

#region examples/support/cfile.php
# В памяти остаётся связь ID с источником. Копирование и дедупликацию ядра не имитируем.
final class CFile
{
    private static array $paths = [];

    public static function MakeFileArray(string|int $path, bool $skipInternal = false): ?array
    {
        if (is_int(value: $path)) {
            if ($skipInternal || !isset(self::$paths[$path])) {
                return null;
            }

            $path = self::$paths[$path];
        } elseif (!$skipInternal) {
            throw new LogicException(message: 'Для локального пути ожидался skipInternal.');
        }

        return ['name' => basename(path: $path), 'size' => filesize(filename: $path), 'tmp_name' => $path, 'type' => 'image/png'];
    }

    public static function SaveFile(array $arFile, string $strSavePath, bool $forceRandom): int|false
    {
        ['MODULE_ID' => $module, 'tmp_name' => $source] = $arFile;
        if ($module !== 'iblock' || $strSavePath !== 'iblock' || !$forceRandom
            || file_get_contents(filename: $source) === false
        ) {
            return false;
        }

        $id = count(value: self::$paths) + 1;
        self::$paths[$id] = $source;

        return $id;
    }
}
#endregion examples/support/cfile.php
