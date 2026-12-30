<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Calculators;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class R2Calculator extends BaseCalculator
{
    private const QUERY = <<<'GRAPHQL'
query R2Storage($accountTag: string!, $startDate: Time, $endDate: Time, $bucketName: string) {
    viewer {
        accounts(filter: {accountTag: $accountTag}) {
            r2StorageAdaptiveGroups(
                limit: 1
                filter: {
                    datetime_geq: $startDate
                    datetime_leq: $endDate
                    bucketName: $bucketName
                }
                orderBy: [datetimeHour_DESC]
            ) {
                max {
                    payloadSize
                    metadataSize
                    objectCount
                    uploadCount
                }
                dimensions {
                    datetimeHour
                }
            }
        }
    }
}
GRAPHQL;

    public function __construct(
        private readonly string $accountId,
        private readonly string $bucket,
        private readonly string $token,
        private readonly int $cacheTtl = 3600,
    ) {}

    public function getTotalSpace(): float
    {
        return 0.0;
    }

    public function getFreeSpace(): float
    {
        return 0.0;
    }

    public function getUsedSpace(): float
    {
        return (float) Cache::remember(
            "filament-storage-monitor:r2:{$this->accountId}:{$this->bucket}:used",
            $this->cacheTtl,
            fn (): float => $this->fetchUsedSpace(),
        );
    }

    private function bytes(mixed $value): float
    {
        return is_int($value) || is_float($value) ? (float) $value : 0.0;
    }

    private function fetchUsedSpace(): float
    {
        $response = Http::withToken($this->token)
            ->asJson()
            ->acceptJson()
            ->timeout(10)
            ->post('https://api.cloudflare.com/client/v4/graphql', [
                'query' => self::QUERY,
                'variables' => [
                    'accountTag' => $this->accountId,
                    'startDate' => now()->subDays(31)->toIso8601String(),
                    'endDate' => now()->toIso8601String(),
                    'bucketName' => $this->bucket,
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException(__('filament-storage-monitor::plugin.errors.r2_metrics_failed', [
                'bucket' => $this->bucket,
                'status' => $response->status(),
            ]));
        }

        $errors = $response->json('errors');

        if (is_array($errors) && $errors !== []) {
            throw new RuntimeException(__('filament-storage-monitor::plugin.errors.r2_metrics_missing', [
                'bucket' => $this->bucket,
            ]));
        }

        $max = $response->json('data.viewer.accounts.0.r2StorageAdaptiveGroups.0.max');

        if (! is_array($max)) {
            throw new RuntimeException(__('filament-storage-monitor::plugin.errors.r2_metrics_missing', [
                'bucket' => $this->bucket,
            ]));
        }

        return $this->bytes($max['payloadSize'] ?? null) + $this->bytes($max['metadataSize'] ?? null);
    }
}
