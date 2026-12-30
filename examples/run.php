<?php

declare(strict_types=1);

use Proand\Bitrix\Files\LocalFileSaver;

#region examples/run.php
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/support/cfile.php';

$import = require __DIR__ . '/import.php';
$manifest = require __DIR__ . '/manifest.php';
$sectionFields = require __DIR__ . '/section.php';
$saver = new LocalFileSaver();
$root = __DIR__ . '/photos';
#endregion examples/run.php

#region local/migrations/import_products.php
$map = [];
foreach ($manifest as $code => $photos) {
    $map[$code] = $import(saver: $saver, directory: $root . '/' . $code, photos: $photos);
    $ids = $map[$code];
    echo $code, ' — главное фото #', $ids['main'], ', галерея #', implode(separator: ', #', array: $ids['gallery']), PHP_EOL;
}
#endregion local/migrations/import_products.php

#region examples/run.php
# По ID из карты читаем источник в заглушке. У двух товаров имена файлов совпадают.
foreach (['orbit' => ['01.png', '03.png', '02.png'], 'prism' => ['01.png', '02.png']] as $code => $expected) {
    $ids = [$map[$code]['main'], ...$map[$code]['gallery']];
    if (count(value: $ids) !== count(value: $expected)) {
        throw new LogicException(message: "Неполная карта фото для $code.");
    }

    foreach ($ids as $index => $id) {
        $image = CFile::MakeFileArray(path: $id);
        if ($id < 1 || ($image['tmp_name'] ?? null) !== "$root/$code/{$expected[$index]}") {
            throw new LogicException(message: "Перепутаны фотографии товара $code.");
        }
    }
}

echo "Карта импорта сохранила порядок галереи и различает одноимённые фото двух товаров.\n";
#endregion examples/run.php

#region local/migrations/import_filter.php
$source = $root . '/filter/glass.png';
$fields = $sectionFields(path: $source);
if (($fields['PICTURE']['tmp_name'] ?? null) !== $source || ($fields['DETAIL_PICTURE']['tmp_name'] ?? null) !== $source) {
    throw new LogicException(message: 'В оба поля раздела нужен один и тот же исходник.');
}

echo "Фильтр «Стекло» — из одного PNG подготовлены массивы PICTURE и DETAIL_PICTURE для обновления раздела.\n";
#endregion local/migrations/import_filter.php
