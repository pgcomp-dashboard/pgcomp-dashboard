"""Install and recover reviewed boards alongside a matching PGCOMP application database."""
import argparse
import json
import os
import re
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
APP_TABLES = {'historical_board_placement', 'board_answer_reviews', 'board_portal_sources'}
HISTORY_TABLES = set('layouts responses revision_history board_reviews historical_date_notes historical_date_suggestions historical_documented_defenses historical_composition_conflicts historical_revision_decisions historical_prior_groups'.split())


def identifier(name):
    if not re.fullmatch(r'[a-zA-Z][a-zA-Z0-9_]{0,63}', name):
        raise ValueError('Nome de schema inválido')
    return name


def client(program, args, sql=None):
    container = os.getenv('PGCOMP_LOCAL_CONTAINER')
    if container:
        command = ['docker', 'exec', '-i', container, 'sh', '-c',
                   'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec "$@"', 'boards', program, '-uroot']
    else:
        command = [program]
        if os.getenv('PGCOMP_MYSQL_OPTIONS'):
            command.append('--defaults-extra-file=' + os.environ['PGCOMP_MYSQL_OPTIONS'])
    return subprocess.run(command + args, input=sql, text=True, check=True, stdout=subprocess.PIPE).stdout


def mysql(sql, db=None):
    return client('mysql', ['--default-character-set=utf8mb4', '-NB'] + ([db] if db else []), sql).strip()


def tables(db):
    return dict(row.split('\t') for row in mysql(
        f"SELECT table_name,table_type FROM information_schema.tables WHERE table_schema='{db}'").splitlines())


def publish(app, history):
    mysql((HERE / 'historical_boards_review.sql').read_text(), history)
    for name in ['publish_local_board_history.sql', 'board_review_workspace.sql', 'classify_local_board_history.sql']:
        sql = (HERE / name).read_text().replace('pgcomp_bancas_historico_local.', f'`{history}`.').replace('laravel.', f'`{app}`.')
        mysql(sql)
    overlaps = mysql(f"""SELECT COUNT(*) FROM (
        SELECT kind COLLATE utf8mb4_unicode_ci AS kind, student_id FROM `{app}`.classified_historical_requests WHERE bucket='active'
        UNION ALL SELECT type,student_user_id FROM `{app}`.defense_requests WHERE deleted_at IS NULL
    ) active WHERE student_id IS NOT NULL GROUP BY student_id,kind HAVING COUNT(*)>1 LIMIT 1""")
    if overlaps:
        sys.exit('Há bancas ativas concorrentes para o mesmo discente e tipo. Confira as decisões manuais antes de liberar.')


def target_identity(app, ids, requests):
    def records(table, columns, keys):
        if not keys:
            return {}
        values = ','.join(str(int(key)) for key in keys)
        result = mysql(f"SELECT id,SHA2(CAST(JSON_ARRAY({columns}) AS CHAR),256) FROM `{app}`.{table} WHERE id IN ({values})")
        return dict(line.split('\t') for line in result.splitlines())
    return {'users':records('users','name,type,registration,course_id',ids),
            'requests':records('defense_requests',"student_user_id,type,data->>'$.title'",requests)}


def backup(path, app, history):
    if path.exists():
        sys.exit('O arquivo de destino já existe.')
    options = ['--no-tablespaces', '--skip-add-drop-table', '--skip-triggers', '--skip-add-locks',
               '--skip-disable-keys', '--no-create-db', '--set-gtid-purged=OFF', '--order-by-primary',
               '--single-transaction', '--skip-comments', '--complete-insert', '--hex-blob']
    for db, wanted in [(history, HISTORY_TABLES), (app, APP_TABLES)]:
        found = tables(db)
        if not wanted <= found.keys() or (db == history and {t for t,v in found.items() if v == 'BASE TABLE'} != wanted):
            sys.exit('Estrutura de tabelas diferente da versão suportada.')
        options.extend('--ignore-table=' + db + '.' + t for t in sorted(found.keys() - wanted))
    with tempfile.NamedTemporaryFile(dir=path.parent) as temp:
        with zipfile.ZipFile(temp, 'w', compression=zipfile.ZIP_DEFLATED) as archive:
            # Capture with reviews paused during the release window.
            people = mysql(f"SELECT student_id FROM `{history}`.board_reviews WHERE student_id IS NOT NULL UNION SELECT reviewer_id FROM `{app}`.board_answer_reviews WHERE JSON_EXTRACT(answers,'$.review_origin') IS NULL").splitlines()
            requests = mysql(f"SELECT request_id FROM `{app}`.board_portal_sources WHERE request_id IS NOT NULL").splitlines()
            identity = target_identity(app,people,requests)
            if set(people)!=identity['users'].keys() or set(requests)!=identity['requests'].keys():
                sys.exit('Vínculo de usuário ou solicitação ausente na base de origem.')
            archive.writestr('identity.json', json.dumps(identity))
            archive.writestr('schemas', app+'\n'+history)
            for entry, flag in [('structure.sql','--no-data'),('rows.sql','--no-create-info')]:
                dump = client('mysqldump', options+[flag,'--databases',history,app])
                archive.writestr(entry, dump)
        os.link(temp.name, path)


def restore(path, app, history):
    with zipfile.ZipFile(path) as archive:
        old_app, old_history = map(identifier, archive.read('schemas').decode().splitlines())
        if not {'defense_requests','users'} <= tables(app).keys() or 'version' not in mysql('SHOW COLUMNS FROM defense_requests',app).split():
            sys.exit('Restaure o banco da instituição e execute as migrações Laravel primeiro.')
        identity = json.loads(archive.read('identity.json'))
        if identity != target_identity(app,identity['users'],identity['requests']):
            sys.exit('O cadastro de destino diverge da carga revisada. Reconcilie os vínculos antes da instalação.')
        if APP_TABLES & tables(app).keys() or tables(history):
            sys.exit('A restauração exige schemas sem tabelas de carga. Use publish para republicar uma carga existente.')
        mysql(f'CREATE DATABASE IF NOT EXISTS `{history}` CHARACTER SET utf8mb4')
        def read(entry):
            sql = archive.read(entry).decode()
            return re.sub(r'^USE `([^`]+)`;$', lambda m: 'USE `'+{old_app:app,old_history:history}[m[1]]+'`;',sql,flags=re.M)
        mysql(read('structure.sql'))
        mysql('START TRANSACTION;\n'+read('rows.sql')+'\nCOMMIT;')
    publish(app,history)


if __name__ == '__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action',choices=['backup','restore','publish'])
    parser.add_argument('--app',required=True,type=identifier)
    parser.add_argument('--history',required=True,type=identifier)
    parser.add_argument('--file',type=Path)
    args=parser.parse_args()
    if args.app==args.history or (args.action!='publish' and not args.file):
        parser.error('Indique schemas distintos e um arquivo para backup/restore.')
    if args.action=='publish':
        publish(args.app,args.history)
    else:
        {'restore':restore,'backup':backup}[args.action](args.file,args.app,args.history)
