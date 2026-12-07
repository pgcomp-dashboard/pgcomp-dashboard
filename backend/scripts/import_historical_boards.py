"""Local MySQL historical import. Requires Python 3, openpyxl and backend-mysql-1.
Run with the four Forms exports as positional arguments. Use --publish-local to expose read-only history views in the local laravel database.
"""
import argparse
import collections
import datetime as dt
import hashlib
import json
import os
import re
import subprocess
import unicodedata
from pathlib import Path
from urllib.parse import urlsplit

import openpyxl
from openpyxl.utils.cell import column_index_from_string

from board_release import identifier, mysql as release_mysql, publish

SCHEMA = identifier(os.getenv('PGCOMP_HISTORY_SCHEMA', 'pgcomp_bancas_historico_local'))
# Column order: student, advisor, co-advisor, title, abstract, date, time, impacts.
LAYOUTS = {
    '709b2690ff9a65789932699459d9f9e5ccaf8306477abb200efe930bd010d3fd':
        ('masters_defense', 'C F P D E B R W', ['GH', 'IJ', 'SU', 'TV'], ['KL', 'MN']),
    '6edfd06f2f058f54f80df54e9a6591cee82d7304124c4dbb237309968cd0398e':
        ('doctoral_defense', 'C F X D E B Z AA', ['GH', 'IJ', 'KL', 'MN'], ['OP', 'QR', 'ST', 'UV']),
    'b7072c97e63df37c03eb73235c4ddce9b29cf6cb7f1f4076a98bdc3de7d58aa0':
        ('masters_qualification', 'B E P C D N R', ['FG', 'HI'], ['JK', 'LM']),
    'f012cc47158fccf2c79409cf26a298d53b1ed4fa961a02fa1cfd800e04279d58':
        ('doctoral_qualification', 'B O P C D M Q', ['EF', 'GH'], ['IJ', 'KL']),
}


def mysql(sql, database=None):
    if os.getenv('PGCOMP_MYSQL_OPTIONS') or os.getenv('PGCOMP_LOCAL_CONTAINER'):
        return release_mysql(sql,database)
    command = ['docker', 'exec', '-i', os.environ.get('PGCOMP_LOCAL_CONTAINER','backend-mysql-1'), 'sh', '-c',
               'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot --default-character-set=utf8mb4 -N -B "$@"', 'mysql']
    return subprocess.run(command + ([database] if database else []), input=sql, text=True,
                          stdout=subprocess.PIPE, check=True).stdout.strip()


def encode(value):
    return json.dumps(value, ensure_ascii=False)


def digest(value):
    return hashlib.sha256(encode(value).encode()).hexdigest()


def fingerprint(cells):
    # Excel editors can round-trip an integral numeric cell as either 4.0 or 4.
    return digest([int(v) if isinstance(v, float) and v.is_integer() else v for v in cells])


def literal(value):
    return "CONVERT(X'" + str(value).encode().hex() + "' USING utf8mb4)"


def normalized(text):
    text = unicodedata.normalize('NFKD', str(text or '').casefold())
    return ' '.join(''.join(c for c in text if not unicodedata.combining(c)).split())


