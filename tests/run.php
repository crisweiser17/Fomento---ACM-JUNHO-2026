<?php
// Roda todos os tests/*_test.php. Sai com código 1 se algum falhar.
require __DIR__ . '/bootstrap.php';

foreach (glob(__DIR__ . '/*_test.php') as $arquivo) {
    echo "\n# " . basename($arquivo) . "\n";
    require $arquivo;
}

$falhas = $GLOBALS['falhas'];
echo $falhas === 0 ? "\nTudo certo.\n" : "\n{$falhas} falha(s).\n";
exit($falhas === 0 ? 0 : 1);
