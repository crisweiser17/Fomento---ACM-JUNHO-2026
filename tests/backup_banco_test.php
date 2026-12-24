<?php
require_once __DIR__ . '/../scripts/backup_banco.php';

// Limpeza: só apaga o que passou de BACKUP_DIAS e nunca o backup mais novo (mesmo velho, se o cron parou)
$agora = strtotime('2026-12-24 06:30:00');
$dia = 86400;
$arquivos = ['a.sql.gz' => $agora - 20 * $dia, 'b.sql.gz' => $agora - 15 * $dia, 'c.sql.gz' => $agora - 13 * $dia, 'd.sql.gz' => $agora];
confere('backup: apaga so os com mais de 14 dias', ['a.sql.gz', 'b.sql.gz'], backup_vencidos($arquivos, $agora, 14));
confere('backup: mantem o mais novo mesmo velho', [], backup_vencidos(['velho.sql.gz' => $agora - 40 * $dia], $agora, 14));
confere('backup: nome com banco e data', 'scmyakqymt_20261224_063000.sql.gz', backup_nome('scmyakqymt', $agora));
