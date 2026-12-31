# Примеры

Интернет-магазин товаров. Миграции обновляют фотографии вазы «Орбита» и раздела «Стекло», а для своей галереи витрины сохраняют снимки «Орбиты» и «Призмы» и получают их ID.

```sh
composer install --no-dev
php examples/run.php
```

Битрикс для запуска не нужен. `support/bitrix.php` заменяет `ServiceLocator`, `CFile`, `CIBlockElement` и `CIBlockSection` и хранит результат в памяти. `run.php` регистрирует сервисы из [bitrix/.settings_extra.php](bitrix/.settings_extra.php), выполняет миграции и печатает проверки.

## Файлы

| Файл | Роль в проекте |
|---|---|
| [bitrix/.settings_extra.php](bitrix/.settings_extra.php) | Сервисы `catalog.file_preparer` и `catalog.file_import` |
| [update_product.php](local/migrations/update_product.php) | Обложка, детальное фото и вид сбоку товара |
| [update_section.php](local/migrations/update_section.php) | Картинки раздела |
| [import_gallery.php](local/migrations/import_gallery.php) | Галерея по ID файлов |
| [photos/](local/migrations/photos/) | Исходные снимки |

Скопируйте `local/migrations/` в проект. ID товаров, разделов и инфоблока миграции получают по символьным кодам.

## Кейс 1. Поля и свойство товара

### Как это пишут штатно

```php
#region Штатный код
$image = CFile::MakeFileArray(path: $directory . '/01.png');
if (!is_array(value: $image) || empty($image['name']) || empty($image['tmp_name']) || (int) ($image['size'] ?? 0) <= 0) {
    throw new RuntimeException(message: 'Не удалось прочитать обложку.');
}
$fields = ['PREVIEW_PICTURE' => $image];
#endregion Штатный код
```

### С пакетом

[update_product.php](local/migrations/update_product.php):

```php
#region local/migrations/update_product.php
$preparer = ServiceLocator::getInstance()->get(id: 'catalog.file_preparer');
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

$element = new CIBlockElement();
if (!$element->Update(ID: $productIds['orbit'], arFields: $fields)) {
    throw new RuntimeException(message: $element->LAST_ERROR);
}
CIBlockElement::SetPropertyValuesEx(
    ELEMENT_ID: $productIds['orbit'],
    IBLOCK_ID: $iblockIds['catalog'],
    PROPERTY_VALUES: $properties,
);
#endregion local/migrations/update_product.php
```

В `VALUE` свойства нужен пустой `del`: непустое значение ядро считает удалением. Поля и свойство записываются разными вызовами, поэтому после миграции стоит перечитать элемент и убедиться, что все три снимка на месте.

[update_section.php](local/migrations/update_section.php) готовит одну картинку и передаёт её в `PICTURE` и `DETAIL_PICTURE` раздела.

## Кейс 2. Галерея по ID файлов

[import_gallery.php](local/migrations/import_gallery.php):

```php
#region local/migrations/import_gallery.php
$manifest = [
    'orbit' => ['cover' => '01.png', 'side' => '03.png', 'base' => '02.png'],
    'prism' => ['cover' => '01.png', 'side' => '02.png'],
];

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
#endregion local/migrations/import_gallery.php
```

В прогоне `$map['orbit']` получает `cover` = 1, `side` = 2, `base` = 3, у `prism` обложка получает ID 4. На сайте ID назначает ядро. Где хранить карту, решает проект. Если снимок отсутствует, исключение останавливает импорт, а уже сохранённые ID остаются в `$map`.
