<?php

declare(strict_types=1);

# local/migrations/import_gallery.php — галерея подборки для витрины, которая хранит ID файлов.
# Ключ снимка — его назначение на витрине, порядок ключей — порядок показа.

use Bitrix\Main\DI\ServiceLocator;

#region Gallery manifest
# У «Орбиты» боковой ракурс лежит в 03.png и должен идти раньше 02.png.
$manifest = [
    'orbit' => ['cover' => '01.png', 'side' => '03.png', 'base' => '02.png'],
    'prism' => ['cover' => '01.png', 'side' => '02.png'],
];
#endregion Gallery manifest

#region Save gallery
$saver = ServiceLocator::getInstance()->get(id: 'catalog.file_import');
$map = [];
foreach ($manifest as $code => $photos) {
    foreach ($photos as $slot => $name) {
        $map[$code][$slot] = $saver->saveFromPath(
            absolutePath: __DIR__ . '/photos/' . $code . '/' . $name,
            subdir: 'iblock',
            moduleId: 'iblock',
        );
    }
}
#endregion Save gallery

# Дальше миграция записывает $map в свою таблицу или свойство товаров.
