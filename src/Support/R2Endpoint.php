<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Support;

final readonly class R2Endpoint
{
    public function __construct(
        public string $accountId,
        public ?string $jurisdiction,
    ) {}

    public static function fromUrl(string $url): ?self
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        if (! is_string($host)) {
            return null;
        }

        $host = strtolower($host);
        $labels = explode('.', $host);

        if (count($labels) < 4 || count($labels) > 5 || $labels[0] === '') {
            return null;
        }

        if (! str_ends_with($host, '.r2.cloudflarestorage.com')) {
            return null;
        }

        if (count($labels) === 5 && ! in_array($labels[1], ['eu', 'us', 'fedramp'], true)) {
            return null;
        }

        return new self($labels[0], count($labels) === 5 ? $labels[1] : null);
    }

    public function metricsBucket(string $bucket): string
    {
        return $this->jurisdiction === null ? $bucket : "{$this->jurisdiction}_{$bucket}";
    }
}
