<?php

declare(strict_types=1);

namespace App\Cli;

/**
 * ConsoleKernel
 *
 * Dispatcher command-line untuk operasional monorepo siCare (PHP 8.3+).
 */
class ConsoleKernel
{
    /**
     * Daftar command yang didukung beserta deskripsinya.
     *
     * @return array<string, string>
     */
    public function availableCommands(): array
    {
        return [
            'list'             => 'Menampilkan daftar command CLI siCare',
            'health'           => 'Memeriksa kesiapan runtime PHP, ekstensi, dan path aplikasi',
            'migrate'          => 'Menjalankan skrip migrasi skema database siCare',
            'export-checklogs' => 'Mengekspor data checklog presensi ke JSON/TXT/MD',
            'changelog'        => 'Menjalankan compiler rilis changelog',
        ];
    }

    /**
     * Mengeksekusi command CLI dan mengembalikan [exitCode, output].
     *
     * @param list<string> $argv
     * @return array{exitCode: int, output: string}
     */
    public function run(array $argv): array
    {
        $command = $argv[1] ?? 'list';

        if ($command === 'list' || $command === 'help' || $command === '--help') {
            $lines = ["siCare Monorepo CLI Console", "Available commands:"];
            foreach ($this->availableCommands() as $name => $desc) {
                $lines[] = sprintf("  %-18s %s", $name, $desc);
            }
            return ['exitCode' => 0, 'output' => implode("\n", $lines) . "\n"];
        }

        if ($command === 'health') {
            $appPath = sicare_app_path();
            $checks = [
                'php_version' => PHP_VERSION,
                'app_path'    => $appPath,
                'app_exists'  => is_dir($appPath),
                'core_ready'  => class_exists(\App\Config\Database::class),
                'pdo_mysql'   => extension_loaded('pdo_mysql'),
                'mbstring'    => extension_loaded('mbstring'),
            ];
            return [
                'exitCode' => $checks['app_exists'] && $checks['core_ready'] ? 0 : 1,
                'output'   => json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            ];
        }

        $scriptMap = [
            'migrate'          => sicare_app_path('database/update_schema.php'),
            'export-checklogs' => sicare_app_path('database/export_checklogs.php'),
            'changelog'        => sicare_app_path('changelog_compiler.php'),
        ];

        if (!isset($scriptMap[$command])) {
            return [
                'exitCode' => 1,
                'output'   => "Unknown command '{$command}'. Run 'php bin/sicare list' for help.\n",
            ];
        }

        $targetScript = $scriptMap[$command];
        if (!is_file($targetScript)) {
            return [
                'exitCode' => 1,
                'output'   => "Target script not found: {$targetScript}\n",
            ];
        }

        $passthrough = array_slice($argv, 2);
        $argsString = implode(' ', array_map('escapeshellarg', $passthrough));
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($targetScript) . ($argsString !== '' ? ' ' . $argsString : '');

        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);

        return [
            'exitCode' => $code,
            'output'   => implode("\n", $out) . "\n",
        ];
    }
}
