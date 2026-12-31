<?php

declare(strict_types=1);

# local/migrations/update_section.php — одна картинка для анонса и детального изображения раздела «Стекло».

use Bitrix\Main\DI\ServiceLocator;

/** @var array<string, int> $sectionIds */

#region Section pictures
$preparer = ServiceLocator::getInstance()->get(id: 'catalog.file_preparer');
$image = $preparer->fromPath(absolutePath: __DIR__ . '/photos/filter/glass.png', name: 'glass.png');

# ID раздела миграция получает по символьному коду.
$section = new CIBlockSection();
if (!$section->Update(ID: $sectionIds['glass'], arFields: ['PICTURE' => $image, 'DETAIL_PICTURE' => $image])) {
    throw new RuntimeException(message: $section->LAST_ERROR);
}
#endregion Section pictures
