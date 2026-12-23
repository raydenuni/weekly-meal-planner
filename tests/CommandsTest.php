<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** The commands the owner runs on the server: configure and migrate. */
final class CommandsTest extends AppTestCase
{
    protected const NEEDS_EMPTY_DATABASE = true;

    public function testMigrateAppliesEachChangeOnceAndIsSafeToRunTwice(): void
    {
        $config = $this->writeConfig();
        $folder = [__DIR__ . '/fixtures/migrations'];

        $first = $this->runCommand('migrate', $folder, $config);
        $second = $this->runCommand('migrate', $folder, $config);

        self::assertSame(0, $first['exit'], $first['output']);
        self::assertStringContainsString('002-add-example-row.sql', $first['output']);
        self::assertSame(0, $second['exit'], $second['output']);
        self::assertStringContainsString('up to date', $second['output']);
        self::assertSame(1, (int) self::database()->query('SELECT COUNT(*) FROM example')->fetchColumn());
    }

    public function testMigrateStopsAtAFailingChangeAndRemembersTheEarlierOnes(): void
    {
        $config = $this->writeConfig();
        $folder = [__DIR__ . '/fixtures/broken-migrations'];

        foreach ([1, 2] as $_) {
            $run = $this->runCommand('migrate', $folder, $config);
            self::assertSame(1, $run['exit'], $run['output']);
            self::assertStringContainsString('002-bad.sql', $run['output']);
        }
    }

    public function testTheAppsOwnMigrationsApplyToAnEmptyDatabase(): void
    {
        $run = $this->runCommand('migrate', [], $this->writeConfig());

        self::assertSame(0, $run['exit'], $run['output']);
    }

    public function testConfigureSavesWorkingSettingsThatOnlyTheOwnerCanRead(): void
    {
        $path = $this->workDir . '/new-config.php';
        $s = self::databaseSettings();
        $answers = implode("\n", ["{$s['host']}:{$s['port']}", $s['name'], $s['user'], $s['password']]) . "\n";

        $run = $this->runCommand('configure', [], $path, $answers);

        self::assertSame(0, $run['exit'], $run['output']);
        self::assertStringNotContainsString($s['password'], $run['output']);
        self::assertSame(0600, fileperms($path) & 0777);
        self::assertSame(0, $this->runCommand('migrate', [], $path)['exit']);
    }

    public function testConfigureKeepsTheOldSettingsWhenTheNewOnesDoNotWork(): void
    {
        $path = $this->writeConfig();
        $before = file_get_contents($path);
        $s = self::databaseSettings();
        $answers = implode("\n", ["{$s['host']}:{$s['port']}", $s['name'], $s['user'], "it's \$wrong"]) . "\n";

        $run = $this->runCommand('configure', [], $path, $answers);

        self::assertSame(1, $run['exit']);
        self::assertStringContainsString('Nothing was saved', $run['output']);
        self::assertStringNotContainsString('$wrong', $run['output']);
        self::assertSame($before, file_get_contents($path));
    }

    public function testSetPasswordRefusesPasswordsThatDoNotMatchOrAreTooShort(): void
    {
        $config = $this->writeConfig();
        $this->runCommand('migrate', [], $config);

        foreach (["long enough one\nlong enough two\n" => "don't match", "short\nshort\n" => 'at least 10'] as $input => $reason) {
            $run = $this->runCommand('set-password', [], $config, $input);
            self::assertSame(1, $run['exit']);
            self::assertStringContainsString($reason, $run['output']);
        }
    }
}
