<?php

declare(strict_types=1);

# Заглушки API Битрикс для запуска примера без установленного Битрикса. В проекте эти классы даёт ядро.
# Физическую запись, дедупликацию и сохранение полей заглушки не воспроизводят.

namespace Bitrix\Main\DI {
    final class ServiceLocator
    {
        private static ?self $instance = null;

        /** @var array<string, array{constructor?: Closure}> */
        private array $services = [];

        /** @var array<string, mixed> */
        private array $instances = [];

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        /** @param array{value?: array<string, array{constructor?: Closure}>} $settings */
        public function load(array $settings): void
        {
            $this->services = $settings['value'] ?? [];
        }

        public function get(string $id): mixed
        {
            if (!isset(self::getInstance()->services[$id]['constructor'])) {
                throw new RuntimeException(message: 'Сервис ' . $id . ' не зарегистрирован.');
            }

            return $this->instances[$id] ??= ($this->services[$id]['constructor'])();
        }
    }
}

namespace {
    final class CFile
    {
        /** @var array<int, string> */
        public static array $paths = [];

        /** @return array{name: string, size: int|false, tmp_name: string, type: string}|null */
        public static function MakeFileArray(string|int $path, bool $skipInternal = false): ?array
        {
            if (is_int(value: $path)) {
                if (!isset(self::$paths[$path])) {
                    return null;
                }

                $path = self::$paths[$path];
            }

            return ['name' => basename(path: $path), 'size' => filesize(filename: $path), 'tmp_name' => $path, 'type' => 'image/png'];
        }

        /** @param array<string, mixed> $arFile */
        public static function SaveFile(array $arFile, string $strSavePath, bool $forceRandom = false): int|false
        {
            $source = $arFile['tmp_name'] ?? null;
            if (($arFile['MODULE_ID'] ?? null) !== 'iblock' || $strSavePath !== 'iblock' || !$forceRandom || !is_string(value: $source)) {
                return false;
            }

            $id = count(value: self::$paths) + 1;
            self::$paths[$id] = $source;

            return $id;
        }

        public static function count(): int
        {
            return count(value: self::$paths);
        }
    }

    final class CIBlockElement
    {
        public string $LAST_ERROR = '';

        /** @var array<int, array<string, mixed>> */
        public static array $updates = [];

        /** @var array<int, array<string, mixed>> */
        public static array $properties = [];

        /** @param array<string, mixed> $arFields */
        public function Update(int $ID, array $arFields): bool
        {
            self::$updates[$ID] = $arFields;

            return true;
        }

        /** @param array<string, mixed> $PROPERTY_VALUES */
        public static function SetPropertyValuesEx(int $ELEMENT_ID, int $IBLOCK_ID, array $PROPERTY_VALUES): void
        {
            self::$properties[$ELEMENT_ID] = $PROPERTY_VALUES;
        }
    }

    final class CIBlockSection
    {
        public string $LAST_ERROR = '';

        /** @var array<int, array<string, mixed>> */
        public static array $updates = [];

        /** @param array<string, mixed> $arFields */
        public function Update(int $ID, array $arFields): bool
        {
            self::$updates[$ID] = $arFields;

            return true;
        }
    }
}
