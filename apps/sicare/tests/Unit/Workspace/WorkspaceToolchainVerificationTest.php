<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Unit\BaseTestCase;

/**
 * WorkspaceToolchainVerificationTest
 *
 * Memverifikasi kelayakan toolchain Part 5 secara menyeluruh (end-to-end):
 * - Konfigurasi .npmrc (verify-deps-before-run=false) & skrip package.json strict
 * - Bebas artefak showcase zero-one-group (docsite, templates, degit.json, myorg)
 * - Unik ID & keutuhan graf dependsOn seluruh proyek apps/*, packages/*, infra/*
 * - Eksekusi langsung `pnpm format:check`, `pnpm lint:js`, dan `pnpm run cleanup:apps`
 * - Eksekusi langsung `apps/cli/bin/sicare` (list & health) serta smoke test `/api/v1/health`
 */
class WorkspaceToolchainVerificationTest extends BaseTestCase
{
    private static ?string $cachedRoot = null;

    private static function root(): string
    {
        if (self::$cachedRoot !== null) {
            return self::$cachedRoot;
        }

        $dir = __DIR__;
        while (true) {
            if (is_file($dir . DIRECTORY_SEPARATOR . '.moon' . DIRECTORY_SEPARATOR . 'workspace.yml')) {
                self::$cachedRoot = $dir;
                return $dir;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                throw new RuntimeException('Root workspace dengan .moon/workspace.yml tidak ditemukan.');
            }
            $dir = $parent;
        }
    }

    private function read(string $rel): string
    {
        $path = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $this->assertFileExists($path, "File tidak ditemukan: {$rel}");

        $content = file_get_contents($path);
        $this->assertIsString($content, "Gagal membaca file: {$rel}");

        return $content;
    }

    /**
     * Menjalankan perintah di root workspace dan mengembalikan [exitCode, output].
     *
     * @return array{exitCode: int, output: string}
     */
    private function runInRoot(string $command): array
    {
        $root = self::root();
        $cwd = getcwd();
        chdir($root);

        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);

        if ($cwd !== false) {
            chdir($cwd);
        }

