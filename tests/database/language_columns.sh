#!/usr/bin/env bash
# The update of the language columns on a real server, for .github/workflows/language-columns.yml:
# the tables as they were (32 bit) with rows, the update file twice, then the rows, the columns and the 62nd language.
#   tests/database/language_columns.sh mysql|postgresql
# The server is named by MYSQL_HOST/MYSQL_PWD or PGHOST/PGUSER; the database "eztags_width" is made by the script.
set -euo pipefail
cd "$(dirname "$0")/../.."
engine=$1
update=update/database/$engine/2.4/eztags-dbupdate-2.4.38-to-2.4.39.sql
last=4611686018427387904   # 2^62, the 62nd language
if [ "$engine" = mysql ]; then
    mysql -h "$MYSQL_HOST" -u root -e 'CREATE DATABASE eztags_width'
    sql() { mysql -h "$MYSQL_HOST" -u root -N -B eztags_width "$@"; }
    schema="table_schema = 'eztags_width'"
else
    psql -v ON_ERROR_STOP=1 -q -d postgres -c 'CREATE DATABASE eztags_width'
    sql() { psql -v ON_ERROR_STOP=1 -q -A -t -d eztags_width "$@"; }
    schema="table_schema = 'public'"
fi
fail() { echo "FAIL: $1"; exit 1; }
rows() { echo "SELECT * FROM eztags ORDER BY id; SELECT * FROM eztags_keyword ORDER BY keyword_id, locale;" | sql; }
types() { echo "SELECT table_name, column_name, data_type FROM information_schema.columns WHERE $schema AND table_name LIKE 'eztags%' ORDER BY table_name, column_name;" | sql; }
wide() { echo "INSERT INTO eztags ( id, keyword, remote_id, main_language_id, language_mask ) VALUES ( 99, 'last', 'r99', $last, $last + 1 );
INSERT INTO eztags_keyword ( keyword_id, language_id, keyword, locale ) VALUES ( 99, $last + 1, 'last', 'xxx-XX' );" | sql; }

# the tables of 2.4.38
sed -E 's/bigint\(20\)/int(11)/; s/ bigint / integer /' "sql/$engine/schema.sql" | sql
echo "INSERT INTO eztags ( id, keyword, remote_id, main_language_id, language_mask ) VALUES ( 1, 'one', 'r1', 2, 3 ), ( 2, 'two', 'r2', 1073741824, 1073741831 );
INSERT INTO eztags_keyword ( keyword_id, language_id, keyword, locale ) VALUES ( 1, 3, 'one', 'eng-GB' ), ( 2, 1073741825, 'zwei', 'ger-DE' );" | sql
before=$(rows)
if wide 2>/dev/null; then fail 'the 62nd language fitted into the old columns: the test proves nothing'; fi

sql < "$update"
[ "$(rows)" = "$before" ] || fail 'the update changed rows'
after=$(types)
sql < "$update"
[ "$(rows)" = "$before" ] || fail 'the second run changed rows'
[ "$(types)" = "$after" ] || fail 'the second run changed columns'
[ "$(grep -c bigint <<< "$after")" = 3 ] || fail "three bigint columns expected: $after"
wide || fail 'the 62nd language does not fit'
[ "$(echo 'SELECT language_mask FROM eztags WHERE id = 99' | sql)" = "$((last + 1))" ] || fail 'the 62nd language came back changed'
echo "PASS: $engine"
