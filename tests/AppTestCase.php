<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

use PDO;
use PHPUnit\Framework\TestCase;

/** Runs the real app behind PHP's built-in web server and talks to it over HTTP. */
abstract class AppTestCase extends TestCase
{
    protected const ROOT = __DIR__ . '/..';
    protected const PASSWORD = 'lentils and rice';

    /** @var list<resource> */
    private array $servers = [];
    protected string $workDir;
    protected string $config;
    /** Whether tests set up the tables themselves, so must start without any. Otherwise openApp() reuses them. */
    protected const NEEDS_EMPTY_DATABASE = false;
    /** Whether this worker's database has the app's own tables and no others. */
    private static bool $hasTables = false;

    /** @var array<string, mixed> settings besides the database */
    private array $settings = [];

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/meal-planner-' . bin2hex(random_bytes(6));
        mkdir($this->workDir);
        if (static::NEEDS_EMPTY_DATABASE) {
            $this->emptyDatabase();
        }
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
            // Tests run side by side, so each worker has its own database.
            'name' => getenv('TEST_DB_NAME') . '_' . (getenv('TEST_TOKEN') ?: '1'),
            'user' => getenv('TEST_DB_USER'),
            'password' => getenv('TEST_DB_PASSWORD'),
        ];
    }

    /** @param array<string, mixed> $database overrides for the database settings */
    protected function writeConfig(array $database = []): string
    {
        $path = $this->workDir . '/config-' . bin2hex(random_bytes(4)) . '.php';
        self::saveConfig($path, ['database' => $database + self::databaseSettings()] + $this->settings);
        return $path;
    }

    /** Starts the app with its tables created, the household password set and the clock stopped. */
    protected function openApp(): Browser
    {
        $this->config = $this->writeConfig();
        $this->setClock('2026-03-04 12:00');
        if (self::$hasTables) {
            self::emptyTables();
        } else {
            $this->emptyDatabase();
            $this->succeed($this->runCommand('migrate', [], $this->config));
            self::$hasTables = true;
        }
        $this->setPassword(self::PASSWORD);
        return new Browser($this->startApp($this->config));
    }

    protected function openAppSignedIn(): Browser
    {
        $browser = $this->openApp();
        $browser->post('/sign-in', ['password' => self::PASSWORD]);
        return $browser;
    }

    protected function setPassword(string $password): void
    {
        $this->succeed($this->runCommand('set-password', [], $this->config, "$password\n$password\n"));
    }

    /** Changes the time, in UTC, that the running app sees. */
    protected function setClock(string $now): void
    {
        $this->changeSettings(['clock' => $now]);
    }

    /** @param array<string, mixed> $settings added to, or replacing, the ones the running app uses */
    protected function changeSettings(array $settings): void
    {
        $this->settings = $settings + $this->settings;
        self::saveConfig($this->config, ['database' => self::databaseSettings()] + $this->settings);
    }

    /** @param array<string, mixed> $config */
    private static function saveConfig(string $path, array $config): void
    {
        file_put_contents($path, '<?php return ' . var_export($config, true) . ';');
    }

    /** @param array{exit: int, output: string} $run */
    private function succeed(array $run): void
    {
        self::assertSame(0, $run['exit'], $run['output']);
    }

    /** Starts the app and returns its address. */
    protected function startApp(string $configPath): string
    {
        return $this->startServer(
            ['-t', self::ROOT . '/public', self::ROOT . '/public/index.php'],
            ['MEAL_PLANNER_CONFIG' => $configPath],
            'server.log',
        );
    }

    /** Starts a server that stands in for Google and returns its address. */
    protected function startGoogle(): string
    {
        return $this->startServer(
            [__DIR__ . '/fixtures/fake-google.php'],
            ['FAKE_GOOGLE_DIR' => $this->workDir],
            'google.log',
        );
    }

    /**
     * @param list<string> $arguments for PHP's built-in server
     * @param array<string, string> $environment
     */
    private function startServer(array $arguments, array $environment, string $logName): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $log = ['file', "$this->workDir/$logName", 'a'];
        $server = proc_open(
            // Without the cache, a changed settings file is noticed at once.
            [PHP_BINARY, '-d', 'opcache.enable=0', '-S', $address, ...$arguments],
            [['file', '/dev/null', 'r'], $log, $log],
            $pipes,
            null,
            $environment + getenv(),
        );
        $this->servers[] = $server;

        for ($i = 0; $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address")) {
                fclose($connection);
                return "http://$address";
            }
            usleep(50_000);
        }
        self::fail("The server didn't start: " . file_get_contents("$this->workDir/$logName"));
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

    /** Runs SQL that later tests couldn't work with, so they start again from an empty database. */
    protected function breakTables(string $sql): void
    {
        self::$hasTables = false;
        self::database()->exec($sql);
    }

    private function emptyDatabase(): void
    {
        self::$hasTables = false;
        $s = self::databaseSettings();
        $server = new PDO("mysql:host={$s['host']};port={$s['port']}", $s['user'], $s['password']);
        $server->exec("DROP DATABASE IF EXISTS `{$s['name']}`");
        $server->exec("CREATE DATABASE `{$s['name']}` CHARACTER SET utf8mb4");
    }

    /** Much faster than creating the tables again for each test. */
    private static function emptyTables(): void
    {
        $database = self::database();
        $database->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($database->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if ($table !== 'schema_migrations' && $database->query("SELECT 1 FROM `$table` LIMIT 1")->fetchColumn()) {
                $database->exec("TRUNCATE TABLE `$table`");
            }
        }
    }
}
