<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Unit\BaseTestCase;

/**
 * MonorepoWorkspaceStandardsTest
 *
 * Menguji secara mendalam kepatuhan fondasi monorepo siCare terhadap standar
 * zero-one-group/monorepo:
 * - Kelengkapan file konfigurasi workspace (Moonrepo, pnpm, Oxc, EditorConfig, VS Code, Docker)
 * - Konsistensi line ending LF dan struktur JSON valid
 * - Sinkronisasi catalog pnpm, Moonrepo toolchain, dan project globs
 * - Validasi regex hook commit-msg (Conventional Commits)
 * - Integritas aturan .gitignore (proteksi rahasia/storage vs source trackable) & .dockerignore
 * - Kepatuhan konfigurasi Oxlint/Oxfmt, EditorConfig, dan rekomendasi VS Code
 */
class MonorepoWorkspaceStandardsTest extends BaseTestCase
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
        $this->assertFileExists($path, "File workspace wajib tidak ditemukan: {$rel}");

        $content = file_get_contents($path);
        $this->assertIsString($content, "Gagal membaca file workspace: {$rel}");

        return $content;
    }

    /**
     * Membaca dan mendecode file JSON dari root workspace.
     *
     * @return array<string, mixed>
     */
    private function readJson(string $rel): array
    {
        $decoded = json_decode($this->read($rel), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * Mengambil baris aturan aktif (non-kosong, non-komentar) dari file ignore.
     *
     * @return list<string>
     */
    private function ruleLines(string $rel): array
    {
        $lines = preg_split('/\R/', $this->read($rel)) ?: [];
        $rules = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $rules[] = $trimmed;
        }

        return $rules;
    }

    /**
     * Mengekstrak regex validasi Conventional Commits dari hook commit-msg pada .moon/workspace.yml.
     */
    private function commitMsgPattern(): string
    {
        $workspaceYml = $this->read('.moon/workspace.yml');
        $matched = preg_match('/grep -qE "([^"]+)"/', $workspaceYml, $matches);
        $this->assertSame(1, $matched, 'Pola grep -qE untuk hook commit-msg harus tersedia di .moon/workspace.yml.');

        return '~' . $matches[1] . '~';
    }

    /**
     * Mem-parse .editorconfig menjadi struktur [section => [key => value]].
     *
     * @return array<string, array<string, string>>
     */
    private function parseEditorConfig(): array
    {
        $lines = preg_split('/\R/', $this->read('.editorconfig')) ?: [];
        $sections = ['' => []];
        $currentSection = '';

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, ';')) {
                continue;
            }
            if (preg_match('/^\[(.+)\]$/', $trimmed, $m)) {
                $currentSection = $m[1];
                if (!isset($sections[$currentSection])) {
                    $sections[$currentSection] = [];
                }
                continue;
            }
            if (str_contains($trimmed, '=')) {
                [$k, $v] = array_map('trim', explode('=', $trimmed, 2));
                $sections[$currentSection][strtolower($k)] = strtolower($v);
            }
        }

        return $sections;
    }

    /**
     * Mengambil nilai properti .editorconfig untuk ekstensi file tertentu.
     *
     * @param array<string, array<string, string>> $sections
     */
    private function editorConfigValue(array $sections, string $ext, string $key): ?string
    {
        $value = $sections['*'][$key] ?? null;
        $extRegex = '/(^|[{,.])' . preg_quote($ext, '/') . '([},]|$)/';

        foreach ($sections as $sectionName => $props) {
            if ($sectionName === '' || $sectionName === '*') {
                continue;
            }
            if (preg_match($extRegex, $sectionName) === 1 && array_key_exists($key, $props)) {
                $value = $props[$key];
            }
        }

        return $value;
    }

    /**
     * Mengeksekusi git check-ignore terhadap path tertentu (0 = ignored, 1 = trackable).
     */
    private function gitCheckIgnore(string $path): int
    {
        $root = self::root();
        if (!is_dir($root . DIRECTORY_SEPARATOR . '.git')) {
            $this->markTestSkipped('Direktori .git tidak tersedia di workspace.');
        }

        $gitCheckOut = [];
        $gitCheckCode = 0;
        exec('git --version 2>&1', $gitCheckOut, $gitCheckCode);
        if ($gitCheckCode !== 0) {
            $this->markTestSkipped('Binary git tidak tersedia di PATH.');
        }

        $cmd = sprintf(
            'git -c core.fsmonitor=false -C %s check-ignore -q --no-index -- %s 2>&1',
            escapeshellarg($root),
            escapeshellarg($path)
        );
        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        if ($exitCode > 1) {
            $this->fail(sprintf(
                "git check-ignore gagal untuk '%s' (exit %d): %s",
                $path,
                $exitCode,
                implode("\n", $output)
            ));
        }

        return $exitCode;
    }

    /**
     * Daftar seluruh file standar workspace yang wajib ada.
     *
     * @return array<string, array{0: string}>
     */
    public static function workspaceFilesProvider(): array
    {
        $files = [
            '.moon/workspace.yml',
            '.moon/toolchains.yml',
            '.moon/tasks/all.yml',
            'package.json',
            'pnpm-workspace.yaml',
            'pnpm-lock.yaml',
            '.npmrc',
            '.ncurc.json',
            '.editorconfig',
            '.oxlintrc.json',
            '.oxfmtrc.json',
            '.vscode/settings.json',
            '.vscode/extensions.json',
            '.gitattributes',
            '.gitignore',
            '.dockerignore',
        ];

        $dataset = [];
        foreach ($files as $file) {
            $dataset[$file] = [$file];
        }

        return $dataset;
    }

    /**
     * Daftar file JSON konfigurasi workspace.
     *
     * @return array<string, array{0: string}>
     */
    public static function jsonConfigsProvider(): array
    {
        return [
            'package.json'            => ['package.json'],
            '.oxlintrc.json'          => ['.oxlintrc.json'],
            '.oxfmtrc.json'           => ['.oxfmtrc.json'],
            '.ncurc.json'             => ['.ncurc.json'],
            '.vscode/settings.json'   => ['.vscode/settings.json'],
            '.vscode/extensions.json' => ['.vscode/extensions.json'],
        ];
    }

    /**
     * Contoh pesan commit yang valid menurut Conventional Commits.
     *
     * @return array<string, array{0: string}>
     */
    public static function validConventionalCommitsProvider(): array
    {
        return [
            'feat with scope'     => ['feat(auth): add google sso'],
            'fix without scope'   => ['fix: correct payroll rounding'],
            'breaking refactor'   => ['refactor(apps)!: move sicare into apps/sicare'],
            'docs update'         => ['docs: update readme'],
            'ci with scope'       => ['ci(github): add quality gate'],
            'revert commit'       => ['revert: revert "feat: x"'],
            'part 1 commit msg'   => ['chore(workspace): initialize moonrepo foundation, oxc tooling, and editor standards'],
        ];
    }

    /**
     * Contoh pesan commit yang harus ditolak hook commit-msg.
     *
     * @return array<string, array{0: string}>
     */
    public static function invalidConventionalCommitsProvider(): array
    {
        return [
            'plain description' => ['update readme'],
            'capitalized type'  => ['Feat: capitalized type'],
            'missing space'     => ['feat:missing space'],
            'unknown type'      => ['feature(auth): unknown type'],
            'empty scope'       => ['fix(): empty scope'],
            'wip'               => ['WIP'],
            'empty message'     => [''],
        ];
    }

    /**
     * Path sensitif atau generated yang wajib diabaikan oleh .gitignore.
     *
     * @return array<string, array{0: string}>
     */
    public static function ignoredPathsProvider(): array
    {
        $paths = [
            '.env',
            'apps/sicare/.env',
            '.env.production',
            'storage/secured_storage/ktp.jpg',
            'apps/sicare/storage/secured_storage/onboarding/npwp.pdf',
            'public/uploads/resumes/cv.pdf',
            'apps/sicare/public/uploads/receipts/nota.png',
            'node_modules/oxlint/package.json',
            'vendor/autoload.php',
            'apps/sicare/vendor/autoload.php',
            '.moon/cache/hashes.json',
            '.moon/hooks/pre-commit.sh',
            '.phpunit.result.cache',
            'storage/logs/app.log',
            'database/database.sqlite',
            '.vscode/tasks.json',
        ];

        $dataset = [];
        foreach ($paths as $path) {
            $dataset[$path] = [$path];
        }

        return $dataset;
    }

    /**
     * Path sumber/konfigurasi yang harus tetap dapat dilacak oleh Git.
     *
     * @return array<string, array{0: string}>
     */
    public static function trackablePathsProvider(): array
    {
        $paths = [
            '.env.example',
            'apps/sicare/.env.example',
            'storage/secured_storage/.gitkeep',
            'public/uploads/.htaccess',
            'public/uploads/.gitkeep',
            '.vscode/settings.json',
            '.vscode/extensions.json',
            '.moon/workspace.yml',
            '.moon/toolchains.yml',
            '.moon/tasks/all.yml',
            'package.json',
            'pnpm-workspace.yaml',
            'pnpm-lock.yaml',
            'composer.json',
            'composer.lock',
            'app/Controllers/AuthController.php',
            'apps/sicare/app/Controllers/AuthController.php',
            'public/index.php',
            'resources/views/layouts/app.php',
            'database/update_schema.php',
            'public/js/landing-3d.js',
            'public/.well-known/acme-challenge/.gitkeep',
        ];

        $dataset = [];
        foreach ($paths as $path) {
            $dataset[$path] = [$path];
        }

        return $dataset;
    }

    #[Test]
    #[DataProvider('workspaceFilesProvider')]
    public function workspaceFile_exists(string $rel): void
    {
        $path = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $this->assertFileExists($path);
    }

    #[Test]
    #[DataProvider('workspaceFilesProvider')]
    public function workspaceFile_usesLfAndFinalNewline(string $rel): void
    {
        $content = $this->read($rel);
        $this->assertStringNotContainsString("\r\n", $content, "{$rel} tidak boleh mengandung CRLF.");
        $this->assertTrue(str_ends_with($content, "\n"), "{$rel} wajib diakhiri newline (LF).");
    }

    #[Test]
    #[DataProvider('jsonConfigsProvider')]
    public function jsonConfig_isValidJson(string $rel): void
    {
        $decoded = $this->readJson($rel);
        $this->assertNotEmpty($decoded);
    }

    #[Test]
    public function rootPackageJson_followsMonorepoStandard(): void
    {
        $pkg = $this->readJson('package.json');

        $this->assertSame('sicare', $pkg['name'] ?? null);
        $this->assertTrue($pkg['private'] ?? false);
        $this->assertMatchesRegularExpression('/^pnpm@\d+\.\d+\.\d+$/', (string)($pkg['packageManager'] ?? ''));

        $scripts = $pkg['scripts'] ?? [];
        $this->assertIsArray($scripts);
        $this->assertSame('moon setup', $scripts['prepare'] ?? null);

        $requiredScripts = [
            'lint',
            'check',
            'test',
            'format',
            'format:check',
            'compose:up',
            'compose:down',
            'compose:cleanup',
            'cleanup',
            'reinstall',
            'update-deps',
        ];
        foreach ($requiredScripts as $scriptName) {
            $this->assertArrayHasKey($scriptName, $scripts, "Script '{$scriptName}' wajib ada di package.json.");
        }

        $devDeps = $pkg['devDependencies'] ?? [];
        foreach (['@moonrepo/cli', 'oxlint', 'oxfmt', 'npm-check-updates'] as $dep) {
            $this->assertSame('catalog:', $devDeps[$dep] ?? null, "Dependency '{$dep}' wajib menggunakan 'catalog:'.");
        }
    }

    #[Test]
    public function catalogDependencies_areDeclaredInPnpmWorkspace(): void
    {
        $workspaceYaml = $this->read('pnpm-workspace.yaml');
        $this->assertMatchesRegularExpression('/^\s*-\s*[\'"]?apps\/\*[\'"]?\s*$/m', $workspaceYaml);
        $this->assertMatchesRegularExpression('/^\s*-\s*[\'"]?packages\/\*[\'"]?\s*$/m', $workspaceYaml);

        $matched = preg_match('/^catalog:\s*\R((?:[ \t]+.*\R?)+)/m', $workspaceYaml, $m);
        $this->assertSame(1, $matched, 'Blok catalog: wajib dideklarasikan di pnpm-workspace.yaml.');
        $catalogBlock = $m[1];

        $pkg = $this->readJson('package.json');
        $allDeps = array_merge($pkg['dependencies'] ?? [], $pkg['devDependencies'] ?? []);

        foreach ($allDeps as $name => $version) {
            if ($version === 'catalog:') {
                $pattern = '/^\s+[\'"]?' . preg_quote((string)$name, '/') . '[\'"]?\s*:\s*\S+/m';
                $this->assertMatchesRegularExpression(
                    $pattern,
                    $catalogBlock,
                    "Package '{$name}' memakai catalog: di package.json namun belum ada di pnpm-workspace.yaml."
                );
            }
        }
    }

    #[Test]
    public function moonWorkspace_configuresGithubVcsAndProjectGlobs(): void
    {
        $workspaceYml = $this->read('.moon/workspace.yml');

        $this->assertMatchesRegularExpression('/^\s+client:\s*git\b/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s+provider:\s*github\b/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s+defaultBranch:\s*main\b/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s+sync:\s*true\b/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^telemetry:\s*false\b/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s+pre-commit:/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s+commit-msg:/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s*-\s*[\'"]apps\/\*[\'"]/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s*-\s*[\'"]infra\/\*[\'"]/m', $workspaceYml);
        $this->assertMatchesRegularExpression('/^\s*-\s*[\'"]packages\/\*[\'"]/m', $workspaceYml);
    }

    #[Test]
    public function moonToolchains_pinPnpmConsistentWithPackageJson(): void
    {
        $toolchainsYml = $this->read('.moon/toolchains.yml');
        $pkg = $this->readJson('package.json');

        $this->assertMatchesRegularExpression('/^node:/m', $toolchainsYml);
        $this->assertMatchesRegularExpression('/^\s+packageManager:\s*pnpm\b/m', $toolchainsYml);

        $matched = preg_match('/^pnpm:\s*\R\s+version:\s*[\'"]?([\d.]+)[\'"]?/m', $toolchainsYml, $m);
        $this->assertSame(1, $matched, 'Versi pnpm wajib dipin di .moon/toolchains.yml.');
        $this->assertSame($pkg['packageManager'] ?? null, 'pnpm@' . $m[1]);
    }

    #[Test]
    public function commitMsgHook_coversAllConventionalTypes(): void
    {
        $pattern = $this->commitMsgPattern();
        $types = ['feat', 'fix', 'chore', 'docs', 'style', 'refactor', 'perf', 'test', 'build', 'ci', 'revert'];

        foreach ($types as $type) {
            $this->assertMatchesRegularExpression($pattern, "{$type}: sample");
        }
    }

    #[Test]
    #[DataProvider('validConventionalCommitsProvider')]
    public function commitMsgHook_acceptsConventionalCommit(string $message): void
    {
        $this->assertMatchesRegularExpression($this->commitMsgPattern(), $message);
    }

    #[Test]
    #[DataProvider('invalidConventionalCommitsProvider')]
    public function commitMsgHook_rejectsNonConventionalCommit(string $message): void
    {
        $this->assertDoesNotMatchRegularExpression($this->commitMsgPattern(), $message);
    }

    #[Test]
    public function editorConfig_definesConsistentFormatting(): void
    {
        $sections = $this->parseEditorConfig();

        $this->assertSame('true', $sections['']['root'] ?? null);
        $this->assertSame('utf-8', $sections['*']['charset'] ?? null);
        $this->assertSame('lf', $sections['*']['end_of_line'] ?? null);
        $this->assertSame('space', $sections['*']['indent_style'] ?? null);
        $this->assertSame('4', $sections['*']['indent_size'] ?? null);

        $this->assertSame('4', $this->editorConfigValue($sections, 'php', 'indent_size'));
        $this->assertSame('2', $this->editorConfigValue($sections, 'js', 'indent_size'));
        $this->assertSame('2', $this->editorConfigValue($sections, 'yml', 'indent_size'));
        $this->assertSame('false', $this->editorConfigValue($sections, 'md', 'trim_trailing_whitespace'));
    }

    #[Test]
    public function gitignore_hasNoDuplicateRules(): void
    {
        $rules = $this->ruleLines('.gitignore');
        $unique = array_unique($rules);
        $duplicates = array_values(array_diff_assoc($rules, $unique));

        $this->assertSame([], $duplicates, 'Ditemukan aturan duplikat di .gitignore: ' . implode(', ', $duplicates));
    }

    #[Test]
    public function gitignore_declaresMandatoryRules(): void
    {
        $rules = $this->ruleLines('.gitignore');
        $mandatory = [
            '.env*',
            '!.env.example',
            'vendor/',
            'node_modules',
            '.moon/cache',
            '.moon/docker',
            '.moon/hooks',
            '**/storage/secured_storage/*',
            '!**/storage/secured_storage/.gitkeep',
            '**/public/uploads/*',
            '!**/public/uploads/.htaccess',
            '.phpunit.result.cache',
        ];

        foreach ($mandatory as $rule) {
            $this->assertContains($rule, $rules, "Aturan wajib '{$rule}' tidak ditemukan di .gitignore.");
        }
    }

    #[Test]
    #[DataProvider('ignoredPathsProvider')]
    public function gitignore_ignoresSensitiveOrGeneratedPath(string $path): void
    {
        $this->assertSame(0, $this->gitCheckIgnore($path), "Path '{$path}' seharusnya diabaikan oleh .gitignore.");
    }

    #[Test]
    #[DataProvider('trackablePathsProvider')]
    public function gitignore_keepsSourcePathTrackable(string $path): void
    {
        $this->assertSame(1, $this->gitCheckIgnore($path), "Path '{$path}' tidak boleh terblokir oleh .gitignore.");
    }

    #[Test]
    public function dockerignore_excludesSecretsVcsAndPrivateData(): void
    {
        $rules = $this->ruleLines('.dockerignore');

        $required = [
            '.env',
            '.env.*',
            '!.env.example',
            '.git',
            'node_modules',
            '.moon/cache',
            '.moon/docker',
            'vendor/',
            '**/storage/secured_storage/*',
            '**/public/uploads/*',
        ];
        foreach ($required as $rule) {
            $this->assertContains($rule, $rules, "Aturan '{$rule}' wajib ada di .dockerignore.");
        }

        $forbidden = [
            'app',
            'app/',
            'apps',
            'apps/',
            'public',
            'public/',
            'resources',
            'resources/',
            'database',
            'database/',
            'composer.json',
            'composer.lock',
        ];
        foreach ($forbidden as $rule) {
            $this->assertNotContains($rule, $rules, "Direktori/file aplikasi '{$rule}' tidak boleh masuk .dockerignore.");
        }
    }

    #[Test]
    public function oxcConfigs_ignoreVendorAndPrivatePaths(): void
    {
        $oxlint = $this->readJson('.oxlintrc.json');
        $oxfmt = $this->readJson('.oxfmtrc.json');
        $sections = $this->parseEditorConfig();

        $requiredIgnores = ['**/vendor/*', '**/node_modules/*', '**/storage/*', '**/public/uploads/*'];
        foreach ($requiredIgnores as $pattern) {
            $this->assertContains($pattern, $oxlint['ignorePatterns'] ?? [], ".oxlintrc.json wajib mengabaikan {$pattern}.");
            $this->assertContains($pattern, $oxfmt['ignorePatterns'] ?? [], ".oxfmtrc.json wajib mengabaikan {$pattern}.");
        }

        $this->assertSame((int)($sections['*']['max_line_length'] ?? 0), $oxfmt['printWidth'] ?? null);
        $this->assertSame((int)($sections['*']['indent_size'] ?? 0), $oxfmt['tabWidth'] ?? null);
        $this->assertSame('error', $oxlint['categories']['correctness'] ?? null);
    }

    #[Test]
    public function vscode_recommendsWorkspaceTooling(): void
    {
        $extensions = $this->readJson('.vscode/extensions.json');
        $settings = $this->readJson('.vscode/settings.json');

        $recs = $extensions['recommendations'] ?? [];
        $requiredRecs = [
            'oxc.oxc-vscode',
            'EditorConfig.EditorConfig',
            'bmewburn.vscode-intelephense-client',
            'moonrepo.moon-console',
            'docker.docker',
        ];
        foreach ($requiredRecs as $ext) {
            $this->assertContains($ext, $recs, "Ekstensi '{$ext}' wajib direkomendasikan di .vscode/extensions.json.");
        }

        $this->assertArrayHasKey('[php]', $settings);
        $this->assertSame('oxc.oxc-vscode', $settings['editor.defaultFormatter'] ?? null);
    }

    #[Test]
    public function moonGlobalTasks_defineInheritableTasks(): void
    {
        $tasksYml = $this->read('.moon/tasks/all.yml');

        $this->assertMatchesRegularExpression('/^tasks:\s*$/m', $tasksYml);
        $this->assertMatchesRegularExpression('/^\s{2}env:\s*$/m', $tasksYml);
        $this->assertMatchesRegularExpression('/^\s{2}docker-images:\s*$/m', $tasksYml);
    }

    #[Test]
    public function gitattributes_enforcesLfLineEndings(): void
    {
        $gitattributes = $this->read('.gitattributes');

        $this->assertStringContainsString('* text=auto eol=lf', $gitattributes);
    }

    #[Test]
    public function monorepoSkeletonDirectories_exist(): void
    {
        $root = self::root();

        foreach (['apps', 'packages', 'infra'] as $dir) {
            $this->assertDirectoryExists(
                $root . DIRECTORY_SEPARATOR . $dir,
                "Direktori monorepo '{$dir}/' wajib tersedia di workspace root."
            );
        }
    }

    #[Test]
    public function vendorDirectory_isNotTrackedInGitIndex(): void
    {
        $root = self::root();
        if (!is_dir($root . DIRECTORY_SEPARATOR . '.git')) {
            $this->markTestSkipped('Direktori .git tidak tersedia di workspace.');
        }

        $cmd = sprintf(
            'git -c core.fsmonitor=false -C %s ls-files vendor 2>&1',
            escapeshellarg($root)
        );
        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        $this->assertSame(0, $exitCode, 'git ls-files vendor gagal dijalankan.');
        $this->assertSame([], array_values(array_filter($output)), 'Direktori vendor/ tidak boleh ter-track di Git index.');
    }

    /**
     * Mengembalikan path executable CLI di node_modules/.bin secara lintas OS (Windows/POSIX).
     */
    private function resolveNodeBin(string $bin): ?string
    {
        $binDir = self::root() . DIRECTORY_SEPARATOR . 'node_modules' . DIRECTORY_SEPARATOR . '.bin';
        $candidates = PHP_OS_FAMILY === 'Windows'
            ? [$bin . '.cmd', $bin]
            : [$bin];

        foreach ($candidates as $candidate) {
            $full = $binDir . DIRECTORY_SEPARATOR . $candidate;
            if (is_file($full)) {
                return $full;
            }
        }

        return null;
    }

    /**
     * Menjalankan binary CLI di root workspace dan mengembalikan exit code serta output.
     *
     * @return array{exitCode: int, output: string}
     */
    private function runWorkspaceBin(string $binPath, string $args): array
    {
        $root = self::root();
        $cwd = getcwd();
        chdir($root);

        $output = [];
        $exitCode = 0;
        exec(escapeshellarg($binPath) . ' ' . $args . ' 2>&1', $output, $exitCode);

        if ($cwd !== false) {
            chdir($cwd);
        }

        return [
            'exitCode' => $exitCode,
            'output'   => implode("\n", $output),
        ];
    }

    /**
     * Memastikan pnpm-lock.yaml mengunci seluruh devDependencies catalog yang dipakai root workspace.
     */
    #[Test]
    public function pnpmLockfile_locksAllCatalogDevDependencies(): void
    {
        $lockfile = $this->read('pnpm-lock.yaml');

        foreach (['@moonrepo/cli', 'oxlint', 'oxfmt', 'npm-check-updates'] as $pkg) {
            $this->assertStringContainsString(
                $pkg,
                $lockfile,
                "Paket '{$pkg}' wajib terkunci di pnpm-lock.yaml."
            );
        }
    }

    /**
     * Memastikan indentasi YAML dan HTML pada .oxfmtrc.json selaras dengan .editorconfig (2 spasi).
     */
    #[Test]
    public function oxfmtAndEditorConfig_alignYamlAndHtmlIndentation(): void
    {
        $oxfmt = $this->readJson('.oxfmtrc.json');
        $sections = $this->parseEditorConfig();

        $this->assertSame('2', $this->editorConfigValue($sections, 'yml', 'indent_size'));
        $this->assertSame('2', $this->editorConfigValue($sections, 'yaml', 'indent_size'));
        $this->assertSame('2', $this->editorConfigValue($sections, 'html', 'indent_size'));

        $matchedYamlHtmlOverride = false;
        foreach ($oxfmt['overrides'] ?? [] as $override) {
            $files = $override['files'] ?? [];
            $tabWidth = $override['options']['tabWidth'] ?? null;
            if (
                in_array('*.yml', $files, true)
                && in_array('*.yaml', $files, true)
                && in_array('*.html', $files, true)
                && $tabWidth === 2
            ) {
                $matchedYamlHtmlOverride = true;
                break;
            }
        }

        $this->assertTrue(
            $matchedYamlHtmlOverride,
            '.oxfmtrc.json wajib memiliki override tabWidth=2 untuk *.yml, *.yaml, dan *.html.'
        );
    }

    /**
     * Menjalankan oxfmt --check . secara langsung pada seluruh workspace.
     */
    #[Test]
    public function liveOxfmtCheck_passesAcrossEntireWorkspace(): void
    {
        $bin = $this->resolveNodeBin('oxfmt');
        if ($bin === null) {
            $this->markTestSkipped('Binary node_modules/.bin/oxfmt belum terpasang.');
        }

        $res = $this->runWorkspaceBin($bin, '--check .');
        $this->assertSame(
            0,
            $res['exitCode'],
            "oxfmt --check . menemukan file tidak terformat:\n" . $res['output']
        );
    }

    /**
     * Menjalankan oxlint --deny-warnings . dan memastikan 0 error serta 0 warning.
     */
    #[Test]
    public function liveOxlintCheck_passesWithZeroWarningsAndZeroErrors(): void
    {
        $bin = $this->resolveNodeBin('oxlint');
        if ($bin === null) {
            $this->markTestSkipped('Binary node_modules/.bin/oxlint belum terpasang.');
        }

        $res = $this->runWorkspaceBin($bin, '--deny-warnings .');
        $this->assertSame(
            0,
            $res['exitCode'],
            "oxlint --deny-warnings . gagal:\n" . $res['output']
        );
    }

    /**
     * Memastikan moon CLI mampu mem-parse konfigurasi .moon/*.yml dan memuat toolchain system.
     */
    #[Test]
    public function liveMoonCli_parsesWorkspaceAndLoadsSystemToolchain(): void
    {
        $bin = $this->resolveNodeBin('moon');
        if ($bin === null) {
            $this->markTestSkipped('Binary node_modules/.bin/moon belum terpasang.');
        }

        $res = $this->runWorkspaceBin($bin, 'toolchain info system');
        $this->assertSame(
            0,
            $res['exitCode'],
            "moon toolchain info system gagal:\n" . $res['output']
        );
        $this->assertStringContainsString('ID: system', $res['output']);
    }

    /**
     * Memastikan seluruh file PHP pada codebase multi-project (apps/* dan packages/*) bebas syntax error.
     */
    #[Test]
    public function phpCodebase_hasZeroSyntaxErrors(): void
    {
        $root = self::root();
        $scanDirs = [
            $root . '/packages/php-core/src',
            $root . '/packages/php-core/tests',
            $root . '/apps/sicare/app',
            $root . '/apps/sicare/public',
            $root . '/apps/sicare/database',
            $root . '/apps/sicare/tests',
            $root . '/apps/api/src',
            $root . '/apps/api/public',
            $root . '/apps/api/tests',
            $root . '/apps/cli/src',
            $root . '/apps/cli/bin',
            $root . '/apps/cli/tests',
        ];
        $errors = [];

        foreach ($scanDirs as $fullDir) {
            $normalized = str_replace('/', DIRECTORY_SEPARATOR, $fullDir);
            if (!is_dir($normalized)) {
                continue;
            }

            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($normalized));
            foreach ($it as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $ext = strtolower($file->getExtension());
                $isCliBin = $ext === '' && basename(dirname($file->getPathname())) === 'bin';
                if ($ext !== 'php' && !$isCliBin) {
                    continue;
                }

                $path = $file->getPathname();
                $out = [];
                $code = 0;
                exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
                if ($code !== 0) {
                    $errors[] = $path . ': ' . implode(' ', $out);
                }
            }
        }

        $this->assertSame([], $errors, "Ditemukan syntax error PHP:\n" . implode("\n", $errors));
    }
}
