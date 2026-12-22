#!/bin/zsh
# Gera <pasta>/csv/baixas.tsv: quem deu cada baixa no Danilinho, tirado do backup da exportação.
# Uso: scripts/danilinho_baixas.sh <pasta_da_exportacao>   (precisa do mysql local, usuário root)
set -e
PASTA=${1:?uso: $0 <pasta_da_exportacao>}
BACKUP=$(ls "$PASTA"/backup_banco_completo_*.sql.gz | head -1)
DB=dan_baixas_tmp_$$
mysql -uroot -e "CREATE DATABASE $DB"
trap 'mysql -uroot -e "DROP DATABASE IF EXISTS $DB"' EXIT  # o banco temporário tem CPF/endereços
gzcat "$BACKUP" | mysql -uroot --default-character-set=utf8mb4 $DB
mysql -uroot --default-character-set=utf8mb4 -B $DB -e "
    SELECT r.id, r.usuario_pgto, IF(COALESCE(r.pix_e2e, '') <> '', 1, 0) AS tem_e2e, COALESCE(r.forma_pgto, '') AS forma, u.nome
      FROM receber r LEFT JOIN usuarios u ON u.id = r.usuario_pgto
     WHERE r.pago = 'Sim'" > "$PASTA/csv/baixas.tsv"
echo "$(($(wc -l < "$PASTA/csv/baixas.tsv") - 1)) baixas em $PASTA/csv/baixas.tsv"
