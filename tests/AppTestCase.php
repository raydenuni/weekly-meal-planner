<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

use PDO;
use PHPUnit\Framework\TestCase;

/** Runs the real app behind PHP's built-in web server and talks to it over HTTP. */
abstract class AppTestCase extends TestCase
{
    protected const ROOT = __DIR__ . '/..';

    /** @var list<resource> */
    private array $servers = [];
    protected string $workDir;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/meal-planner-' . bin2hex(random_bytes(6));
        mkdir($this->workDir);
        $this->emptyDatabase();
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        array_map(unlink(...), glob($this->workDir . '/*'));
        rmdir($this->workDir);
    }

    /** @return array<string, mixed> */
    protected static function databaseSettings(): array
    {
        return [
            'host' => getenv('TEST_DB_HOST') ?: self::fail('Run the tests with bin/test.'),
            'port' => (int) getenv('TEST_DB_PORT'),
            'name' => getenv('TEST_DB_NAME'),
            'user' => getenv('TEST_DB_USER'),
            'password' => getenv('TEST_DB_PASSWORD'),
        ];
    }

    /** @param array<string, mixed> $database overrides for the database settings */
    protected function writeConfig(array $database = []): string
    {
        $path = $this->workDir . '/config-' . bin2hex(random_bytes(4)) . '.php';
        $config = ['database' => $database + self::databaseSettings()];
        file_put_contents($path, '<?php return ' . var_export($config, true) . ';');
        return $path;
    }

    /** Starts the app and returns its address. */
    protected function startApp(string $configPath): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $log = ['file', $this->workDir . '/server.log', 'a'];
        $server = proc_open(
            [PHP_BINARY, '-S', $address, '-t', self::ROOT . '/public', self::ROOT . '/public/index.php'],
            [['file', '/dev/null', 'r'], $log, $log],
            $pipes,
            null,
            ['MEAL_PLANNER_CONFIG' => $configPath] + getenv(),
        );
        $this->servers[] = $server;

        for ($i = 0; $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address")) {
                fclose($connection);
                return "http://$address";
            }
            usleep(50_000);
        }
        self::fail("The app didn't start: " . file_get_contents($this->workDir . '/server.log'));
    }

    /** @return array{status: int, body: string, headers: string} with HTML entities in the body decoded */
    protected function get(string $url): array
    {
        $body = file_get_contents($url, false, stream_context_create(['http' => ['ignore_errors' => true]]));
        preg_match('~^HTTP/\S+ (\d+)~', $http_response_header[0], $match);
        return ['status' => (int) $match[1], 'body' => html_entity_decode($body, ENT_QUOTES | ENT_HTML5), 'headers' => implode("\n", $http_response_header)];
    }

    /**
     * Runs one of the scripts in bin/.
     *
     * @param list<string> $arguments
     * @return array{exit: int, output: string}
     */
    protected function runCommand(string $name, array $arguments, string $configPath, string $input = ''): array
    {
        $process = proc_open(
            [PHP_BINARY, self::ROOT . "/bin/$name", ...$arguments],
            [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]],
            $pipes,
            null,
            ['MEAL_PLANNER_CONFIG' => $configPath] + getenv(),
        );
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        return ['exit' => proc_close($process), 'output' => $output];
    }

    protected static function database(): PDO
    {
        $s = self::databaseSettings();
        return new PDO("mysql:host={$s['host']};port={$s['port']};dbname={$s['name']}", $s['user'], $s['password']);
    }

    private function emptyDatabase(): void
    {
        $database = self::database();
        $database->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($database->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $database->exec("DROP TABLE `$table`");
        }
    }
}
