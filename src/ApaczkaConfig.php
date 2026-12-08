<?php

declare(strict_types=1);

namespace Beziworld\Apaczka;

use Beziworld\Apaczka\Exceptions\InvalidConfiguration;
use Beziworld\Apaczka\Support\RetryPolicy;

/**
 * Validated, immutable view of the "apaczka" configuration file.
 */
final readonly class ApaczkaConfig
{
    public const string PRODUCTION_URL = 'https://www.apaczka.pl/api/v2/';

    public const string SANDBOX_URL = 'https://panel-sandbox.apaczka.pl/api/v2/';

    public function __construct(
        public string $appId,
        #[\SensitiveParameter]
        public string $appSecret,
        public bool $sandbox = false,
        public int $timeout = 30,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(string $key): ?string => is_scalar($config[$key] ?? null) && trim((string) $config[$key]) !== '' ? trim((string) $config[$key]) : null;

        return new self(
            appId: $string('app_id') ?? throw InvalidConfiguration::missing('app_id', 'APACZKA_APP_ID'),
            appSecret: $string('app_secret') ?? throw InvalidConfiguration::missing('app_secret', 'APACZKA_APP_SECRET'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: is_string($channel = data_get($config, 'log.channel')) && trim($channel) !== '' ? trim($channel) : null,
        );
    }

    public function baseUrl(): string
    {
        return $this->sandbox ? self::SANDBOX_URL : self::PRODUCTION_URL;
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }
}
