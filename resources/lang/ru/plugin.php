<?php

declare(strict_types=1);

return [
    'title' => 'Монитор хранилища',
    'labels' => [
        'used' => 'Использовано',
        'total' => 'Всего',
        'free' => 'Свободно',
        'calculating' => 'Вычисление…',
    ],
    'errors' => [
        'disk_not_found' => 'Диск [:name] не найден.',
        'root_not_found' => 'Корневой путь не найден для диска [:name].',
        'invalid_path' => 'Путь [:path] не является допустимой директорией.',
        'path_required' => 'Для [:name] требуется указать путь.',
        'invalid_capacity' => 'Недопустимое значение ёмкости [:value]. Используйте байты или K/M/G/T/P, например 10G.',
        'bucket_not_found' => 'Имя бакета не найдено для диска [:name].',
        'r2_metrics_failed' => 'Не удалось получить метрики Cloudflare R2 для бакета [:bucket] (HTTP :status).',
        'r2_metrics_missing' => 'Метрики Cloudflare R2 для бакета [:bucket] пока недоступны.',
        'r2_not_configured' => 'Аналитика Cloudflare R2 не настроена; используется перечисление объектов бакета.',
    ],
];
