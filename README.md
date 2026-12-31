# Bitrix Files

В Laravel для записи файлов есть Storage. В приложении на Symfony ту же задачу можно поручить сервису поверх Flysystem. Для большого каталога особенно полезно разделить две ответственности. Миграция решает, какой снимок станет обложкой, а файловый сервис отвечает за сохранение и сообщает об ошибке.

В 1С-Битрикс для одного и того же снимка у миграции две точки назначения. Поле `PREVIEW_PICTURE` принимает файловый массив и само сохраняет фотографию. Собственной галерее витрины нужен ID из `b_file`. Предварительный `SaveFile()` в первом случае может оставить лишнюю запись, а во втором приведение отказа к `int` даст ноль вместо ID.

**Bitrix Files** проверяет доверенный локальный файл один раз за вызов. Для анонса товара получите массив и передайте его в `Update()`.

```php
#region local/migrations/update_previews.php
use Bitrix\Main\DI\ServiceLocator;

$preparer = ServiceLocator::getInstance()->get(id: 'catalog.file_preparer');
$fields = ['PREVIEW_PICTURE' => $preparer->fromPath(
    absolutePath: __DIR__ . '/photos/orbit/01.png', name: 'cover.png',
)];
$element = new CIBlockElement();
if (!$element->Update(ID: $productIds['orbit'], arFields: $fields)) {
    throw new RuntimeException(message: $element->LAST_ERROR);
}
#endregion local/migrations/update_previews.php
```

