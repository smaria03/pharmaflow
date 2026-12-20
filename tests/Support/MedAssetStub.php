<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Support;

use RuntimeException;

/** Starts tests/stub/medasset.php on a free local port for one test class (T2–T4 without the real MedAsset). */
final class MedAssetStub
{
    public const KEY = 'stub-key-for-tests-0123456789abcdef';

    /** @var resource|null */
    private static $process = null;
    private static int $port = 0;

    public static function start(): string
    {
        if (self::$process === null) {
            $socket = stream_socket_server('tcp://127.0.0.1:0');   // ask the OS for a free port
            if ($socket === false) {
                throw new RuntimeException('No free port for the MedAsset stub.');
            }
            self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
            fclose($socket);
            @unlink(self::stateFile());   // E2 replay state of an earlier run on the same port

            $router = dirname(__DIR__) . '/stub/medasset.php';
            $command = [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, $router];
            // several workers, so a slow (NEURO) answer never blocks the next test
            $env = ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv();
            $process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
            if (!is_resource($process)) {
                throw new RuntimeException('Cannot start the MedAsset stub.');
            }
            self::$process = $process;
            self::waitUntilListening();
        }
        return 'http://127.0.0.1:' . self::$port . '/api/v1';
    }

    public static function stop(): void
    {
        if (self::$process !== null) {
            // PHP_CLI_SERVER_WORKERS forks workers that outlive their parent: stop them first
            $pid = (int) proc_get_status(self::$process)['pid'];
            exec('pkill -TERM -P ' . $pid);
            proc_terminate(self::$process);
            proc_close(self::$process);
            self::$process = null;
        }
    }

    /**
     * E2 requests the stub received with this Idempotency-Key, oldest first (F4: the retry reuses the key).
     * @return list<array{key: string, equipment_code: string, reported_by: mixed, content_type: string, at: float}>
     */
    public static function attempts(string $idempotencyKey): array
    {
        return array_values(array_filter(self::allAttempts(), static fn (array $a): bool => $a['key'] === $idempotencyKey));
    }

    /** Every E2 request the stub received since it started. */
    public static function allAttempts(): array
    {
        $state = json_decode((string) @file_get_contents(self::stateFile()), true);
        return is_array($state) ? ($state['attempts'] ?? []) : [];
    }

    /** Same file as stub_state_file() in tests/stub/medasset-faults.php. */
    private static function stateFile(): string
    {
        return sys_get_temp_dir() . '/pharmaflow-medasset-stub-' . self::$port . '.json';
    }

    /** A local port with nothing listening on it: "MedAsset is down". */
    public static function deadUrl(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        return 'http://' . $name . '/api/v1';
    }

    private static function waitUntilListening(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $connection = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(100_000);
        }
        throw new RuntimeException('The MedAsset stub did not start.');
    }
}