def reference():
    # Only temporary tables hold the test fixture. Return names, roles, courses and advisor edges.
    dump = (Path(__file__).resolve().parents[1] / 'tests/mock/mock-db-testing.sql').read_text()
    statements = []
    for table in ('users', 'courses', 'user_user'):
        ddl = re.search(rf'CREATE TABLE `{table}` .*?ENGINE=.*?;', dump, re.S)[0]
        ddl = re.sub(r'(?:,\n  CONSTRAINT[^\n]*?)+(?=\n\))', '', ddl)
        statements.append(ddl.replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', 1))
        statements.extend(re.findall(rf'^INSERT INTO `{table}` .*?;$', dump, re.M))
    statements.append("""SELECT JSON_ARRAY(u.id,u.name,u.type,c.name) FROM users u
        LEFT JOIN courses c ON u.course_id=c.id;
        SELECT JSON_ARRAY(student_user_id,professor_user_id) FROM user_user WHERE relation_type='advisor';""")
    people = collections.defaultdict(list)
    edges = set()
    for line in mysql('\n'.join(statements), SCHEMA).splitlines():
        values = json.loads(line)
        if len(values) == 2:
            edges.add(tuple(values))
        else:
            uid, name, role, course = values
            people[normalized(name)].append((uid, role, normalized(course)))
    return people, edges


def iso(value):
    return value.isoformat() if isinstance(value, (dt.date, dt.time)) else value


def member_name(raw):
    value = str(raw or '').strip()
    if normalized(value) in ('', '.', '-', 'xx', 'xxx'):
        return None
    return value


def profile_url(raw):
    value = str(raw or '').strip()
    # Recover only explicit addresses or an unambiguous Lattes ID; never look up by name.
    if re.fullmatch(r'(?:https?://|//|http//|ttp://)?lattes\.cnpq\.br/\d{16}/?', value, re.I):
        return 'https://lattes.cnpq.br/' + re.search(r'\d{16}', value)[0]
    lattes_id = re.fullmatch(r'ID Lattes:\s*(\d{16})(?:\s+Última atualização.*)?', value, re.I)
    if lattes_id:
        return 'https://lattes.cnpq.br/' + lattes_id[1]
    if value.lower().startswith(('www.', 'buscatextual.cnpq.br/')):
        value = 'https://' + value
    urls = re.findall(r'https?://[^\s<>]+', value, re.I)
    if len(urls) != 1:
        return None
    candidate = urls[0]
    if candidate != value:
        candidate = candidate.rstrip(').,;')
    try:
        parsed = urlsplit(candidate)
        if not parsed.hostname or '.' not in parsed.hostname or parsed.username or parsed.password:
            return None
        if parsed.netloc == 'lattes.cnpq.br' and not re.fullmatch(r'/\d{16}/?', parsed.path):
            return None
    except ValueError:
        return None
    return candidate


def read_file(path, people, edges):
    book = openpyxl.load_workbook(path, read_only=True, data_only=False)
    try:
        if book.sheetnames != ['Form Responses 1']:
            raise ValueError(f'Aba inesperada em {path.name}')
        rows = iter(book.active.values)
        headers = list(next(rows))
        while headers and headers[-1] is None:
            headers.pop()
        layout = digest(headers)
        kind, cols, titular, substitute = LAYOUTS[layout]
        records = []
        for row_no, row in enumerate(rows, 2):
            if all(v is None for v in row):
                continue
            if any(v is not None for v in row[len(headers):]):
                raise ValueError(f'Colunas sem cabeçalho na linha {row_no}')
            cells = (list(row) + [None] * len(headers))[:len(headers)]
            get = lambda letter: cells[column_index_from_string(letter) - 1]
            stamp = get('A')
            if not isinstance(stamp, dt.datetime):
                raise ValueError(f'Timestamp inválido na linha {row_no}')
            fields = 'student_name advisor co_advisor title abstract date time impacts'.split()
            data = dict(zip(fields, [iso(get(c)) for c in cols.split()]))
            problems = []
            day = get(cols.split()[5])
            data['date'] = day.date().isoformat() if isinstance(day, dt.datetime) else None
            if data['date'] is None:
                problems.append('date_review')
            if not data['time']:
                problems.append('missing_time')
            members = []
            for role, pairs in [('titular', titular), ('suplente', substitute)]:
                for slot, (name_col, link_col) in enumerate(pairs, 1):
                    name, profile = get(name_col), get(link_col)
                    if kind == 'masters_defense' and role == 'titular' and slot > 2 and not any(str(v or '').strip() for v in (name, profile)):
                        continue
                    clean_name = member_name(name)
                    clean_profile = profile_url(profile)
                    if not clean_name or not clean_profile:
                        problems.append('incomplete_slot')
                    if clean_profile is None and str(profile or '').strip():
                        problems.append('profile_review')
                    members.append(dict(role=role, slot=slot, label=headers[column_index_from_string(name_col)-1],
                                        name_affiliation=clean_name, profile=clean_profile))
            data['declarations'] = [{'question': h.strip(), 'answer': v}
                                    for h,v in zip(headers,cells) if h.strip().startswith(('Confirmo', 'Estou ciente'))]
            data['minutes'] = [{'label': h.strip(), 'value': iso(v)}
                               for h,v in zip(headers,cells) if h.strip().casefold().startswith(('ata', 'reunião', 'observação'))]
            data['location'] = next((v for h,v in zip(headers,cells) if h.strip() == 'Local'), None)
            data['members'] = members
            level = 'mestrado' if kind.startswith('masters') else 'doutorado'
            students = [uid for uid, role, course in people[normalized(data['student_name'])]
                        if role in ('student', 'mestrando', 'doutorando') and course == level]
            advisors = [uid for uid, role, _ in people[normalized(data['advisor'])] if role == 'professor']
            supported = [(s,a) for s in students for a in advisors if (s,a) in edges]
            match = dict(student_candidates=students, advisor_candidates=advisors, known_pairs=supported)
            raw = [iso(v) for v in cells]
            records.append((kind, stamp.isoformat(timespec='microseconds'), layout, row_no, fingerprint(raw),
                            encode(raw), encode(data), encode(sorted(set(problems))), encode(match)))
        return layout, headers, records
    finally:
        book.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('files', nargs=4, type=Path)
    parser.add_argument('--publish-local', action='store_true',
                        help='Publica as consultas de leitura no banco laravel local')
    args = parser.parse_args()
    mysql(f'CREATE DATABASE IF NOT EXISTS {SCHEMA} CHARACTER SET utf8mb4')
    people, edges = reference()
    batches = [read_file(f, people, edges) for f in args.files]
    if set(layout for layout, _, _ in batches) != set(LAYOUTS):
        raise ValueError('Forneça um arquivo de cada formulário')
    records = [r for _, _, rows in batches for r in rows]
    if len({r[:2] for r in records}) != len(records):
        raise ValueError('Timestamp repetido no mesmo formulário: revisar antes de importar')
    ddl = """CREATE TABLE IF NOT EXISTS layouts (layout CHAR(64) PRIMARY KEY, headers_json JSON NOT NULL);
    CREATE TABLE IF NOT EXISTS responses (
      kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, layout CHAR(64) NOT NULL, source_row INT NOT NULL,
      fingerprint CHAR(64) NOT NULL, raw_cells JSON NOT NULL, mapped JSON NOT NULL, issues JSON NOT NULL,
      fixture_match JSON NOT NULL, PRIMARY KEY(kind,stamp), FOREIGN KEY(layout) REFERENCES layouts(layout));
    CREATE TABLE IF NOT EXISTS revision_history (
      kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, layout CHAR(64) NOT NULL, source_row INT NOT NULL,
      fingerprint CHAR(64) NOT NULL, raw_cells JSON NOT NULL, mapped JSON NOT NULL, issues JSON NOT NULL,
      fixture_match JSON NOT NULL, PRIMARY KEY(kind,stamp,fingerprint), FOREIGN KEY(layout) REFERENCES layouts(layout));
    """
    # Keep all changed versions pending. Replays of the same version have no side effects.
    mysql(ddl, SCHEMA)
    statements = ['CREATE TEMPORARY TABLE incoming LIKE responses;', 'START TRANSACTION;']
    for layout, headers, _ in batches:
        statements.append(f'INSERT INTO layouts VALUES ({literal(layout)},{literal(encode(headers))}) ON DUPLICATE KEY UPDATE layout=layouts.layout;')
    for r in sorted(records):
        statements.append('INSERT INTO incoming VALUES (' + ','.join(map(literal,r)) + ');')
    statements.append("""SELECT COUNT(*) FROM incoming i LEFT JOIN responses r USING(kind,stamp) WHERE r.kind IS NULL;
    INSERT INTO responses SELECT * FROM incoming ORDER BY kind,stamp ON DUPLICATE KEY UPDATE kind=responses.kind;
    UPDATE responses r JOIN incoming i USING(kind,stamp) SET r.mapped=i.mapped, r.issues=i.issues,
      r.fixture_match=i.fixture_match WHERE r.fingerprint=i.fingerprint AND
      (r.mapped<>i.mapped OR r.issues<>i.issues OR r.fixture_match<>i.fixture_match);
    INSERT INTO revision_history SELECT i.* FROM incoming i JOIN responses r USING(kind,stamp)
      WHERE i.fingerprint<>r.fingerprint ON DUPLICATE KEY UPDATE kind=revision_history.kind;
    COMMIT; SELECT COUNT(*) FROM responses;""")
    result = mysql('\n'.join(statements), SCHEMA).splitlines()
    mysql(Path(__file__).with_name('historical_boards_review.sql').read_text(), SCHEMA)
    pending = mysql("SELECT COUNT(*) FROM historical_revisions WHERE decision='pending'", SCHEMA)
    if args.publish_local:
        publish(identifier(os.getenv('PGCOMP_APP_SCHEMA', 'laravel')), SCHEMA)
    print(f'Novas: {result[0]}; total histórico: {result[1]}; versões divergentes em revisão: {pending}')


if __name__ == '__main__':
    main()