        return [
            'exitCode' => $exitCode,
            'output'   => implode("\n", $output),
        ];
    }

    #[Test]
    public function pnpmWorkspaceAndScripts_supportOfflineWorkflowsAndStrictLinting(): void
    {
        $npmrc = $this->read('.npmrc');
        $this->assertMatchesRegularExpression('/^update-notifier=false$/m', $npmrc);

        $pnpmWorkspace = $this->read('pnpm-workspace.yaml');
        $this->assertMatchesRegularExpression('/^verifyDepsBeforeRun:\s*false$/m', $pnpmWorkspace);

        $pkg = json_decode($this->read('package.json'), true, 512, JSON_THROW_ON_ERROR);
        $scripts = $pkg['scripts'] ?? [];

        $this->assertSame('oxlint --deny-warnings .', $scripts['lint:js'] ?? null);
        $this->assertStringContainsString('--if-present', (string)($scripts['cleanup:apps'] ?? ''));

        foreach (['dev:web', 'dev:api', 'cli', 'test:core', 'test:api', 'test:cli', 'test:sicare'] as $script) {
            $this->assertArrayHasKey($script, $scripts, "Script '{$script}' wajib tersedia di package.json.");
        }
    }

    #[Test]
    public function activeWorkspaceConfigs_containZeroShowcaseLeftovers(): void
    {
        $targets = [
            '.oxfmtrc.json',
            '.oxlintrc.json',
            '.dockerignore',
            '.moon/toolchains.yml',
            'compose.yaml',
            '.github/workflows/ci.yml',
            'README.md',
        ];
        $forbiddenTokens = ['degit.json', 'docsite/', 'docsite/*', 'templates/*', 'infrastructure/*', 'myorg'];

        foreach ($targets as $rel) {
            $content = $this->read($rel);
            foreach ($forbiddenTokens as $token) {
                $this->assertStringNotContainsString(
                    $token,
                    $content,
                    "Konfigurasi aktif '{$rel}' masih mengandung sisa showcase '{$token}'."
                );
            }
        }
    }

    #[Test]
    public function moonProjects_haveUniqueIdsAndValidDependsOnReferences(): void
    {
        $root = self::root();
        $projectDirs = array_merge(
            glob($root . DIRECTORY_SEPARATOR . 'apps' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [],
            glob($root . DIRECTORY_SEPARATOR . 'packages' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [],
            glob($root . DIRECTORY_SEPARATOR . 'infra' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: []
        );

        $this->assertGreaterThanOrEqual(6, count($projectDirs));

        $projects = [];
        foreach ($projectDirs as $dir) {
            $moonPath = $dir . DIRECTORY_SEPARATOR . 'moon.yml';
            $this->assertFileExists($moonPath, "Proyek monorepo wajib memiliki moon.yml: {$dir}");

            $yml = file_get_contents($moonPath);
            $this->assertIsString($yml);

            $idMatched = preg_match('/^id:\s*[\'"]([a-z0-9-]+)[\'"]\s*$/m', $yml, $idMatch);
            $this->assertSame(1, $idMatched, "ID project tidak valid di {$moonPath}");

            $id = $idMatch[1];
            $this->assertArrayNotHasKey($id, $projects, "Duplikasi project ID '{$id}' terdeteksi.");
            $projects[$id] = $yml;
        }

        foreach ($projects as $id => $yml) {
            if (preg_match('/^dependsOn:\s*\R((?:\s+-\s*[\'"][^\'"]+[\'"]\R?)+)/m', $yml, $block)) {
                preg_match_all('/-\s*[\'"]([a-z0-9-]+)[\'"]/', $block[1], $depMatches);
                foreach ($depMatches[1] as $depId) {
                    $this->assertArrayHasKey(
                        $depId,
                        $projects,
                        "Project '{$id}' bergantung pada '{$depId}' yang tidak ada di workspace."
                    );
                    $this->assertNotSame($id, $depId, "Self-dependency terdeteksi pada project '{$id}'.");
                }
            }
        }
    }

    #[Test]
    public function pnpmScripts_formatCheckLintJsAndCleanupAppsPassCleanly(): void
    {
        $checkPnpm = $this->runInRoot('pnpm --version');
        if ($checkPnpm['exitCode'] !== 0) {
            $this->markTestSkipped('CLI pnpm tidak tersedia di PATH.');
        }

        foreach (['format:check', 'lint:js', 'run cleanup:apps'] as $subcommand) {
            $res = $this->runInRoot('pnpm ' . $subcommand);
            $this->assertSame(
                0,
                $res['exitCode'],
                "Perintah 'pnpm {$subcommand}' gagal:\n" . $res['output']
            );
        }
    }

    #[Test]
    public function cliRunnerAndApiHealthEndpoint_executeCleanlyWithCurrentPhp(): void
    {
        $php = escapeshellarg(PHP_BINARY);

        $cliList = $this->runInRoot($php . ' apps/cli/bin/sicare list');
        $this->assertSame(0, $cliList['exitCode'], $cliList['output']);
        $this->assertStringContainsString('health', $cliList['output']);
        $this->assertStringContainsString('migrate', $cliList['output']);

        $cliHealth = $this->runInRoot($php . ' apps/cli/bin/sicare health');
        $this->assertSame(0, $cliHealth['exitCode'], $cliHealth['output']);
        $this->assertStringContainsString('php_version', $cliHealth['output']);

        // Simulasi GET /api/v1/health via proc_open stdin (bebas masalah quoting cmd.exe vs bash)
        $apiScript = str_replace('\\', '/', self::root() . '/apps/api/public/index.php');
        $probeScript = sprintf(
            "<?php\nputenv('APP_ENV=testing');\n\$_ENV['APP_ENV'] = 'testing';\n\$_SERVER['REQUEST_METHOD'] = 'GET';\n\$_SERVER['REQUEST_URI'] = '/api/v1/health';\nrequire %s;\n",
            var_export($apiScript, true)
        );
        $proc = proc_open(
            [PHP_BINARY],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            self::root()
        );
        $this->assertIsResource($proc);
        fwrite($pipes[0], $probeScript);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $apiExitCode = proc_close($proc);

        $this->assertSame(0, $apiExitCode, (string)$stderr . (string)$stdout);

        $decoded = json_decode((string)$stdout, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($decoded['success'] ?? false);
        $this->assertSame('sicare-api', $decoded['service'] ?? null);
        $this->assertTrue($decoded['core_loaded'] ?? false);
    }
}
