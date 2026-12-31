<?php

declare(strict_types=1);

use Bitrix\Main\DI\ServiceLocator;

#region Bootstrap
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/support/bitrix.php';

# Сервисы регистрируются так же, как в bitrix/.settings_extra.php проекта.
$settings = require __DIR__ . '/bitrix/.settings_extra.php';
ServiceLocator::getInstance()->load(settings: $settings['services']);

# ID элементов и инфоблока в проекте миграция получает по символьным кодам.
$productIds = ['orbit' => 101];
$sectionIds = ['glass' => 201];
$iblockIds = ['catalog' => 301];

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException(message: 'Не выполнено: ' . $message);
    }

    echo 'OK  ', $message, PHP_EOL;
};
$root = __DIR__ . '/local/migrations/photos';
#endregion Bootstrap

#region Product fields and property
require __DIR__ . '/local/migrations/update_product.php';
$fields = CIBlockElement::$updates[101] ?? [];
$side = CIBlockElement::$properties[101]['SIDE_VIEW']['VALUE'] ?? [];
$check(($fields['PREVIEW_PICTURE']['tmp_name'] ?? null) === $root . '/orbit/01.png'
    && ($fields['PREVIEW_PICTURE']['name'] ?? null) === 'cover.png'
    && ($fields['DETAIL_PICTURE']['tmp_name'] ?? null) === $root . '/orbit/02.png',
    'обложка и детальное фото подготовлены для полей товара');
$check(($side['tmp_name'] ?? null) === $root . '/orbit/03.png' && ($side['del'] ?? null) === '', 'вид сбоку подготовлен для свойства SIDE_VIEW');
$check(CFile::count() === 0, 'подготовка полей не создала записей в b_file');
#endregion Product fields and property

#region Section pictures
require __DIR__ . '/local/migrations/update_section.php';
$section = CIBlockSection::$updates[201] ?? [];
$check(($section['PICTURE']['tmp_name'] ?? null) === $root . '/filter/glass.png'
    && ($section['DETAIL_PICTURE']['tmp_name'] ?? null) === $root . '/filter/glass.png',
    'раздел «Стекло» получил одну картинку в оба поля');
#endregion Section pictures

#region Gallery IDs
/** @var array<string, array<string, int>> $map */
require __DIR__ . '/local/migrations/import_gallery.php';
/** @var array<string, array<string, string>> $manifest */
foreach ($manifest as $code => $photos) {
    $line = [];
    foreach ($photos as $slot => $name) {
        $id = $map[$code][$slot] ?? 0;
        $saved = CFile::MakeFileArray(path: $id);
        $check($id > 0 && ($saved['tmp_name'] ?? null) === $root . '/' . $code . '/' . $name, "$code · $slot ← $name → ID $id");
        $line[] = $slot . '=' . $id;
    }

    echo $code, ': ', implode(separator: ', ', array: $line), PHP_EOL;
}
$check(array_keys(array: $map['orbit']) === ['cover', 'side', 'base'], 'у «Орбиты» боковой ракурс идёт перед снимком основания');
#endregion Gallery IDs

#region Missing photo stops the batch
$before = CFile::count();
try {
    ServiceLocator::getInstance()->get(id: 'catalog.file_import')->saveFromPath(
        absolutePath: $root . '/orbit/missing.png',
        subdir: 'iblock',
        moduleId: 'iblock',
    );
    $check(false, 'отсутствующий снимок отклонён');
} catch (RuntimeException) {
    $check(CFile::count() === $before, 'отсутствующий снимок остановил импорт без новой записи');
}
#endregion Missing photo stops the batch
