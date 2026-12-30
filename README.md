# Bitrix Files

В Symfony и Laravel работу с хранилищем обычно поручают отдельному сервису. Миграции интернет-магазина товаров достаточно знать, откуда взять фотографию и что записать в карту импорта. В 1С-Битрикс между локальным путём и ID в `b_file` стоят два вызова `CFile` с разными условиями успеха. Проверки приходится переносить из миграции в миграцию.

**Bitrix Files** даёт этой операции один контракт. `LocalFileSaver` сохраняет доверенный локальный файл через штатный API и возвращает положительный `int` либо выбрасывает исключение.

```php
#region local/migrations/import_products.php
use Bitrix\Main\DI\ServiceLocator;

$saver = ServiceLocator::getInstance()->get(id: 'catalog.file_import');
$map['orbit']['main'] = $saver->saveFromPath(absolutePath: __DIR__ . '/photos/orbit/01.png', subdir: 'iblock', moduleId: 'iblock');
#endregion local/migrations/import_products.php
```

## Кейсы

### Главное фото и галерея одного товара

Для вазы «Орбита» подготовлены три ракурса. На обложку идёт `01.png`, в галерею — сначала `03.png`, затем `02.png`. Миграция хранит ID в собственной карте по коду товара. Если хотя бы один исходник пуст или недоступен, импорт должен остановиться до записи некорректного ID.

На штатном API даже для одной обложки код выглядит так.

```php
#region local/migrations/import_products.php
$path = realpath(path: __DIR__ . '/photos/orbit/01.png');
if ($path === false || !is_file(filename: $path) || !is_readable(filename: $path)) {
    throw new RuntimeException(message: 'Нет доступа к фотографии.');
}

$file = CFile::MakeFileArray(path: $path, skipInternal: true);
if (!is_array(value: $file) || ($file['tmp_name'] ?? null) !== $path || empty($file['name'])
    || !is_int(value: $file['size'] ?? null) || $file['size'] <= 0
    || ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK
) {
    throw new RuntimeException(message: 'Не удалось подготовить фотографию.');
}

$file['MODULE_ID'] = 'iblock';
$id = CFile::SaveFile(arFile: $file, strSavePath: 'iblock', forceRandom: true);
if ((!is_int(value: $id) && !is_string(value: $id)) || (int) $id < 1 || (string) (int) $id !== (string) $id) {
    throw new RuntimeException(message: 'Хранилище не вернуло ID фотографии.');
}

$map['orbit']['main'] = (int) $id;
#endregion local/migrations/import_products.php
```

Проверка одного `tmp_name` пропустит пустой файл. Успешная подготовка массива ещё ничего не говорит об успехе `SaveFile()`. В [импорте одного товара](examples/import.php) эти проверки выполняет `saveFromPath()` для каждого снимка. Миграция определяет только назначение и порядок фотографий.

```php
#region local/migrations/import_products.php
$import = require __DIR__ . '/photos/import.php';
$map['orbit'] = $import(
    saver: $saver,
    directory: __DIR__ . '/photos/orbit',
    photos: ['main' => '01.png', 'gallery' => ['03.png', '02.png']],
);
#endregion local/migrations/import_products.php
```

### Весь каталог по манифесту

У следующего товара снова есть `01.png` и `02.png`. Ключом карты служит код товара, а порядок галереи задаёт [манифест](examples/manifest.php). Вместо отдельного вызова для «Орбиты» миграция обходит весь набор тем же обработчиком.

```php
#region local/migrations/import_products.php
$import = require __DIR__ . '/photos/import.php';
$manifest = require __DIR__ . '/photos/manifest.php';
$map = [];
foreach ($manifest as $code => $photos) {
    $map[$code] = $import(saver: $saver, directory: __DIR__ . '/photos/' . $code, photos: $photos);
}
#endregion local/migrations/import_products.php
```

**Что произойдёт с одинаковыми именами.** В локальном хранилище проверенной версии ядра при `save_original_file_name=Y` и `forceRandom: false` Битрикс сохраняет исходное имя, но без `dirAdd` подбирает свободный случайный подкаталог. Если явно задать один и тот же непустой `dirAdd`, при совпадении полного пути второй файл может перезаписать первый. При выключенной настройке ядро само генерирует имя. Пакет всегда передаёт `forceRandom: true`, поэтому выбор случайного имени не зависит от настройки сайта. Контроль дубликатов по содержимому работает отдельно.

Карту соответствий сохраняет приложение. Если импорт оборвался на третьем фото, первые два уже могли попасть в `b_file`. Для возобновления и отката фиксируйте каждый полученный ID сразу после сохранения. Повторный запуск может создать новые записи.

