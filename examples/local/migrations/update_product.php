<?php

declare(strict_types=1);

# local/migrations/update_product.php — новые фотографии товара «Орбита» в интернет-магазине товаров.
# Обложка и детальное фото идут в поля элемента, вид сбоку — в одиночное свойство SIDE_VIEW типа «Файл».
# Перед запуском загружены ядро и модуль iblock.

use Bitrix\Main\DI\ServiceLocator;

/** @var array<string, int> $productIds */
/** @var array<string, int> $iblockIds */

#region Product photos
$preparer = ServiceLocator::getInstance()->get(id: 'catalog.file_preparer');
$directory = __DIR__ . '/photos/orbit';

$fields = [
    'PREVIEW_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/01.png', name: 'cover.png'),
    'DETAIL_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/02.png'),
];
$properties = [
    'SIDE_VIEW' => [
        'VALUE' => $preparer->fromPath(absolutePath: $directory . '/03.png') + ['del' => ''],
        'DESCRIPTION' => 'Вид сбоку',
    ],
];
#endregion Product photos

#region Save product
# ID товара и инфоблока каталога миграция получает по символьным кодам.
$element = new CIBlockElement();
if (!$element->Update(ID: $productIds['orbit'], arFields: $fields)) {
    throw new RuntimeException(message: $element->LAST_ERROR);
}
CIBlockElement::SetPropertyValuesEx(
    ELEMENT_ID: $productIds['orbit'],
    IBLOCK_ID: $iblockIds['catalog'],
    PROPERTY_VALUES: $properties,
);
#endregion Save product
