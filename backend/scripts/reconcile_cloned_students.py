"""Reconcile the historical load against students and advisor edges of the restored local database."""
from collections import Counter, defaultdict
import os
from review_historical_boards import SCHEMA, literal, mysql, normalized, rows


def main():
    if not os.environ.get('PGCOMP_LOCAL_CONTAINER'):
        raise SystemExit('Indique o container da cópia local em PGCOMP_LOCAL_CONTAINER.')
    people = defaultdict(list)
    for uid, name, role, course in rows("""SELECT HEX(JSON_ARRAY(u.id,u.name,u.type,c.name))
            FROM laravel.users u LEFT JOIN laravel.courses c ON c.id=u.course_id"""):
        people[normalized(name)].append((uid, role, normalized(course)))
    edges = set(map(tuple, rows("""SELECT HEX(JSON_ARRAY(student_user_id,professor_user_id))
            FROM laravel.user_user WHERE relation_type='advisor'""")))
    counts = Counter()
    statements = ['START TRANSACTION;']
    for kind, stamp, name, advisor, current in rows("""SELECT HEX(JSON_ARRAY(c.kind,CAST(c.stamp AS CHAR),
            c.student_name,r.mapped->>'$.advisor',c.student_id))
            FROM historical_board_list c JOIN historical_effective_responses r USING(kind,stamp)"""):
        if current is not None:
            counts['já vinculado'] += 1
            continue
        level = 'mestrado' if kind.startswith('masters') else 'doutorado'
        students = [uid for uid,role,course in people[normalized(name)] if role=='student' and course==level]
        advisors = [uid for uid,role,_ in people[normalized(advisor)] if role=='professor']
        if len(students)==len(advisors)==1 and (students[0],advisors[0]) in edges:
            statements.append('INSERT INTO board_reviews(kind,stamp,identity_review,student_id) VALUES ('+
                              ','.join(map(literal,[kind,stamp,'linked',students[0]]))+') ON DUPLICATE KEY UPDATE '
                              "version=version+IF(student_id IS NULL,1,0),identity_review=IF(student_id IS NULL,'linked',identity_review),"
                              'student_id=COALESCE(student_id,VALUES(student_id));')
            counts['vínculo corroborado'] += 1
        else:
            counts['candidato sem confirmação' if students else 'sem correspondência exata no curso'] += 1
    mysql('\n'.join(statements+['COMMIT;']),SCHEMA)
    print(dict(counts))


if __name__=='__main__':
    main()
