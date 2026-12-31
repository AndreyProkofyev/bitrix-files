<?php

declare(strict_types=1);

use Proand\Bitrix\Files\LocalFilePreparer;

#region local/migrations/photos/section.php
return static function (LocalFilePreparer $preparer, string $path): array {
    $image = $preparer->fromPath(absolutePath: $path, name: 'glass.png');

    return ['PICTURE' => $image, 'DETAIL_PICTURE' => $image];
};
#endregion local/migrations/photos/section.php
