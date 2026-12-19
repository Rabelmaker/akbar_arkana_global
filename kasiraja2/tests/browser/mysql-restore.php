<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
$config = $db->getConfig();
if (! $app->isLocal() || $db->getDriverName() !== 'mysql' || ! in_array($config['host'], ['localhost', '127.0.0.1'], true)) {
    exit(2);
}
$bin = getenv('ProgramFiles').'/MySQL/MySQL Server 8.0/bin/';
$connection = ['--no-defaults', '--protocol=TCP', '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username']];
$run = function ($tool, $args, $input = null) use ($bin, $connection, $config) {
    $p = new Process([$bin.$tool.'.exe', ...$connection, ...$args], null, ['MYSQL_PWD' => $config['password']]);
    $p->setInput($input);
    $p->mustRun();

    return $p->getOutput();
};
$created = [];
try {
    foreach (['source', 'restored'] as $role) {
        $name = 'rejify_probe_'.$role.'_'.bin2hex(random_bytes(8));
        $db->statement("CREATE DATABASE $name CHARACTER SET utf8mb4");
        $created[$role] = $name;
    }
    $source = $created['source'];
    $restored = $created['restored'];
    $db->statement("CREATE TABLE $source.snapshots (id INT PRIMARY KEY, note VARCHAR(120), amount DECIMAL(18,4), metadata JSON)");
    $db->insert("INSERT INTO $source.snapshots VALUES (?, ?, ?, ?)", [1, 'Uji · レジ', '3100.1234', json_encode(['ready' => 1])]);
    $dump = $run('mysqldump', ['--no-tablespaces', '--set-gtid-purged=OFF', '--single-transaction', '--skip-add-drop-table', $source]);
    $run('mysql', [$restored], $dump);
    $digest = fn ($schema) => hash('sha256', json_encode($db->select("SELECT * FROM $schema.snapshots ORDER BY id"), JSON_THROW_ON_ERROR));
    if ($digest($source) !== $digest($restored) || $db->table("$restored.snapshots")->count() !== 1) {
        throw new RuntimeException('Restore mismatch');
    }
    echo "PASS MySQL synthetic restore and checksum\n";
} finally {
    foreach ($created as $schema) {
        if (preg_match('/^rejify_probe_(source|restored)_[a-f0-9]{16}$/D', $schema)) {
            $db->statement("DROP DATABASE $schema");
        }
    }
}
