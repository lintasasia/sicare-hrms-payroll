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
 * Memverifikasi arsitektur multi-project PHP monorepo sesuai standar zero-one-group/monorepo:
 * - Multi-app di apps/* (sicare web portal, api M2M gateway, cli console runner)
 * - Shared libraries di packages/* (php-core Composer package & shared-config workspace package)
 * - Infrastruktur di infra/nginx yang mengarah ke multi-service (sicare + api)
 * - Kebersihan root & apps/sicare dari file boilerplate aaPanel, SQL usang, maupun folder kosong
 * - Setiap project di apps/*, infra/*, dan packages/* memiliki moon.yml v2 yang valid & graph dependsOn benar
 */
class MonorepoTopologyTest extends BaseTestCase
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
                "Entri legacy '{$entry}' tidak boleh ada di root workspace."
            );
        }
    }

    #[Test]
    public function sicareApp_containsCleanApplicationStructureWithoutBoilerplate(): void
    {
        $appRoot = self::root() . DIRECTORY_SEPARATOR . 'apps' . DIRECTORY_SEPARATOR . 'sicare';
        $requiredDirs = [
            'app/Controllers',
            'database/migrations',
            'docs',
            'public',
            'resources/views',
            'storage/secured_storage',
            'tests/Unit',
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
            $this->assertDirectoryExists($appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir));
        }
        foreach ($requiredFiles as $file) {
            $this->assertFileExists($appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
        }

        // Pastikan sisa boilerplate aaPanel, SQL usang, dan direktori kosong Laravel sudah dibersihkan
        $removedLegacy = [
            'public/index.html',
            'public/404.html',
            'public/502.html',
            'public/manifest.json',
            'sicare_db.sql',
            'database/schema.sql',
            'app/Console',
            'app/Exceptions',
            'app/Http',
            'app/Providers',
            'bootstrap',
            'config',
            'routes',
            'database/factories',
            'database/seeders',
            // Shared layers kini tinggal di packages/php-core
            'app/Config',
            'app/Models',
            'app/Services',
            'app/Session',
            'app/helpers.php',
        ];
        foreach ($removedLegacy as $removed) {
            $this->assertFileDoesNotExist(
                $appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $removed),
                "File/folder '{$removed}' seharusnya sudah dibersihkan atau dipindah ke packages/php-core."
            );
        }
    }

    /**
     * Daftar seluruh proyek dalam monorepo multi-project yang wajib memiliki moon.yml v2.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function monorepoProjectsProvider(): array
    {
        return [
            'apps/sicare'            => ['apps/sicare/moon.yml', 'sicare', 'application', 'backend'],
            'apps/api'               => ['apps/api/moon.yml', 'api', 'application', 'backend'],
            'apps/cli'               => ['apps/cli/moon.yml', 'cli', 'application', 'backend'],
            'packages/php-core'      => ['packages/php-core/moon.yml', 'php-core', 'library', 'backend'],
            'packages/shared-config' => ['packages/shared-config/moon.yml', 'shared-config', 'library', 'infrastructure'],
            'infra/nginx'            => ['infra/nginx/moon.yml', 'nginx', 'configuration', 'infrastructure'],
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
        $this->assertStringContainsString('https://moonrepo.dev/schemas/v2/project.json', $content);
        $this->assertMatchesRegularExpression("/^id:\s*'" . preg_quote($expectedId, '/') . "'\s*$/m", $content);
        $this->assertMatchesRegularExpression("/^layer:\s*" . preg_quote($expectedLayer, '/') . "\s*$/m", $content);
        $this->assertMatchesRegularExpression("/^stack:\s*" . preg_quote($expectedStack, '/') . "\s*$/m", $content);
        $this->assertMatchesRegularExpression("/^toolchains:\s*\R\s+default:\s*system\b/m", $content);
    }

    #[Test]
    public function phpApps_dependOnPhpCoreInBothMoonAndComposer(): void
    {
        foreach (['apps/sicare', 'apps/api', 'apps/cli'] as $appDir) {
            $moonYml = $this->read("{$appDir}/moon.yml");
            $this->assertMatchesRegularExpression('/^dependsOn:\s*\R\s*-\s*\'php-core\'/m', $moonYml);

            $composer = json_decode($this->read("{$appDir}/composer.json"), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('@dev', $composer['require']['sicare/core'] ?? null);
            $this->assertSame('../../packages/php-core', $composer['repositories'][0]['url'] ?? null);
        }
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
    public function nginxInfraConfig_routesWebAndApiInMultiProjectSetup(): void
    {
        $nginxConf = $this->read('infra/nginx/sicare.conf.example');

        $this->assertStringContainsString('/apps/sicare/public;', $nginxConf);
        $this->assertStringContainsString('upstream sicare_api_upstream', $nginxConf);
        $this->assertStringContainsString('location /api/v1/', $nginxConf);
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

        $serverPath = self::root() . DIRECTORY_SEPARATOR . 'server.php';
        $lintOut = [];
        $lintCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($serverPath) . ' 2>&1', $lintOut, $lintCode);
        $this->assertSame(0, $lintCode, 'server.php syntax error: ' . implode("\n", $lintOut));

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
    public function coreAndAppComposerAndPhpunit_configureAutoloadingCorrectly(): void
    {
        $coreComposer = json_decode($this->read('packages/php-core/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('sicare/core', $coreComposer['name'] ?? null);
        $this->assertSame('src/', $coreComposer['autoload']['psr-4']['App\\'] ?? null);
        $this->assertContains('src/helpers.php', $coreComposer['autoload']['files'] ?? []);

        $appComposer = json_decode($this->read('apps/sicare/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('sicare/app', $appComposer['name'] ?? null);
        $this->assertSame('app/', $appComposer['autoload']['psr-4']['App\\'] ?? null);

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
        $this->assertStringContainsString('apps/api', $readme);
        $this->assertStringContainsString('apps/cli', $readme);
        $this->assertStringContainsString('packages/php-core', $readme);
        $this->assertStringContainsString('packages/shared-config', $readme);
        $this->assertStringContainsString('compose.yaml', $readme);
        $this->assertStringContainsString('infra/nginx', $readme);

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
