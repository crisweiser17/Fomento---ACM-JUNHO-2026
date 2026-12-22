<?php
// Mini-harness de teste (sem framework): cada *_test.php chama confere().
// Rodar tudo: php tests/run.php

$GLOBALS['falhas'] = 0;

function confere(string $descricao, $esperado, $obtido): void
{
    if ($esperado === $obtido) {
        echo "ok   - {$descricao}\n";
        return;
    }
    $GLOBALS['falhas']++;
    echo "FALHA - {$descricao}: esperado " . var_export($esperado, true)
        . ", obtido " . var_export($obtido, true) . "\n";
}
