<?php

declare(strict_types=1);

use Proand\Bitrix\Files\LocalFileSaver;

#region local/migrations/photos/import.php
return static function (LocalFileSaver $saver, string $directory, array $photos): array {
    $save = static fn (string $name): int => $saver->saveFromPath(
        absolutePath: $directory . '/' . $name,
        subdir: 'iblock',
        moduleId: 'iblock',
    );

    $ids = ['main' => $save(name: $photos['main']), 'gallery' => []];
    foreach ($photos['gallery'] as $name) {
        $ids['gallery'][] = $save(name: $name);
    }

    return $ids;
};
#endregion local/migrations/photos/import.php
