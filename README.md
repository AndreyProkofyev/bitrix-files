# Bitrix Files

В Laravel файлы хранят через Storage, в Symfony — через Flysystem: прикладной код передаёт файл сервису и получает результат или ошибку.

В 1С-Битрикс файлы инфоблока сохраняет само ядро, но миграции и импорту приходится готовить для него данные. Поля картинок и свойства типа «Файл» принимают файловый массив из `CFile::MakeFileArray()`, а своей галерее витрины нужен ID из `b_file`. Ошибки при этом не видно. Миграция передаёт `/var/import/catalog/01.png`, файла там нет, и `MakeFileArray()` пробует тот же путь относительно корня сайта: если в `/home/bitrix/www/var/import/catalog/01.png` осталась старая копия, товар получит её, без исключения и записи в лог. Отказ хранилища в `SaveFile()` после приведения к `int` становится ID `0`, и этот ноль уходит в галерею. `LocalFilePreparer::fromPath()` проверяет ровно указанный абсолютный путь и бросает `RuntimeException`, если по нему нет файла. `LocalFileSaver::saveFromPath()` готовит файл тем же способом, сохраняет его через `SaveFile()` и бросает `RuntimeException` вместо возврата `0`, если хранилище не вернуло положительный ID.

**Bitrix Files** проверяет локальный файл один раз и отдаёт либо готовый файловый массив, либо положительный ID сохранённого файла.

```php
#region local/migrations/update_product.php
$fields = ['PREVIEW_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/01.png', name: 'cover.png')];
#endregion local/migrations/update_product.php
```

## Кейсы

### Фотографии товара в поля и свойство

Интернет-магазин товаров обновляет фотографии вазы «Орбита»: обложка и детальное фото идут в `PREVIEW_PICTURE` и `DETAIL_PICTURE`, вид сбоку — в одиночное свойство `SIDE_VIEW` типа «Файл».

**Было.** Для каждого файла миграция сама проверяет источник и ответ `MakeFileArray()`:

```php
#region Штатный код
$image = CFile::MakeFileArray(path: $directory . '/01.png');
if (!is_array(value: $image) || empty($image['name']) || empty($image['tmp_name']) || (int) ($image['size'] ?? 0) <= 0) {
    throw new RuntimeException(message: 'Не удалось прочитать обложку.');
}
$fields = ['PREVIEW_PICTURE' => $image];
#endregion Штатный код
```

**Стало.** Миграция [update_product.php](examples/local/migrations/update_product.php) получает сервис из `ServiceLocator` и передаёт массивы прямо в `Update()` и `SetPropertyValuesEx()`:

```php
#region local/migrations/update_product.php
$preparer = ServiceLocator::getInstance()->get(id: 'catalog.file_preparer');
$fields = [
    'PREVIEW_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/01.png', name: 'cover.png'),
    'DETAIL_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/02.png'),
];
$properties = ['SIDE_VIEW' => ['VALUE' => $preparer->fromPath(absolutePath: $directory . '/03.png') + ['del' => '']]];
#endregion local/migrations/update_product.php
```

Файл сохраняет ядро при записи элемента, лишних записей в `b_file` не появляется. Так же обновляются картинки раздела ([update_section.php](examples/local/migrations/update_section.php)). В `VALUE` свойства передавайте пустой `del`: непустое значение ядро считает запросом на удаление.

Пакет только готовит массив, а изображение сохраняет ядро. Если сохранить изображение не удалось, `Update()` может завершиться успешно без этого поля, поэтому после миграции перечитайте элемент или раздел и убедитесь, что все снимки на месте.

### Галерея подборки по ID файлов

Витрина хранит свою галерею как ID файлов по коду товара и назначению снимка. У каждой вазы своя папка, у «Орбиты» и «Призмы» обложка называется `01.png`, а боковой ракурс «Орбиты» лежит в `03.png` и должен идти раньше `02.png`.

**Было.** Для каждого снимка нужны проверка пути, `MakeFileArray()`, `SaveFile()` и проверка ID, иначе отказ хранилища станет нулём в карте галереи.

**Стало.** Миграция [import_gallery.php](examples/local/migrations/import_gallery.php) задаёт порядок показа массивом и сохраняет снимки одним вызовом на файл:

```php
#region local/migrations/import_gallery.php
$manifest = [
    'orbit' => ['cover' => '01.png', 'side' => '03.png', 'base' => '02.png'],
    'prism' => ['cover' => '01.png', 'side' => '02.png'],
];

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

`$map['orbit']` получает ID в порядке `cover`, `side`, `base`. Если очередного файла нет, `saveFromPath()` бросает `RuntimeException`, и импорт останавливается.

## Подключение

```sh
composer require proand/bitrix-files
```

Добавьте сервисы из [examples/bitrix/.settings_extra.php](examples/bitrix/.settings_extra.php) в `services.value` файла `bitrix/.settings_extra.php`. Этот файл — конфигурация приложения, он хранится в Git. Секция `services` заменяется целиком, поэтому сохраните в ней остальные сервисы.

```php
#region bitrix/.settings_extra.php
return [
    'services' => [
        'value' => [
            'catalog.file_preparer' => [
                'constructor' => static fn (): LocalFilePreparer => new LocalFilePreparer(
                    policy: new FilePolicy(maxBytes: 5_000_000, allowedMimeTypes: ['image/png', 'image/jpeg']),
                ),
            ],
            'catalog.file_import' => [
                'constructor' => static fn (): LocalFileSaver => new LocalFileSaver(
                    preparer: ServiceLocator::getInstance()->get(id: 'catalog.file_preparer'),
                ),
            ],
        ],
    ],
];
```

`FilePolicy` проверяет размер и MIME по содержимому и требует `ext-fileinfo`. Без политики `LocalFilePreparer` берёт тип, который определило ядро.

Если Composer установлен в `local/`, подключите автозагрузчик в `bitrix/.settings.php` до `return`:

```php
#region bitrix/.settings.php
require_once __DIR__ . '/../local/vendor/autoload.php';
#endregion bitrix/.settings.php
```

Для журнала передайте PSR-3 логгер: `new LocalFileSaver(logger: $logger, preparer: $preparer)`. Записи содержат только этап и исход, без путей и содержимого файлов.

## Совместимость

| Компонент | Версии и условия |
|---|---|
| PHP | `^8.3`, проверки на 8.3 и 8.4 |
| Битрикс | Сверено с main 26.150.0 и iblock 25.300.0 |
| PSR-3 | `psr/log` 1.1, 2.x и 3.x |
| Источник | Абсолютный путь к локальному файлу, например `/data/photos/01.png` |

`fromPath()` возвращает `name`, `tmp_name`, `size` и `type`. Новое имя задаётся без каталога и с тем же расширением. Множественные файловые свойства пакет не собирает.

## Безопасность

Пути к файлам задаёт приложение, каталог с исходниками должен быть закрыт для посторонней записи. Пакет отклоняет `..`, символические ссылки, URL, потоки и пустые файлы. Загрузка файлов из форм, права доступа и удаление старых файлов остаются задачей проекта. [Политика безопасности](SECURITY.md)

## Попробовать без Битрикса

```sh
composer install --no-dev
php examples/run.php
```

Скрипт выполняет миграции из примера на заглушках ядра и проверяет поля товара и раздела, свойство `SIDE_VIEW`, порядок галереи и остановку на отсутствующем файле. Подробнее — в [examples/README.md](examples/README.md).
