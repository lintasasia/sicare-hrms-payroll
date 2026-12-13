<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Unit\BaseTestCase;

/**
 * GitHubGovernanceTest
 *
 * Memverifikasi kelengkapan standar governance & CI/CD GitHub (.github/)
 * yang mengadopsi standar zero-one-group/monorepo untuk multi-project PHP monorepo siCare:
 * - PULL_REQUEST_TEMPLATE.md & ISSUE_TEMPLATE/{bug_report.md, feature_request.md}
 * - Composite action .github/setup-sdk/action.yml (PHP + Composer + pnpm + Node)
 * - Workflow cleanup.yml (cache retention mingguan dengan permissions minimal)
 * - Workflow ci.yml (oxfmt, oxlint, moon, compose validate, PR Conventional Commits, matrix PHPUnit)
 * - Preservasi deploy-stg.yml & deploy.yml existing untuk VPS self-hosted runners
 */
class GitHubGovernanceTest extends BaseTestCase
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
        $this->assertFileExists($path, "File GitHub governance tidak ditemukan: {$rel}");

        $content = file_get_contents($path);
        $this->assertIsString($content, "Gagal membaca file: {$rel}");

        return $content;
    }

    /**
     * Daftar berkas standar Part 4 di .github/.
     *
     * @return array<string, array{0: string}>
     */
    public static function governedFilesProvider(): array
    {
        $files = [
            '.github/PULL_REQUEST_TEMPLATE.md',
            '.github/ISSUE_TEMPLATE/bug_report.md',
            '.github/ISSUE_TEMPLATE/feature_request.md',
            '.github/setup-sdk/action.yml',
            '.github/workflows/cleanup.yml',
            '.github/workflows/ci.yml',
        ];

        $dataset = [];
        foreach ($files as $file) {
            $dataset[$file] = [$file];
        }

        return $dataset;
    }

    #[Test]
    #[DataProvider('governedFilesProvider')]
    public function githubGovernanceFiles_existUseLfAndTrailingNewline(string $relPath): void
    {
        $content = $this->read($relPath);

        $this->assertNotSame('', trim($content), "{$relPath} tidak boleh kosong.");
        $this->assertStringNotContainsString("\r\n", $content, "{$relPath} wajib memakai line ending LF.");
        $this->assertTrue(str_ends_with($content, "\n"), "{$relPath} wajib diakhiri newline.");
    }

    #[Test]
    public function pullRequestTemplate_coversWorkspaceProjectsChecklistAndConventions(): void
    {
        $template = $this->read('.github/PULL_REQUEST_TEMPLATE.md');

        $this->assertStringContainsString('## Description', $template);
        $this->assertStringContainsString('## Affected Workspace Projects', $template);
        $this->assertStringContainsString('## Type of change', $template);
        $this->assertStringContainsString('## Submission checklist', $template);
        $this->assertStringContainsString('Conventional Commits', $template);

        foreach (['packages/php-core', 'packages/shared-config', 'apps/sicare', 'apps/api', 'apps/cli'] as $project) {
            $this->assertStringContainsString($project, $template);
        }
    }

    #[Test]
    public function issueTemplates_haveValidFrontmatterAndMonorepoScopes(): void
    {
        $bugReport = $this->read('.github/ISSUE_TEMPLATE/bug_report.md');
        $this->assertMatchesRegularExpression('/\A---\nname:\s*Bug report\n/s', $bugReport);
        $this->assertStringContainsString('labels: bug', $bugReport);
        $this->assertStringContainsString('packages/php-core', $bugReport);
        $this->assertStringContainsString('apps/sicare', $bugReport);
        $this->assertStringContainsString('apps/api', $bugReport);
        $this->assertStringContainsString('apps/cli', $bugReport);

        $featureRequest = $this->read('.github/ISSUE_TEMPLATE/feature_request.md');
        $this->assertMatchesRegularExpression('/\A---\nname:\s*Feature request\n/s', $featureRequest);
        $this->assertStringContainsString('labels: enhancement', $featureRequest);
        $this->assertStringContainsString('apps/sicare', $featureRequest);
    }

    #[Test]
    public function setupSdkAction_configuresPhpComposerPnpmAndNodeSafely(): void
    {
        $action = $this->read('.github/setup-sdk/action.yml');

        $this->assertStringContainsString('https://json.schemastore.org/github-action.json', $action);
        $this->assertStringContainsString('using: composite', $action);
        $this->assertStringContainsString('shivammathur/setup-php@v2', $action);
        $this->assertStringContainsString('composer:v2', $action);
        $this->assertStringContainsString("hashFiles('**/composer.lock')", $action);
        $this->assertStringContainsString('pnpm/action-setup@v4', $action);
        $this->assertStringContainsString('actions/setup-node@v4', $action);

        // Pastikan pnpm/action-setup tidak menuliskan version hardcoded yang bentrok dengan packageManager di package.json
        $this->assertDoesNotMatchRegularExpression('/pnpm\/action-setup@v4\n\s+with:\n\s+version:/s', $action);

        $pnpmPos = strpos($action, 'pnpm/action-setup@v4');
        $nodePos = strpos($action, 'actions/setup-node@v4');
        $this->assertIsInt($pnpmPos);
        $this->assertIsInt($nodePos);
        $this->assertLessThan($nodePos, $pnpmPos, 'pnpm/action-setup harus berjalan sebelum actions/setup-node (cache: pnpm).');
    }

    #[Test]
    public function cleanupWorkflow_schedulesWeeklyCachePruneWithMinimalPermissions(): void
    {
        $cleanup = $this->read('.github/workflows/cleanup.yml');

        $this->assertStringContainsString('https://json.schemastore.org/github-workflow.json', $cleanup);
        $this->assertStringContainsString("cron: '0 0 * * 0'", $cleanup);
        $this->assertStringContainsString('workflow_dispatch:', $cleanup);
        $this->assertMatchesRegularExpression('/permissions:\s*\n\s*actions:\s*write/', $cleanup);
        $this->assertStringContainsString('getActionsCacheList', $cleanup);
        $this->assertStringContainsString('await github.rest.actions.deleteActionsCacheById', $cleanup);
    }

    #[Test]
    public function ciWorkflow_enforcesLeastPrivilegeWorkspaceChecksAndMultiProjectPhpMatrix(): void
    {
        $ci = $this->read('.github/workflows/ci.yml');
        $workspaceYml = $this->read('.moon/workspace.yml');

        $this->assertStringContainsString('https://json.schemastore.org/github-workflow.json', $ci);
        $this->assertMatchesRegularExpression('/permissions:\s*\n\s*contents:\s*read/', $ci);
        $this->assertStringContainsString('cancel-in-progress: true', $ci);

        foreach (['main', 'dev', 'stg', 'pro', 'monorepo'] as $branch) {
            $this->assertMatchesRegularExpression("/-\s*{$branch}\b/", $ci);
        }

        // Workspace quality checks
        $this->assertStringContainsString('pnpm install --frozen-lockfile', $ci);
        $this->assertStringContainsString('pnpm format:check', $ci);
        $this->assertStringContainsString('pnpm exec oxlint --deny-warnings .', $ci);
        $this->assertStringContainsString('pnpm exec moon toolchain info system', $ci);
        $this->assertStringContainsString('docker compose -f compose.yaml config -q', $ci);

        // PR Conventional Commits harus aman dari script injection (memakai env PR_TITLE) dan selaras dengan .moon/workspace.yml
        $this->assertStringContainsString('PR_TITLE: ${{ github.event.pull_request.title }}', $ci);
        $this->assertStringNotContainsString('echo "ERROR: Invalid PR title: ${{', $ci);

        $matchedMoonRegex = preg_match('/grep -qE "([^"]+)"/', $workspaceYml, $moonMatches);
        $this->assertSame(1, $matchedMoonRegex);
        $this->assertStringContainsString($moonMatches[1], $ci, 'Regex Conventional Commits pada CI harus sinkron dengan .moon/workspace.yml.');

        // Matrix PHP mencakup minimal 8.3 & 8.4 untuk semua 4 project PHP + foldernya benar-benar ada
        $this->assertStringContainsString("php: ['8.3', '8.4']", $ci);
        foreach (['packages/php-core', 'apps/api', 'apps/cli', 'apps/sicare'] as $dir) {
            $this->assertDirectoryExists(self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir));
            $this->assertStringContainsString("dir: {$dir}", $ci);
        }

        $this->assertStringContainsString('composer validate --no-check-publish --no-interaction', $ci);
        $this->assertStringContainsString('composer install --no-interaction --prefer-dist --no-progress', $ci);
        $this->assertStringContainsString('php vendor/bin/phpunit --testdox', $ci);
    }

    #[Test]
    public function existingDeploymentWorkflows_remainIntactForStagingAndProduction(): void
    {
        $deployStg = $this->read('.github/workflows/deploy-stg.yml');
        $deployProd = $this->read('.github/workflows/deploy.yml');

        $this->assertStringContainsString('stg', $deployStg);
        $this->assertStringContainsString('vps-stg', $deployStg);
        $this->assertStringContainsString('/opt/actions-runner/deploy-by-repo.sh', $deployStg);

        $this->assertStringContainsString('main', $deployProd);
        $this->assertStringContainsString('pro', $deployProd);
        $this->assertStringContainsString('vps-prod', $deployProd);
        $this->assertStringContainsString('/opt/actions-runner/deploy-by-repo.sh', $deployProd);
    }
}
