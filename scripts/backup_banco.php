<?php
/**
 * Backup diário do banco (cron do mestre, 06:30 UTC = 03:30 Brasília).
 * Mora em private_html/scripts (fora do site); grava em private_html/backups e guarda BACKUP_DIAS dias.
 * A senha vem do db_connection.php do app e vai para o mysqldump por MYSQL_PWD, nunca na linha de comando.
 * Uso: php private_html/scripts/backup_banco.php   Teste: tests/backup_banco_test.php
 */
const BACKUP_DIAS = 14;
const BACKUP_TAMANHO_MINIMO = 10000; // dump menor que isso = falhou no meio

/** Arquivos (nome => mtime) que passaram do prazo; o mais novo nunca sai, mesmo velho. */
function backup_vencidos(array $arquivos, int $agora, int $dias): array
{
    arsort($arquivos);
    $antigos = array_slice($arquivos, 1, null, true);
    $vencidos = array_keys(array_filter($antigos, static fn(int $mtime) => $mtime < $agora - $dias * 86400));
    sort($vencidos);
    return $vencidos;
}

function backup_nome(string $banco, int $agora): string
{
    return $banco . '_' . date('Ymd_His', $agora) . '.sql.gz';
}

function backup_rodar(string $privado): int
{
    require $privado . '/../public_html/db_connection.php'; // $db_host, $db_name, $db_user, $db_pass
    $dir = $privado . '/backups';
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        fwrite(STDERR, date('c') . " erro: não criou $dir\n");
        return 1;
    }
    $arquivo = $dir . '/' . backup_nome($db_name, time());
    $cmd = sprintf('mysqldump --single-transaction --quick --routines --no-tablespaces -h %s -u %s %s | gzip > %s',
        escapeshellarg($db_host), escapeshellarg($db_user), escapeshellarg($db_name), escapeshellarg($arquivo));
    $proc = proc_open(['bash', '-o', 'pipefail', '-c', $cmd], [2 => ['pipe', 'w']], $pipes, null,
        ['MYSQL_PWD' => $db_pass, 'PATH' => '/usr/bin:/bin']);
    $erro = stream_get_contents($pipes[2]);
    $codigo = proc_close($proc);
    clearstatcache();
    $tamanho = is_file($arquivo) ? filesize($arquivo) : 0;
    if ($codigo !== 0 || $tamanho < BACKUP_TAMANHO_MINIMO) {
        @unlink($arquivo);
        fwrite(STDERR, date('c') . " erro: mysqldump saiu $codigo, $tamanho bytes. " . trim($erro) . "\n");
        return 1;
    }
    chmod($arquivo, 0600);

    $existentes = [];
    foreach (glob($dir . '/*.sql.gz') as $f) {
        $existentes[basename($f)] = filemtime($f);
    }
    foreach (backup_vencidos($existentes, time(), BACKUP_DIAS) as $velho) {
        unlink($dir . '/' . $velho);
    }
    echo date('c') . ' ok ' . basename($arquivo) . ' ' . round($tamanho / 1024) . " KB\n";
    return 0;
}

// Só roda pela linha de comando e de dentro de private_html: nunca pelo navegador
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $privado = dirname(__DIR__);
    if (basename($privado) !== 'private_html') {
        fwrite(STDERR, "Este script precisa estar em private_html/scripts.\n");
        exit(1);
    }
    exit(backup_rodar($privado));
}
