<?php

declare(strict_types=1);

use Proand\Bitrix\Files\LocalFileSaver;

#region bitrix/.settings_extra.php
return [
    'services' => [
        'value' => [
            'catalog.file_import' => ['className' => LocalFileSaver::class],
        ],
    ],
];
#endregion bitrix/.settings_extra.php
