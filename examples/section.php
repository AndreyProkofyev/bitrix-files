<?php

declare(strict_types=1);

#region local/migrations/photos/section.php
# Штатный API для двух полей раздела. Источник уже подготовлен миграцией.
return static function (string $path): array {
    $image = CFile::MakeFileArray(path: $path, skipInternal: true);
    if (!is_array(value: $image) || empty($image['name']) || empty($image['tmp_name']) || (int) ($image['size'] ?? 0) <= 0) {
        throw new RuntimeException(message: 'Не удалось подготовить изображение раздела.');
    }

    return ['PICTURE' => $image, 'DETAIL_PICTURE' => $image];
};
#endregion local/migrations/photos/section.php
