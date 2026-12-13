<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Unit\BaseTestCase;

/**
 * MonorepoTopologyTest
 *
 * Memverifikasi struktur topologi monorepo pasca-restrukturisasi (Part 2):
 * - Seluruh aplikasi siCare terisolasi bersih di dalam apps/sicare/ tanpa mencemari root
 * - Setiap project di apps/*, infra/*, dan packages/* memiliki moon.yml v2 yang valid
 * - Paket @sicare/shared-config sesuai standar pnpm workspace
 * - Konfigurasi infra/nginx/sicare.conf.example mengarah ke apps/sicare/public
 * - Root Web Compatibility Bridge (.htaccess, web.config, server.php) mengarah ke apps/sicare/public
 * - Autoloader Composer & konfigurasi PHPUnit di apps/sicare/ valid
 */
class MonorepoTopologyTest extends BaseTestCase
{
    private static ?string $cachedRoot = null;

    /**
     * Mencari root workspace monorepo dengan berjalan naik hingga menemukan .moon/workspace.yml.
     */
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

    /**
     * Membaca isi file relatif dari root workspace.
     */
    private function read(string $rel): string
    {
        $path = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $this->assertFileExists($path, "File wajib tidak ditemukan: {$rel}");

        $content = file_get_contents($path);
        $this->assertIsString($content, "Gagal membaca file: {$rel}");

        return $content;
    }

    #[Test]
    public function rootDirectory_noLongerContainsLegacyAppDirectories(): void
    {
        $root = self::root();
        $legacyEntries = [
            'app',
            'bootstrap',
            'config',
            'database',
            'docs',
            'public',
            'resources',
            'routes',
            'storage',
            'tests',
            'vendor',
            'composer.json',
            'composer.lock',
            'phpunit.xml',
            'nginx.conf.example',
            'changelog.json',
            'changelog.md',
            'changelog_compiler.php',
            'sicare_db.sql',
        ];

        foreach ($legacyEntries as $entry) {
            $this->assertFileDoesNotExist(
                $root . DIRECTORY_SEPARATOR . $entry,
                "Entri legacy '{$entry}' seharusnya sudah dipindahkan dari root ke apps/sicare/ atau infra/."
            );
        }
    }

