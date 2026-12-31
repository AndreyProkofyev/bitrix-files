# Подборка товаров с собственной галереей

В интернет-магазине товаров обложка нужна в списке, а на странице подборки покупатель листает остальные ракурсы. Витрина читает ID по коду товара и назначению снимка. У «Орбиты» и «Призмы» по файлу `01.png`, у «Орбиты» боковой ракурс `03.png` должен идти до `02.png`.

## Поля и свойство товара

При импорте прямо в инфоблок не нужно предварительно создавать записи в `b_file`. Скопируйте [product.php](product.php), [section.php](section.php) и каталоги из [photos](photos/) в `local/migrations/photos/`. Перенесите фабрики из [конфигурации](bitrix/.settings_extra.php) в `services.value` приложения. В примере нужна `ext-fileinfo`. Для режима без проверки MIME и верхнего лимита замените фабрику подготовки на `static fn (): LocalFilePreparer => new LocalFilePreparer()`.

В миграции загрузите ядро и модуль `iblock`. Получите ID инфоблока `catalog` из конфигурации по коду, а ID товара `orbit` из карты товаров. Проверьте, что у инфоблока есть одиночное свойство `SIDE_VIEW` с типом `F`.

```php
#region local/migrations/update_product.php
use Bitrix\Main\DI\ServiceLocator;

$preparer = ServiceLocator::getInstance()->get(id: 'catalog.file_preparer');
$prepareProduct = require __DIR__ . '/photos/product.php';
$product = $prepareProduct(preparer: $preparer, directory: __DIR__ . '/photos/orbit');
$element = new CIBlockElement();
if (!$element->Update(ID: $productIds['orbit'], arFields: $product['fields'])) {
    throw new RuntimeException(message: $element->LAST_ERROR);
}
CIBlockElement::SetPropertyValuesEx(
    ELEMENT_ID: $productIds['orbit'],
    IBLOCK_ID: $iblockIds['catalog'],
    PROPERTY_VALUES: $product['properties'],
);
#endregion local/migrations/update_product.php
```

В `VALUE` передаём файловый массив с пустым `del`. В этой ветке ядро проверяет ключ напрямую и считает непустое значение запросом удаления. Не используйте `'N'`. Для множественных свойств требуется отдельное решение о составе и замене значений. Два вызова независимы, при замене ядро может удалить прежний файл. Перед публикацией перечитайте оба поля и свойство. Успех `Update()` сам по себе не подтверждает сохранение каждого изображения.

## Импорт в проекте

В [варианте на CFile](../README.md#обложка-в-карточке-товара) миграция проверяет источник и два ответа ядра. Если записать `(int) $id` без проверки, отказ хранилища станет нулём в карте, и карточка останется без обложки.

1. [Подключите сервис](../README.md#подключение) в `services.value`. Скопируйте [import.php](import.php), [manifest.php](manifest.php) и каталоги товаров из [photos](photos/) в `local/migrations/photos/`. Проверьте путь `local/migrations/photos/orbit/01.png`. Заглушка и `run.php` на сайте не нужны.
2. Укажите снимки в манифесте в порядке показа. В [import.php](import.php) весь код записи одного снимка — `yield $slot => $saver->saveFromPath(absolutePath: $directory . '/' . $name, subdir: 'iblock', moduleId: 'iblock')`. Генератор принадлежит примеру.
3. В миграции с загруженным ядром пройдите по манифесту. Внутренний цикл получает результат сразу после успешного сохранения.

```php
#region local/migrations/import_products.php
use Bitrix\Main\DI\ServiceLocator;

$saver = ServiceLocator::getInstance()->get(id: 'catalog.file_import');
$import = require __DIR__ . '/photos/import.php';
$manifest = require __DIR__ . '/photos/manifest.php';
$map = [];
foreach ($manifest as $code => $photos) {
    foreach ($import(saver: $saver, directory: __DIR__ . '/photos/' . $code, photos: $photos) as $slot => $id) {
        $map[$code][$slot] = $id;
    }
}
#endregion local/migrations/import_products.php
```

В демонстрации `$map['orbit']` содержит `['cover' => 1, 'side' => 2, 'base' => 3]`, у `prism` обложка получает ID 4. На сайте ID назначает ядро. [Вывод обложки по ID](../README.md#обложка-в-карточке-товара)

Если очередной файл отсутствует, исключение прервёт цикл. В памяти останутся выданные ID. Чтобы пережить остановку процесса, сохраняйте их в таблице черновиков после каждого шага. Решение о повторной попытке и очистке принимает приложение.

## Если остался только ID

Для обновления анонса элемента подготовьте массив по ID с обычным `skipInternal: false`. Предполагаются загруженный `iblock` и карта элементов `$productIds` по коду товара.

```php
#region local/migrations/update_previews.php
$image = CFile::MakeFileArray(path: $map['orbit']['cover']);
if (!is_array(value: $image) || empty($image['name']) || empty($image['tmp_name']) || (int) ($image['size'] ?? 0) <= 0) {
    throw new RuntimeException(message: 'Не удалось прочитать обложку.');
}

$element = new CIBlockElement();
if (!$element->Update(ID: $productIds['orbit'], arFields: ['PREVIEW_PICTURE' => $image])) {
    throw new RuntimeException(message: $element->LAST_ERROR);
}
#endregion local/migrations/update_previews.php
```

Исходный ID останется в карте. При успешной записи поля появится отдельная запись файла. Если источник на диске и нужен только раздел, [section.php](section.php) сразу готовит два массива из `photos/filter/glass.png`. Для [обновления раздела](../README.md#когда-нужны-поля-инфоблока) скопируйте этот файл и папку `filter` к манифесту. После обновления перечитайте поля и проверьте результат.

## Запуск без Битрикса

Из корня пакета после установки зависимостей выполните одну команду.

```sh
php examples/run.php
```

[Прогон](run.php) сверяет каждый ID с исходным PNG, проверяет порядок, затем останавливает неполную партию после обложки и проверяет массивы для раздела, товара и свойства без новых ID. [Заглушка](support/cfile.php) проверяет параметры вызовов и хранит соответствие ID и путей в памяти. При наличии `ext-fileinfo` проверяется и содержимое исходных PNG. Заглушка не воспроизводит физическую запись, дедупликацию и `Update()`. При расхождении скрипт завершится с ошибкой.
