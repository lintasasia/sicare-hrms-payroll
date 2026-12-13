<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Cli\ConsoleKernel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ConsoleKernelTest
 *
 * Menguji aplikasi CLI independen apps/cli dan keterhubungannya dengan packages/php-core.
 */
class ConsoleKernelTest extends TestCase
{
    #[Test]
    public function listCommand_displaysAllSupportedCommands(): void
    {
        $kernel = new ConsoleKernel();
        $res = $kernel->run(['sicare', 'list']);

        $this->assertSame(0, $res['exitCode']);
        foreach (array_keys($kernel->availableCommands()) as $cmd) {
            $this->assertStringContainsString($cmd, $res['output']);
        }
    }

    #[Test]
    public function healthCommand_reportsAppPathAndCoreReady(): void
    {
        $kernel = new ConsoleKernel();
        $res = $kernel->run(['sicare', 'health']);

        $this->assertSame(0, $res['exitCode']);
        $payload = json_decode($res['output'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($payload['app_exists'] ?? false);
        $this->assertTrue($payload['core_ready'] ?? false);
    }

    #[Test]
    public function unknownCommand_returnsExitCode1(): void
    {
        $kernel = new ConsoleKernel();
        $res = $kernel->run(['sicare', 'nonexistent-cmd']);

        $this->assertSame(1, $res['exitCode']);
        $this->assertStringContainsString('Unknown command', $res['output']);
    }

    #[Test]
    public function cliBinary_executesHealthCleanly(): void
    {
        $binPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'sicare';
        $this->assertFileExists($binPath);

        $out = [];
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($binPath) . ' health 2>&1', $out, $code);

        $this->assertSame(0, $code, implode("\n", $out));
    }
}