[Регистрация сервисов](#подключение) общая для миграций и фоновых задач. Здесь уже загружен модуль `iblock`, а ID товара получен по коду. В [примере для каталога](examples/README.md) одна конфигурация задаёт лимит и допустимые типы снимков.

## Кейсы

### Обложка, крупный план и вид сбоку

Интернет-магазин товаров обновляет фотографии ваз. Картинку анонса и детальное фото принимает `CIBlockElement::Update()`, боковой ракурс хранится в одиночном свойстве `SIDE_VIEW` типа «Файл».

```php
#region local/migrations/import_products.php
$directory = __DIR__ . '/photos/orbit';
$fields = [
    'PREVIEW_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/01.png', name: 'cover.png'),
    'DETAIL_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/02.png'),
];
$side = $preparer->fromPath(absolutePath: $directory . '/03.png');
$properties = ['SIDE_VIEW' => ['VALUE' => $side + ['del' => ''], 'DESCRIPTION' => 'Вид сбоку']];
#endregion local/migrations/import_products.php
```

[Готовая миграция](examples/README.md#поля-и-свойство-товара) передаёт поля и свойство разными вызовами. `LocalFilePreparer::fromPath(string $absolutePath, ?string $name = null): array` возвращает только `name`, `tmp_name`, `size` и `type`. Путь остаётся путём исходного файла до завершения записи. Новое имя задаётся без каталогов и с тем же расширением без учёта регистра. Физическое имя при сохранении выбирает Битрикс.

Штатно для каждого файла до вызова `Update()` нужно проверить источник и ответ `MakeFileArray()`. Например, при отсутствии файла ядро может найти другой относительно корня сайта. Базовые проверки показаны [ниже](#обложка-в-карточке-товара). Пакет сверяет путь и размер с исходником, отклоняет пустые файлы, симлинки и смену расширения. С `FilePolicy` он также проверяет размер и содержимое до обращения к ядру.

### Обложка в карточке товара

У другой витрины собственная карта фотографий. Для неё сразу сохраните снимок и получите положительный ID. Хранилищем управляет Битрикс.

```php
#region local/migrations/import_products.php
use Bitrix\Main\DI\ServiceLocator;

$saver = ServiceLocator::getInstance()->get(id: 'catalog.file_import');
$map['orbit']['cover'] = $saver->saveFromPath(
    absolutePath: __DIR__ . '/photos/orbit/01.png',
    subdir: 'iblock',
    moduleId: 'iblock',
);
#endregion local/migrations/import_products.php
```

Сохранение карты между запросами берёт на себя приложение.

```php
#region local/templates/shop/include/cover.php
$src = CFile::GetPath(img_id: $map['orbit']['cover']);
if (is_string(value: $src) && $src !== '') {
    echo '<img src="', htmlspecialchars(string: $src, flags: ENT_QUOTES | ENT_SUBSTITUTE, encoding: 'UTF-8'), '" alt="Ваза Орбита">';
}
#endregion local/templates/shop/include/cover.php
```

**Что заменил вызов `saveFromPath()`.** Для одного доверенного пути и фиксированного назначения базовая проверка на штатном API занимает 17 непустых строк. Даже здесь ещё нет журналирования и обработки исключений ядра.

```php
#region local/migrations/import_products.php
$path = realpath(path: __DIR__ . '/photos/orbit/01.png');
if ($path === false || !is_file(filename: $path) || !is_readable(filename: $path)) {
    throw new RuntimeException(message: 'Нет доступа к фотографии.');
}
$file = CFile::MakeFileArray(path: $path, skipInternal: true);
if (!is_array(value: $file) || ($file['tmp_name'] ?? null) !== $path
    || !is_string(value: $file['name'] ?? null) || $file['name'] === ''
    || !is_int(value: $file['size'] ?? null) || $file['size'] <= 0
    || ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
    throw new RuntimeException(message: 'Не удалось подготовить фотографию.');
}
$file['MODULE_ID'] = 'iblock';
$id = CFile::SaveFile(arFile: $file, strSavePath: 'iblock', forceRandom: true);
if ((!is_int(value: $id) && !is_string(value: $id)) || (int) $id < 1 || (string) (int) $id !== (string) $id) {
    throw new RuntimeException(message: 'Хранилище не вернуло ID фотографии.');
}
$map['orbit']['cover'] = (int) $id;
#endregion local/migrations/import_products.php
```

У пустого файла может быть `tmp_name`. При отсутствии файла по указанному пути ядро может найти другой относительно корня сайта. А если привести отказ `SaveFile()` к `int`, получится `0`. [LocalFileSaver](src/LocalFileSaver.php) проверяет фактический путь, размер и ID до возврата в миграцию. Отказ импорта даёт `RuntimeException`, отсутствие класса `CFile` — `LogicException`.

### Две обложки с именем 01.png и галерея по порядку

У каждой вазы своя папка. У «Орбиты» первым после обложки нужен боковой ракурс `03.png`. Сортировка по имени сдвинет его в конец, а индекс по имени файла смешает обложки. В [манифесте](examples/manifest.php) задаём код товара, назначение и порядок снимков.

```php
#region local/migrations/photos/manifest.php
return [
    'orbit' => ['cover' => '01.png', 'side' => '03.png', 'base' => '02.png'],
    'prism' => ['cover' => '01.png', 'side' => '02.png'],
];
#endregion local/migrations/photos/manifest.php
```

Для очередного товара достаточно новой записи. [Обработчик примера](examples/import.php) вызывает тот же `saveFromPath()` для каждого ракурса и отдаёт ID сразу, до чтения следующего файла.

```php
#region local/migrations/import_products.php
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

**Имена в хранилище.** Пакет всегда передаёт `forceRandom: true`. В локальной ветке ядра выбор случайного имени не зависит от `save_original_file_name`. Сам Битрикс при сохранении исходных имён без `dirAdd` подбирает свободный подкаталог. Риск перезаписи возникает, если явно задать один и тот же `dirAdd` и совпадёт полный путь. Дедупликация по содержимому работает отдельно.

**Если второй снимок не пришёл.** ID обложки уже доступен приложению, следующая строка карты не появится. В примере карта живёт в памяти. В рабочей миграции записывайте каждый ID в постоянный черновик внутри цикла и публикуйте его только после проверки комплекта. Пакет не откатывает сохранения, повторный запуск может создать новые записи.

### Когда нужны поля инфоблока

Для раздела «Стекло» нужны `PICTURE` и `DETAIL_PICTURE` из одного PNG. Для [обоих полей](examples/section.php) достаточно одного вызова `fromPath()` без промежуточного ID.

```php
#region local/migrations/import_filter.php
$image = $preparer->fromPath(absolutePath: __DIR__ . '/photos/filter/glass.png');
$fields = ['PICTURE' => $image, 'DETAIL_PICTURE' => $image];
$section = new CIBlockSection();
if (!$section->Update(ID: $sectionIds['glass'], arFields: $fields)) {
    throw new RuntimeException(message: $section->LAST_ERROR);
}
#endregion local/migrations/import_filter.php
```

Здесь модуль `iblock` загружен, `$sectionIds` содержит ID разделов по кодам. Обычный `CIBlockSection::Update()` исключает скалярные значения картинок. `CIBlockElement::Update()` вне специального режима документооборота отклоняет положительный ID в полях картинок. Для свойства типа «Файл» также нужен файловый массив. [Если остался только ID](examples/README.md#если-остался-только-id), массив можно получить через `CFile`.

Каждое поле сохраняется отдельно. При отказе `SaveForDB()` поле может исчезнуть из обновления, хотя `Update()` вернул `true`. Для критичной миграции перечитайте оба поля и сверьте их с ожидаемыми изображениями.

## Подключение

Когда пакет доступен в Composer-репозитории приложения, установите его в каталоге проекта.

```sh
composer require proand/bitrix-files
```

Добавьте [регистрацию сервисов](examples/bitrix/.settings_extra.php) в `services.value` файла `bitrix/.settings_extra.php`. Это конфигурация приложения, её хранят в Git. Сохраните остальные записи, поскольку дополнительная конфигурация заменяет одноимённую секцию целиком.

Фабрики из примера передают один `LocalFilePreparer` обоим сценариям. Чтобы проверять PNG и JPEG до 5 000 000 байт включительно, подключите `ext-fileinfo` и задайте политику в фабрике.

```php
#region Конфигурация сервисов
use Proand\Bitrix\Files\FilePolicy;
use Proand\Bitrix\Files\LocalFilePreparer;
use Proand\Bitrix\Files\LocalFileSaver;

$preparer = new LocalFilePreparer(
    policy: new FilePolicy(maxBytes: 5_000_000, allowedMimeTypes: ['image/png', 'image/jpeg']),
);
$saver = new LocalFileSaver(preparer: $preparer);
#endregion Конфигурация сервисов
```

Без политики `new LocalFilePreparer()` использует тип, полученный от ядра, без ограничения размера сверху. С политикой `type` определяется по содержимому через `finfo`. Политика сравнивает его с разрешённым списком и не устанавливает соответствие между расширением и MIME. Неверные параметры политики дают `InvalidArgumentException`, отсутствие расширения при её применении — `LogicException`.

Для Composer в `local/` подключите автозагрузчик до возврата конфигурации.

```php
#region bitrix/.settings.php
require_once __DIR__ . '/../local/vendor/autoload.php';
#endregion bitrix/.settings.php
```

`local/php_interface/init.php` оставьте тонкой точкой подключения. Он выполняется только с прологом в веб-запросе и скрипте с `prolog_before.php`. Для отдельной команды импорта загрузите Composer и инициализируйте ядро сайта до использования сервиса.

По умолчанию работает `NullLogger`. Для журнала приложения зарегистрируйте фабрику `constructor`, возвращающую `new LocalFileSaver(logger: $logger, preparer: $preparer)`. Событие `bitrix-files.import` содержит только этап `stage` и исход `outcome`, без путей, содержимого и персональных данных. Причина в `getPrevious()` может содержать путь.

## Совместимость

| Компонент | Версии и условия |
|---|---|
| PHP | `^8.3`, матрица 8.3 и 8.4 |
| Битрикс | Сигнатуры `MakeFileArray(path:, skipInternal:)` и `SaveFile(arFile:, strSavePath:, forceRandom:)`, сверены с main 26.150.0. Обновление полей и свойства сверено по коду iblock 25.300.0 |
| PSR-3 | Пакет поддерживает `psr/log` 1.1, 2.x и 3.x. Для указанного ядра предпочтительна 3.x. Проверьте совместимость сигнатур логгера приложения с ядром и порядок автозагрузки |
| Локальный источник | Абсолютный Unix-путь, например `/data/photos/01.png` |

## Безопасность

Путь и манифест задаёт приложение. Используйте защищённый каталог, недоступный для посторонней записи. Абсолютный путь не ограничен одним корнем. Компоненты `..`, симлинки, URL и потоки отклоняются. Для `subdir` разрешены сегменты из латинских букв, цифр, `_` и `-`, разделённые `/`, всего до 251 байта. Для `moduleId` предел 50 байт.

Загрузка из формы или API, права доступа, изменение размеров, перенос в облако и удаление старых файлов выходят за рамки сервиса. [Политика безопасности](SECURITY.md)

## Попробовать без Битрикса

В чистой копии пакета запустите команды из его корня.

```sh
composer install --no-dev
php examples/run.php
```

[Пример](examples/README.md) проверит пять снимков, сбой на второй фотографии новой партии и подготовку полей раздела, товара и свойства. Вместо записи на сайт используется заглушка `CFile`.