    #[Test]
    public function sicareApp_containsAllRequiredApplicationFilesAndDirectories(): void
    {
        $appRoot = self::root() . DIRECTORY_SEPARATOR . 'apps' . DIRECTORY_SEPARATOR . 'sicare';
        $requiredDirs = [
            'app',
            'bootstrap',
            'config',
            'database',
            'docs',
            'public',
            'resources',
            'routes',
            'storage',
            'tests',
            'vendor',
        ];
        $requiredFiles = [
            'moon.yml',
            'composer.json',
            'composer.lock',
            'phpunit.xml',
            '.env.example',
            'changelog.json',
            'changelog.md',
            'changelog_compiler.php',
            'public/index.php',
            'vendor/autoload.php',
        ];

        foreach ($requiredDirs as $dir) {
            $this->assertDirectoryExists($appRoot . DIRECTORY_SEPARATOR . $dir, "Direktori apps/sicare/{$dir} wajib ada.");
        }
        foreach ($requiredFiles as $file) {
            $this->assertFileExists($appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
        }
    }

    /**
     * Daftar proyek monorepo yang wajib memiliki moon.yml v2.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function monorepoProjectsProvider(): array
    {
        return [
            'apps/sicare'            => ['apps/sicare/moon.yml', 'sicare', 'application', 'backend'],
            'infra/nginx'            => ['infra/nginx/moon.yml', 'nginx', 'configuration', 'infrastructure'],
            'packages/shared-config' => ['packages/shared-config/moon.yml', 'shared-config', 'library', 'infrastructure'],
        ];
    }

    #[Test]
    #[DataProvider('monorepoProjectsProvider')]
    public function workspaceProjects_haveValidMoonYmlWithUniqueIds(
        string $relPath,
        string $expectedId,
        string $expectedLayer,
        string $expectedStack
    ): void {
        $content = $this->read($relPath);

        $this->assertStringNotContainsString("\r\n", $content, "{$relPath} wajib memakai LF.");
        $this->assertTrue(str_ends_with($content, "\n"), "{$relPath} wajib diakhiri newline.");
        $this->assertStringContainsString("https://moonrepo.dev/schemas/v2/project.json", $content);
        $this->assertMatchesRegularExpression("/^id:\s*'" . preg_quote($expectedId, '/') . "'\s*$/m", $content);
        $this->assertMatchesRegularExpression("/^layer:\s*" . preg_quote($expectedLayer, '/') . "\s*$/m", $content);
        $this->assertMatchesRegularExpression("/^stack:\s*" . preg_quote($expectedStack, '/') . "\s*$/m", $content);
        $this->assertMatchesRegularExpression("/^toolchains:\s*\R\s+default:\s*system\b/m", $content);
    }

    #[Test]
    public function sicareMoonYml_declaresCompletePhpLifecycleTasks(): void
    {
        $moonYml = $this->read('apps/sicare/moon.yml');

        $expectedTasks = [
            'install',
            'dev',
            'start',
            'lint',
            'format',
            'check',
            'test',
            'migration-up',
            'export-checklogs',
            'changelog',
            'docker-build',
            'docker-run',
            'docker-shell',
        ];
        foreach ($expectedTasks as $task) {
            $this->assertMatchesRegularExpression(
                '/^\s{2}' . preg_quote($task, '/') . ':\s*$/m',
                $moonYml,
                "Task '{$task}' wajib tersedia di apps/sicare/moon.yml."
            );
        }

        $this->assertStringContainsString('php vendor/bin/phpunit', $moonYml);
        $this->assertStringContainsString('php database/update_schema.php', $moonYml);
    }

    #[Test]
    public function sharedConfigPackage_followsPnpmWorkspaceStandard(): void
    {
        $pkgRaw = $this->read('packages/shared-config/package.json');
        $pkg = json_decode($pkgRaw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('@sicare/shared-config', $pkg['name'] ?? null);
        $this->assertTrue($pkg['private'] ?? false);
        $this->assertArrayHasKey('lint', $pkg['scripts'] ?? []);
        $this->assertArrayHasKey('check', $pkg['scripts'] ?? []);

        $lockfile = $this->read('pnpm-lock.yaml');
        $this->assertStringContainsString('packages/shared-config', $lockfile);
    }

    #[Test]
    public function nginxInfraConfig_pointsDocumentRootToMonorepoPublicDir(): void
    {
        $nginxConf = $this->read('infra/nginx/sicare.conf.example');

        $this->assertStringContainsString('/apps/sicare/public;', $nginxConf);
        $this->assertStringContainsString('X-Frame-Options', $nginxConf);
        $this->assertStringContainsString('X-Content-Type-Options', $nginxConf);
        $this->assertStringContainsString('fastcgi_hide_header X-Powered-By;', $nginxConf);
        $this->assertStringContainsString('deny all;', $nginxConf);
    }

    #[Test]
    public function rootCompatibilityBridge_routesRequestsToAppsSicarePublic(): void
    {
        $htaccess = $this->read('.htaccess');
        $webConfig = $this->read('web.config');
        $serverPhp = $this->read('server.php');

        $this->assertStringContainsString('apps/sicare/public/$1', $htaccess);
        $this->assertStringContainsString('apps/sicare/public/{R:1}', $webConfig);
        $this->assertStringContainsString("'/apps/sicare/public'", $serverPhp);

        // Pastikan server.php valid sintaks PHP-nya dan mampu meresolusi aset statis dari apps/sicare/public
        $serverPath = self::root() . DIRECTORY_SEPARATOR . 'server.php';
        $lintOut = [];
        $lintCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($serverPath) . ' 2>&1', $lintOut, $lintCode);
        $this->assertSame(0, $lintCode, "server.php syntax error: " . implode("\n", $lintOut));

        $prevUri = $_SERVER['REQUEST_URI'] ?? null;
        try {
            $_SERVER['REQUEST_URI'] = '/js/landing-3d.js';
            $result = require $serverPath;
            $this->assertFalse($result, 'server.php wajib mengembalikan false untuk aset fisik di apps/sicare/public/.');
        } finally {
            if ($prevUri === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $prevUri;
            }
        }
    }

    #[Test]
    public function sicareComposerAndPhpunit_configureAutoloadingAndSuitesCorrectly(): void
    {
        $composer = json_decode($this->read('apps/sicare/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('sicare/app', $composer['name'] ?? null);
        $this->assertSame('app/', $composer['autoload']['psr-4']['App\\'] ?? null);
        $this->assertSame('tests/', $composer['autoload-dev']['psr-4']['Tests\\'] ?? null);
        $this->assertContains('app/helpers.php', $composer['autoload']['files'] ?? []);

        $phpunitXml = simplexml_load_string($this->read('apps/sicare/phpunit.xml'));
        $this->assertNotFalse($phpunitXml);
        $this->assertSame('vendor/autoload.php', (string)$phpunitXml['bootstrap']);
    }

    #[Test]
    public function unnecessaryReferenceDirectories_areCleanedUp(): void
    {
        $root = self::root();

        $this->assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'monorepo');
        $this->assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'scratch');
        $this->assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . '.env');

        $gitignore = $this->read('.gitignore');
        $pnpmWorkspace = $this->read('pnpm-workspace.yaml');
        $this->assertStringNotContainsString('/monorepo/', $gitignore);
        $this->assertStringNotContainsString('!monorepo/**', $pnpmWorkspace);
    }

    #[Test]
    public function rootReadme_documentsMonorepoStructureWithValidRelativeLinks(): void
    {
        $readme = $this->read('README.md');

        $this->assertStringNotContainsString("\r\n", $readme);
        $this->assertTrue(str_ends_with($readme, "\n"));
        $this->assertStringContainsString('apps/sicare', $readme);
        $this->assertStringContainsString('compose.yaml', $readme);
        $this->assertStringContainsString('infra/nginx', $readme);
        $this->assertStringContainsString('packages/shared-config', $readme);

        // Pastikan seluruh tautan relatif Markdown di README.md merujuk ke file yang benar-benar ada
        $matched = preg_match_all('/\]\((?!https?:\/\/|#)([^)]+)\)/', $readme, $matches);
        $this->assertGreaterThan(0, $matched, 'README.md wajib menyertakan tautan dokumentasi relatif.');

        $root = self::root();
        foreach ($matches[1] as $relLink) {
            $cleanRel = strtok($relLink, '#');
            $target = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string)$cleanRel);
            $this->assertFileExists($target, "Tautan relatif README.md tidak ditemukan: {$relLink}");
        }
    }
}
