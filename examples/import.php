<?php

declare(strict_types=1);

use Proand\Bitrix\Files\LocalFileSaver;

#region local/migrations/photos/import.php
# Сначала отдаём ID обложки, затем по одному ID на каждый ракурс в порядке витрины.
return static function (LocalFileSaver $saver, string $directory, array $photos): Generator {
    foreach ($photos as $slot => $name) {
        yield $slot => $saver->saveFromPath(
            absolutePath: $directory . '/' . $name,
            subdir: 'iblock',
            moduleId: 'iblock',
        );
    }
};
#endregion local/migrations/photos/import.php
