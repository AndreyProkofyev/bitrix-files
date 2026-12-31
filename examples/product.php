<?php

declare(strict_types=1);

use Proand\Bitrix\Files\LocalFilePreparer;

#region local/migrations/photos/product.php
# Обложка и крупный план идут в поля, вид сбоку — в одиночное свойство типа «Файл».
return static function (LocalFilePreparer $preparer, string $directory): array {
    return [
        'fields' => [
            'PREVIEW_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/01.png', name: 'cover.png'),
            'DETAIL_PICTURE' => $preparer->fromPath(absolutePath: $directory . '/02.png'),
        ],
        'properties' => [
            'SIDE_VIEW' => [
                'VALUE' => $preparer->fromPath(absolutePath: $directory . '/03.png') + ['del' => ''],
                'DESCRIPTION' => 'Вид сбоку',
            ],
        ],
    ];
};
#endregion local/migrations/photos/product.php
