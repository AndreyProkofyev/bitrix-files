<?php

declare(strict_types=1);

use Bitrix\Main\DI\ServiceLocator;
use Proand\Bitrix\Files\FilePolicy;
use Proand\Bitrix\Files\LocalFilePreparer;
use Proand\Bitrix\Files\LocalFileSaver;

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
#endregion bitrix/.settings_extra.php
