<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Console;

use Beziworld\Apaczka\ApaczkaClient;
use Beziworld\Apaczka\Exceptions\ApaczkaException;
use Illuminate\Console\Command;

/**
 * Verifies the application credentials and the request signature with the read-only service structure method.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'apaczka:ping';

    /** @var string */
    protected $description = 'Check the Apaczka credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(ApaczkaClient::class);
            $structure = $client->serviceStructure();
        } catch (ApaczkaException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to Apaczka (%s): %d services available.',
            $client->config()->sandbox ? 'sandbox' : 'production',
            is_array($structure['services'] ?? null) ? count($structure['services']) : 0,
        ));

        return self::SUCCESS;
    }
}
