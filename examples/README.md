# Фотографии интернет-магазина товаров

У двух ваз разные фото с одинаковыми именами. В [манифесте](manifest.php) для «Орбиты» первым в галерее стоит `03.png`. Сортировка по имени поменяла бы ракурсы местами, а карта по имени файла смешала бы снимки двух товаров.

## От каталога на диске до карты импорта

При прямом вызове `CFile` для каждого снимка нужно проверить путь, результат `MakeFileArray()` и размер, заполнить `MODULE_ID`, выбрать режим именования и проверить ID от `SaveFile()`. [Полный пример на штатном API](../README.md#главное-фото-и-галерея-одного-товара)

В [import.php](import.php) эти шаги выполняет `LocalFileSaver`. В проекте положите файл и [манифест](manifest.php) в `local/migrations/photos/` рядом с каталогами товаров. После загрузки ядра миграция получает сервис из [`services.value`](bitrix/.settings_extra.php).

```php
#region local/migrations/import_products.php
use Bitrix\Main\DI\ServiceLocator;

$saver = ServiceLocator::getInstance()->get(id: 'catalog.file_import');
$import = require __DIR__ . '/photos/import.php';
$manifest = require __DIR__ . '/photos/manifest.php';

foreach ($manifest as $code => $photos) {
    $map[$code] = $import(saver: $saver, directory: __DIR__ . '/photos/' . $code, photos: $photos);
}
#endregion local/migrations/import_products.php
```

В `$map[$code]['main']` попадает ID обложки, в `gallery` — список ID по порядку из манифеста. В примере карта живёт в памяти. Витрина сама выбирает, где хранить её между запусками.

## Если исходник уже в хранилище

Для картинки анонса элемента подготовьте файловый массив по сохранённому ID штатными средствами Битрикса. В примере модуль `iblock` загружен, а `$productIds` содержит ID элементов по кодам товаров.

```php
#region local/migrations/update_previews.php
$fileId = $map['orbit']['main'];
$image = CFile::MakeFileArray(path: $fileId);
if (!is_array(value: $image) || empty($image['name']) || empty($image['tmp_name']) || (int) ($image['size'] ?? 0) <= 0) {
    throw new RuntimeException(message: 'Не удалось получить сохранённое фото.');
}

$element = new CIBlockElement();
if (!$element->Update(ID: $productIds['orbit'], arFields: ['PREVIEW_PICTURE' => $image])) {
    throw new RuntimeException(message: $element->LAST_ERROR);
}
#endregion local/migrations/update_previews.php
```

При успешном сохранении картинки появится новая запись файла. Если нужен только результат в полях раздела, [section.php](section.php) берёт подготовленный PNG напрямую с диска и формирует `PICTURE` и `DETAIL_PICTURE`. Ядро сохраняет каждое поле отдельно.

## Запуск без Битрикса

Из корня пакета после установки зависимостей выполните одну команду.

```sh
php examples/run.php
```

[Сценарий](run.php) читает маленькие PNG из [photos](photos/). [Заглушка CFile](support/cfile.php) проверяет параметры сохранения и позволяет по выданному ID найти исходный файл. Прогон сверяет обложки и порядок галерей обоих товаров, затем проверяет источник для двух полей раздела. Реальных записей в хранилище и вызовов `Update()` нет.
