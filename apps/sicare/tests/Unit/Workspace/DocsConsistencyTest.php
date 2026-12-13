<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Unit\BaseTestCase;

/**
 * DocsConsistencyTest
 *
 * Memverifikasi konsistensi dokumentasi teknis Part 6 di apps/sicare/docs/
 * dan file arsitektur di apps/sicare/:
 * - Seluruh tautan Markdown relatif mengarah ke file nyata (tanpa link absolut D:\ atau file:/// rusak)
 * - Bebas referensi file usang yang sudah dihapus (public/manifest.json, database/schema.sql, sicare_db.sql)
 * - Mencerminkan arsitektur multi-project PHP monorepo (packages/php-core, apps/sicare, apps/api, apps/cli)
 */
class DocsConsistencyTest extends BaseTestCase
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

    /**
     * Daftar dokumen teknis yang diverifikasi link dan formatnya.
     *
     * @return array<string, array{0: string}>
     */
    public static function technicalDocsProvider(): array
    {
        $docs = [
            'README.md',
            'apps/sicare/docs/README.md',
            'apps/sicare/docs/01-arsitektur-dan-alur-request.md',
            'apps/sicare/docs/02-menu-dan-rbac.md',
            'apps/sicare/docs/03-api-dan-integrasi-finance.md',
            'apps/sicare/docs/04-skema-database-dan-migrasi.md',
            'apps/sicare/docs/05-alur-bisnis-modul.md',
            'apps/sicare/docs/06-ringkasan-audit-keamanan-dan-perbaikan.md',
            'apps/sicare/layers.md',
            'apps/sicare/audit_report.md',
            'apps/sicare/unit_test.md',
        ];

        $dataset = [];
        foreach ($docs as $doc) {
            $dataset[$doc] = [$doc];
        }

        return $dataset;
    }

    #[Test]
    #[DataProvider('technicalDocsProvider')]
    public function documentationFiles_resolveAllRelativeLinksAndAvoidAbsoluteLocalUrls(string $relPath): void
    {
        $fullPath = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        $this->assertFileExists($fullPath);

        $content = file_get_contents($fullPath);
        $this->assertIsString($content);
        $this->assertNotSame('', trim($content));
        $this->assertStringNotContainsString('file:///', $content, "{$relPath} tidak boleh mengandung URL lokal file:///.");

        // Pastikan seluruh tautan relatif [label](target) menunjuk ke berkas/direktori yang valid
        preg_match_all('/\]\((?!https?:\/\/|#)([^)]+)\)/', $content, $matches);
        $docDir = dirname($fullPath);

        foreach ($matches[1] as $target) {
            $cleanTarget = strtok(trim($target), '#');
            if ($cleanTarget === false || $cleanTarget === '') {
                continue;
            }
            $resolved = $docDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanTarget);
            $this->assertFileExists($resolved, "Tautan relatif rusak di {$relPath}: '{$target}'");
        }
    }

    #[Test]
    #[DataProvider('technicalDocsProvider')]
    public function documentationFiles_doNotReferenceRemovedScaffoldArtifacts(string $relPath): void
    {
        $fullPath = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        $content = file_get_contents($fullPath);
        $this->assertIsString($content);

        foreach (['public/manifest.json', 'database/schema.sql', 'sicare_db.sql'] as $removedArtifact) {
            $this->assertStringNotContainsString(
                $removedArtifact,
                $content,
                "{$relPath} masih mereferensikan berkas yang sudah dihapus: {$removedArtifact}"
            );
        }
    }

    #[Test]
    public function updatedArchitectureDocs_documentSharedPhpCoreApiAndCliApps(): void
    {
        $root = self::root();

        $docsReadme = (string)file_get_contents($root . '/apps/sicare/docs/README.md');
        $this->assertStringContainsString('packages/php-core/src/', $docsReadme);
        $this->assertStringContainsString('apps/api', $docsReadme);
        $this->assertStringContainsString('apps/cli', $docsReadme);
        $this->assertStringContainsString('infra/nginx/', $docsReadme);

        $doc01 = (string)file_get_contents($root . '/apps/sicare/docs/01-arsitektur-dan-alur-request.md');
        $this->assertStringContainsString('sicare_app_path()', $doc01);
        $this->assertStringContainsString('packages/php-core/src/helpers.php', $doc01);

        $doc03 = (string)file_get_contents($root . '/apps/sicare/docs/03-api-dan-integrasi-finance.md');
        $this->assertStringContainsString('App\\Api\\ApiGateway', $doc03);
        $this->assertStringContainsString('packages/php-core/src/Services/FinanceApiService.php', $doc03);

        $doc04 = (string)file_get_contents($root . '/apps/sicare/docs/04-skema-database-dan-migrasi.md');
        $this->assertStringContainsString('php apps/cli/bin/sicare migrate', $doc04);
        $this->assertStringContainsString('packages/php-core/src/Config/SchemaHealer.php', $doc04);

        $layers = (string)file_get_contents($root . '/apps/sicare/layers.md');
        $this->assertStringContainsString('packages/php-core/src/Services/', $layers);
        $this->assertStringContainsString('packages/php-core/src/Models/', $layers);
        $this->assertStringContainsString('apps/sicare/public/manifest.php', $layers);

        $auditReport = (string)file_get_contents($root . '/apps/sicare/audit_report.md');
        $this->assertStringContainsString('packages/php-core/src/Models/', $auditReport);
        $this->assertStringContainsString('apps/api/', $auditReport);

        $unitTestDoc = (string)file_get_contents($root . '/apps/sicare/unit_test.md');
        $this->assertStringContainsString('DocsConsistencyTest', $unitTestDoc);
        $this->assertStringContainsString('WorkspaceToolchainVerificationTest', $unitTestDoc);
    }
}
