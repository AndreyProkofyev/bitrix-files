<?php

declare(strict_types=1);

use Proand\Bitrix\Files\FilePolicy;
use Proand\Bitrix\Files\LocalFilePreparer;
use Proand\Bitrix\Files\LocalFileSaver;

#region examples/run.php
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/support/cfile.php';

$import = require __DIR__ . '/import.php';
$manifest = require __DIR__ . '/manifest.php';
$sectionFields = require __DIR__ . '/section.php';
$productFields = require __DIR__ . '/product.php';
$policy = extension_loaded(extension: 'fileinfo')
    ? new FilePolicy(maxBytes: 5_000_000, allowedMimeTypes: ['image/png', 'image/jpeg'])
    : null;
$preparer = new LocalFilePreparer(policy: $policy);
$saver = new LocalFileSaver(preparer: $preparer);
$root = __DIR__ . '/photos';
#endregion examples/run.php

#region local/migrations/import_products.php
$map = [];
foreach ($manifest as $code => $photos) {
    foreach ($import(saver: $saver, directory: $root . '/' . $code, photos: $photos) as $slot => $id) {
        $map[$code][$slot] = $id;
    }
}
#endregion local/migrations/import_products.php

#region Проверка обложек и порядка ракурсов
$expected = [
    'orbit' => ['cover' => '01.png', 'side' => '03.png', 'base' => '02.png'],
    'prism' => ['cover' => '01.png', 'side' => '02.png'],
];
foreach ($expected as $code => $photos) {
    $actual = [];
    foreach ($map[$code] as $slot => $id) {
        $image = CFile::MakeFileArray(path: $id);
        $source = $image['tmp_name'] ?? null;
        if ($id < 1 || !is_string(value: $source) || dirname(path: $source) !== "$root/$code") {
            throw new LogicException(message: "Перепутаны фотографии товара $code.");
        }

        $actual[$slot] = basename(path: $source);
        echo "$code · $slot ← ", $actual[$slot], " → ID $id\n";
    }

    if ($actual !== $photos) {
        throw new LogicException(message: "Изменились состав или порядок ракурсов товара $code.");
    }
}

echo "У каждой вазы своя обложка 01.png. У «Орбиты» боковой ракурс идёт перед снимком основания.\n";
#endregion Проверка обложек и порядка ракурсов

#region Сбой поставки
# В следующей партии не хватает второго снимка. Неполную галерею не публикуем.
$batch = ['cover' => '01.png', 'side' => 'missing.png', 'base' => '02.png'];
$steps = $import(saver: $saver, directory: $root . '/orbit', photos: $batch);
$draft = [$steps->key() => $steps->current()];
if (array_keys(array: $draft) !== ['cover'] || $draft['cover'] < 1) {
    throw new LogicException(message: 'Первым нужен ID обложки.');
}

try {
    $steps->next();
    throw new LogicException(message: 'Пропущен отсутствующий снимок.');
} catch (RuntimeException) {
    echo "Партия остановлена на втором фото. ID обложки #", $draft['cover'], " остался в черновике.\n";
}
#endregion Сбой поставки

#region Поля раздела
$source = $root . '/filter/glass.png';
$fields = $sectionFields(preparer: $preparer, path: $source);
if (($fields['PICTURE']['tmp_name'] ?? null) !== $source || ($fields['DETAIL_PICTURE']['tmp_name'] ?? null) !== $source) {
    throw new LogicException(message: 'В оба поля раздела нужен один и тот же исходник.');
}

echo "Раздел «Стекло» — для двух полей подготовлены массивы CFile без предварительного сохранения.\n";
#endregion Поля раздела

#region Поля и одиночное свойство товара
$product = $productFields(preparer: $preparer, directory: $root . '/orbit');
$cover = $product['fields']['PREVIEW_PICTURE'];
$side = $product['properties']['SIDE_VIEW']['VALUE'];
if ($cover['name'] !== 'cover.png' || $cover['tmp_name'] !== $root . '/orbit/01.png'
    || $cover['type'] !== 'image/png' || $cover['size'] !== filesize(filename: $cover['tmp_name'])
    || $product['fields']['DETAIL_PICTURE']['tmp_name'] !== $root . '/orbit/02.png'
    || $side['tmp_name'] !== $root . '/orbit/03.png' || $side['del'] !== ''
    || CFile::MakeFileArray(path: $draft['cover'] + 1) !== null
) {
    throw new LogicException(message: 'Нарушена привязка фотографий или появился лишний ID.');
}

echo "Обложка, крупный план и вид сбоку готовы для полей и свойства товара. Новых ID нет.\n";
#endregion Поля и одиночное свойство товара
