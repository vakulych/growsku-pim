<?php
declare(strict_types=1);

namespace App;

final class BackupService
{
    public function __construct(private array $config) {}

    public function create(): string
    {
        $dir = dirname((string)$this->config['storage']['exports']) . '/backups';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $name = 'backup_' . date('Ymd_His') . '.zip';
        $path = $dir . '/' . $name;
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE) !== true) throw new \RuntimeException('Cannot create backup zip');
        $zip->addFromString('database.sql', $this->dumpSql());
        foreach (['uploads', 'exports'] as $bucket) {
            $base = $this->config['storage'][$bucket] ?? null;
            if ($base && is_dir($base)) $this->addDir($zip, $base, 'storage/' . $bucket);
        }
        $zip->close();
        AuditLogger::log('create_backup', 'backup', $name);
        return $path;
    }

    public function list(): array
    {
        $dir = dirname((string)$this->config['storage']['exports']) . '/backups';
        if (!is_dir($dir)) return [];
        $rows = [];
        foreach (glob($dir . '/backup_*.zip') ?: [] as $f) {
            $rows[] = ['name' => basename($f), 'size' => filesize($f), 'created_at' => date('Y-m-d H:i:s', filemtime($f))];
        }
        rsort($rows);
        return $rows;
    }

    public function path(string $name): string
    {
        return dirname((string)$this->config['storage']['exports']) . '/backups/' . basename($name);
    }

    private function dumpSql(): string
    {
        $out = "SET FOREIGN_KEY_CHECKS=0;\n";
        $tables = DB::fetchAll('SHOW TABLES');
        foreach ($tables as $row) {
            $table = array_values($row)[0];
            if ($table === 'effective_products') continue; // Derived view; Installer recreates it.
            $create = DB::fetch('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
            $createSql = $create['Create Table'] ?? array_values($create)[1] ?? '';
            $out .= "\nDROP TABLE IF EXISTS `{$table}`;\n{$createSql};\n";
            $rows = DB::fetchAll('SELECT * FROM `' . str_replace('`', '``', $table) . '`');
            foreach ($rows as $r) {
                $cols = array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($r));
                $vals = array_map(fn($v) => $v === null ? 'NULL' : DB::pdo()->quote((string)$v), array_values($r));
                $out .= 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
            }
        }
        return $out . "SET FOREIGN_KEY_CHECKS=1;\n";
    }

    private function addDir(\ZipArchive $zip, string $dir, string $prefix): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $rel = $prefix . '/' . substr($file->getPathname(), strlen($dir) + 1);
            $zip->addFile($file->getPathname(), $rel);
        }
    }
}