### Одно изображение для двух полей раздела фильтра

Для пункта «Стекло» в фильтре каталога нужен один рисунок в `PICTURE` и `DETAIL_PICTURE` раздела. Здесь цель миграции — сразу обновить раздел. [Подготовка полей](examples/section.php) один раз вызывает штатный `CFile::MakeFileArray()` по пути и передаёт проверенный массив в оба поля. Предварительное сохранение через пакет создало бы лишнюю запись.

```php
#region local/migrations/import_filter.php
$sectionFields = require __DIR__ . '/photos/section.php';
$fields = $sectionFields(path: __DIR__ . '/photos/filter/glass.png');
$section = new CIBlockSection();
if (!$section->Update(ID: $sectionIds['glass'], arFields: $fields)) {
    throw new RuntimeException(message: $section->LAST_ERROR);
}
#endregion local/migrations/import_filter.php
```

Модуль `iblock` уже подключён, `$sectionIds` — карта разделов приложения по символьным кодам. При обычном обновлении `CIBlockSection::Update()` исключает из этих полей значения, которые не являются массивами. `CIBlockElement::Update()` для `PREVIEW_PICTURE` и `DETAIL_PICTURE` вне специального сценария документооборота отклоняет положительный числовой ID при проверке полей.

**Если в карте остался только ID**, штатный `CFile::MakeFileArray(path: $fileId)` читает сохранённый файл по ID. Оставьте `skipInternal` выключенным, проверьте результат и передайте массив в нужное поле. [Пример для элемента](examples/README.md#если-исходник-уже-в-хранилище)

При обновлении ядро сохраняет файл заново через `CFile::SaveForDB()` для каждого поля. У копий будут свои записи в `b_file`, хотя при дедупликации физический файл может быть общим. Исходная запись из карты остаётся на учёте приложения. `saveFromPath()` возвращает только ID. Пакет не формирует массивы полей инфоблока и не распаковывает архивы.

## Подключение

```sh
composer require proand/bitrix-files
```

Зарегистрируйте сервис в [`bitrix/.settings_extra.php`](examples/bitrix/.settings_extra.php). Это конфигурация приложения, её включают в Git. При правиле `/bitrix/*` добавьте исключение `!/bitrix/.settings_extra.php`. Добавьте запись в `services.value`, сохранив остальные сервисы. Дополнительная конфигурация заменяет одноимённую секцию целиком. В примере достаточно `className`, поэтому сервис использует `NullLogger`. Для журнала приложения зарегистрируйте фабрику `constructor`, возвращающую `new LocalFileSaver(logger: $logger)`.

Подключите Composer-автозагрузчик в `bitrix/.settings.php` до возврата конфигурации. Здесь Composer установлен в `local/`.

```php
#region bitrix/.settings.php
require_once __DIR__ . '/../local/vendor/autoload.php';
#endregion bitrix/.settings.php
```

`local/php_interface/init.php` оставьте точкой подключения. Он выполняется с прологом в веб-запросе и в скрипте с `prolog_before.php`. В отдельной CLI-команде явно загрузите Composer и инициализируйте ядро в окружении сайта до обращения к `CFile`.

## Совместимость

| Компонент | Диапазон |
|---|---|
| PHP | `^8.3`, CI на 8.3 и 8.4 с минимальными и актуальными зависимостями |
| Битрикс | `CFile::MakeFileArray()` с `skipInternal` и `CFile::SaveFile()` с `forceRandom` |
| PSR-3 | `psr/log` 1.1, 2.x и 3.x, по умолчанию `NullLogger` |

Вызов PSR-3 локализован в одном методе. Там используются позиционные аргументы, поскольку реализации логгера могут переименовать параметры.

## Безопасность

Передавайте только абсолютный путь к доверенному локальному файлу. Пакет разрешает символические ссылки до фактического файла, проверяет читаемость и запрещает URL, относительные пути и выход из каталога назначения через `subdir`. Источник и его родительские каталоги должны быть защищены от записи недоверенными процессами на всё время импорта. Для пользовательских загрузок нужен отдельный поток с проверками приложения и политикой публикации. Пакет пишет в журнал только событие `bitrix-files.import`, этап и исход, без путей, имён, содержимого и персональных данных. Начало проверки отмечается уровнем `debug`, успех — `info`, отказ валидации — `warning`, ошибки подготовки и сохранения — `error`.

## Попробовать без Битрикса

```sh
composer install --no-dev
php examples/run.php
```

[Сценарий импорта](examples/README.md) проверяет карту фотографий двух товаров и подготовку обоих полей раздела с заглушкой `CFile`.
