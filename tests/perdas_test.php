<?php
require_once __DIR__ . '/../funcoes_perda.php';

confere('motivo da lista sem detalhe', ['Óbito', null], montarMotivoPerda('Óbito', ''));
confere('detalhe e anexado', ['Cobrança judicial — processo 123', null], montarMotivoPerda('Cobrança judicial', ' processo 123 '));
confere('Outro exige detalhe', true, is_string(montarMotivoPerda('Outro', '')[1]));
confere('Outro com detalhe', ['Outro — empresa fechou', null], montarMotivoPerda('Outro', 'empresa fechou'));
confere('motivo fora da lista e recusado', true, is_string(montarMotivoPerda('Inventado', 'x')[1]));
confere('detalhe cortado em 255', 255, mb_strlen(montarMotivoPerda('Outro', str_repeat('a', 400))[0]));

confere('voltar aceita pagina local', 'listar_recebiveis.php?quick=perdas', destinoSeguro('listar_recebiveis.php?quick=perdas', 'cobranca.php'));
confere('voltar recusa url externa', 'cobranca.php', destinoSeguro('https://evil.com/x.php', 'cobranca.php'));
confere('voltar recusa caminho', 'cobranca.php', destinoSeguro('../etc/passwd', 'cobranca.php'));
confere('voltar vazio usa padrao', 'cobranca.php', destinoSeguro('', 'cobranca.php'));
