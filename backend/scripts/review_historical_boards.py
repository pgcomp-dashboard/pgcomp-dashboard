"""Local review UI. Run after import_historical_boards.py, then open http://127.0.0.1:8874."""
import datetime as dt
import html
import json
import os
import secrets
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urlsplit

from import_historical_boards import SCHEMA, literal, mysql, normalized

HOST = '127.0.0.1:'+os.environ.get('PGCOMP_REVIEW_PORT','8874')
TOKEN = secrets.token_urlsafe(32)
LABELS = {'masters_defense':'Defesa de mestrado', 'doctoral_defense':'Defesa de doutorado',
          'masters_qualification':'Qualificação de mestrado', 'doctoral_qualification':'Qualificação de doutorado'}
FILTERS = {'all':'Histórico', 'date':'Datas a conferir', 'dup':'Possíveis reenvios',
           'fields':'Campos incompletos ou perfil a conferir', 'identity':'Nomes com vínculo a conferir',
           'revisions':'Retificações pendentes', 'merged':'Reenvios consolidados'}
ESC = lambda v: html.escape(str(v), quote=True)


def rows(query):
    # Hex encoding keeps tabs, quotes and line breaks in original responses intact.
    output = mysql(query, SCHEMA)
    return [json.loads(bytes.fromhex(line)) for line in output.splitlines()]


def cards():
    result = rows("""SELECT HEX(JSON_OBJECT('kind',kind,'row',source_row,'stamp',CAST(stamp AS CHAR),
        'name',student_name,'title',title,'date',scheduled_date,'date_state',date_state,'suggested',suggested_date,'defense_date',defense_date,
        'duplicate',duplicate_review,'canonical',canonical_stamp,'identity',identity_review,
        'revisions',(SELECT COUNT(*) FROM historical_revisions h
            WHERE h.kind=c.kind AND h.stamp=c.stamp AND h.decision='pending'),
        'unconfirmed',composition_unconfirmed,'user_id',student_id,'fields',pending_fields,'dup',pending_duplicate))
        FROM historical_board_cards c ORDER BY stamp DESC""")
    items={(r['kind'],r['stamp']):r for r in result}
    for kind,stamp,target in rows('SELECT HEX(JSON_ARRAY(kind,stamp,canonical_stamp)) FROM historical_restorable_groups'):
        items[kind,stamp].setdefault('prior_targets',[]).append(target)
    return items


def registry(kind):
    level = 'Mestrado' if kind.startswith('masters') else 'Doutorado'
    return rows("""SELECT HEX(JSON_OBJECT('id',u.id,'name',u.name,'registration',u.registration))
        FROM laravel.users u JOIN laravel.courses c ON c.id=u.course_id
        WHERE u.type IN ('student','mestrando','doutorando') AND c.name COLLATE utf8mb4_unicode_ci="""+literal(level)+" ORDER BY u.name")


def detail_data(kind,stamp):
    query = """SELECT HEX(JSON_OBJECT('headers',l.headers_json,'values',r.raw_cells,'active_values',e.raw_cells,'mapped',e.mapped,
        'issues',e.issues,'date_note',dn.evidence,'version',COALESCE(b.version,0),'note',COALESCE(b.note,'')))
        FROM responses r JOIN historical_effective_responses e USING(kind,stamp) JOIN layouts l ON l.layout=r.layout LEFT JOIN board_reviews b USING(kind,stamp)
        JOIN historical_contexts ctx ON ctx.kind=r.kind AND ctx.stamp=r.stamp LEFT JOIN historical_date_notes dn ON dn.kind=r.kind AND dn.stamp=r.stamp AND ctx.original_identity WHERE r.kind="""+literal(kind)+" AND r.stamp="+literal(stamp)
    return rows(query)[0]


def match_group(a,b):
    return (a['kind']==b['kind'] and (b['stamp'] in a.get('prior_targets',[]) or normalized(a['name'])==normalized(b['name'])
            and normalized(a['title'])==normalized(b['title'])))


def url(card):
    return '/?'+urlencode({'kind':card['kind'],'stamp':card['stamp']})


def page(title,body):
    return f"""<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{ESC(title)} · Bancas</title><style>*{{box-sizing:border-box}}body{{font:16px/1.5 system-ui;color:#203036;background:#fafaf8;max-width:1040px;margin:auto;padding:24px}}
    h1{{font:600 30px Georgia}}h2{{font-size:18px}}a{{color:#166158}}nav a,button,input,select{{display:inline-block;padding:6px;margin:3px}}
    article,details{{background:white;border:1px solid #ced8d3;border-radius:7px;padding:14px;margin:12px 0}}small{{color:#495954}}p{{overflow-wrap:anywhere}}button{{cursor:pointer}}
    </style><main><h1>{ESC(title)}</h1>{body}</main></html>"""


def date_label(card):
    if card['suggested']:
        day = dt.date.fromisoformat(card['suggested']).strftime('%d/%m/%Y')
        return f'{day} (data provável, a confirmar)'
    if card['date']:
        return dt.date.fromisoformat(card['date']).strftime('%d/%m/%Y')
    return 'Data a conferir' if card['date_state']=='a_conferir' else 'Sem data confiável'


def listing(params,items):
    f=params.get('filter','all')
    def eligible(r,k):
        if k=='revisions': return bool(r['revisions'])
        if k=='merged': return r['duplicate']=='duplicate'
        if r['duplicate']=='duplicate': return False
        return {'all':True,'date':r['date_state']=='a_conferir','dup':r['dup'],
                'fields':r['fields'],'identity':r['identity']=='pending'}.get(k,False)
    q=normalized(params.get('q',''))
    nav=' '.join(f'<a href="/?filter={k}">{label} ({sum(bool(eligible(r,k)) for r in items.values())})</a>'
                 for k,label in FILTERS.items())
    results=[r for r in items.values() if eligible(r,f) and q in normalized(r['name']+' '+r['title'])]
    offset=max(0,int(params.get('offset','0')))
    body=f'<nav>{nav}</nav><form><input type="hidden" name="filter" value="{ESC(f)}"><input name="q" value="{ESC(q)}" placeholder="Nome ou título"><button>Pesquisar</button></form>'
    for r in results[offset:offset+40]:
        date=date_label(r)
        if r['defense_date']:
            actual = dt.date.fromisoformat(r['defense_date']).strftime('%d/%m/%Y')
            date = f'Defesa em {actual}'
        flag=' · Composição final não confirmada' if r['unconfirmed'] else ''
        body+=f'<article><b>{ESC(r["name"])}</b> · {ESC(date)}<br>{ESC(r["title"])}<br><small>{LABELS[r["kind"]]} · linha {r["row"]}{flag}</small> · <a href="{ESC(url(r))}">Revisar solicitação</a></article>'
    if offset+40<len(results):
        body+=f'<a href="/?{ESC(urlencode(dict(q=q,filter=f,offset=offset+40)))}">Próximas 40</a>'
    return page('Histórico de solicitações de banca',body)


def revision_section(kind,stamp,data,form):
    revisions=rows("""SELECT HEX(JSON_OBJECT('cells',raw_cells,'fingerprint',fingerprint,'decision',decision))
        FROM historical_revisions WHERE kind="""+literal(kind)+" AND stamp="+literal(stamp)+
        " ORDER BY decision_id IS NULL DESC,decision_id DESC,fingerprint")
    if not revisions:
        return ''
    html_parts=['<article><h2>Retificações da planilha</h2>']
    labels={'pending':'Pendente','accepted':'Aceita','rejected':'Rejeitada'}
    for rev in revisions:
        pending=rev['decision']=='pending'
        baseline=data['active_values'] if pending else data['values']
        html_parts.append(f'<h3>{labels[rev["decision"]]}</h3>')
        html_parts.append('<p>Comparação com a versão vigente.</p>' if pending else '<p>Comparação com a resposta original.</p>')
        for index,(label,old,new) in enumerate(zip(data['headers'],baseline,rev['cells']),1):
            if old!=new:
                before=ESC(old) if old is not None else '—'
                after=ESC(new) if new is not None else '—'
                html_parts.append(f'<p><b>Coluna {index} · {ESC(label)}</b><br>Antes: {before}<br>Proposta: {after}</p>')
        if pending:
            hidden=f'<input type="hidden" name="fingerprint" value="{ESC(rev["fingerprint"])}">'
            html_parts.append(form('accept_revision',hidden+'<button>Aceitar retificação</button>'))
            html_parts.append(form('reject_revision',hidden+'<button>Rejeitar retificação</button>'))
    return ''.join(html_parts)+'</article>'


def detail(r,items):
    k,s=r['kind'],r['stamp']
    data=detail_data(k,s)
    def form(action,controls):
        hidden=dict(token=TOKEN,kind=k,stamp=s,version=data['version'],action=action)
        return '<form method="post" action="/review">'+''.join(f'<input type="hidden" name="{a}" value="{ESC(b)}">' for a,b in hidden.items())+controls+'</form>'
    body=f'<a href="/">Voltar ao histórico</a><h2>{ESC(r["name"])}</h2><p>{ESC(r["title"])}</p><small>{LABELS[k]} · linha {r["row"]} · envio {ESC(s)}</small>'
    body+=revision_section(k,s,data,form)
    body+='<article><h2>Discente</h2>'
    persons=registry(k)
    matches=[p for p in persons if normalized(p['name'])==normalized(r['name'])]
    status={'name_only':'Nome histórico, sem perfil','linked':f'Vínculo confirmado · ID {r["user_id"]}','pending':'Vínculo a conferir'}
    body+=f'<p>{status[r["identity"]]}. Correspondências por nome e curso no cadastro local: {len(matches)}.</p>'
    if persons:
        options=''.join(f'<option value="{p["id"]}">{ESC(p["name"])} · {ESC(p["registration"] or "sem matrícula")}</option>' for p in matches+[p for p in persons if p not in matches])
        body+=form('link','<select name="student_id" required><option value="">Escolha o cadastro conferido</option>'+options+'</select><button>Confirmar vínculo</button>')
    body+=form('name_only','<button>Manter só o nome</button>')+form('identity_pending','<button>Reabrir conferência do vínculo</button>')+'</article>'
    body+='<article><h2>Data prevista</h2><p>'+ESC(date_label(r))+'</p>'
    if r['defense_date']:
        actual = dt.date.fromisoformat(r['defense_date']).strftime('%d/%m/%Y')
        body+=f'<p>Data da defesa registrada pela CAPES: {actual}</p>'
    if data['date_note']:
        body+='<p>'+ESC(data['date_note'])+'</p>'
    body+=form('date', '<input type="date" name="value" required><button>Confirmar data</button>')+form('unknown','<button>Registrar sem data confiável</button>')+form('date_pending','<button>Restaurar interpretação da fonte</button>')+'</article>'
    body+='<article><h2>Reenvios</h2>'
    if r['unconfirmed']:
        body+='<p><b>Composição final não confirmada</b>. As versões registram propostas diferentes.</p>'
    for child in items.values():
        if child['kind']==k and child['canonical'] and child['canonical'].replace('T',' ')==s:
            body+=f'<p>Outra versão: <a href="{ESC(url(child))}">linha {child["row"]}</a></p>'
    if r['canonical']:
        target=next((a for a in items.values() if a['kind']==k and a['stamp']==r['canonical'].replace('T',' ')),None)
        if target:body+=f'<p>Representada pela <a href="{ESC(url(target))}">linha {target["row"]}</a>.</p>'
    peers=[p for p in items.values() if p['stamp']!=s and match_group(r,p) and p['duplicate']!='duplicate']
    for p in peers:
        body+=f'<p><a href="{ESC(url(p))}">Comparar linha {p["row"]}</a> · {ESC(p["date"] or "data a conferir")}</p>'
        body+=form('merge',f'<input type="hidden" name="target" value="{ESC(p["stamp"])}"><button>Manter a linha {p["row"]} como principal</button>')
    body+=form('distinct','<button>Manter esta solicitação separada</button>')+'</article>'
    mapped=data['mapped']
    body+='<article><h2>Trabalho e composição informados</h2>'
    for label,key in [('Orientador','advisor'),('Coorientador','co_advisor'),('Resumo','abstract'),('Impactos','impacts'),('Horário previsto','time')]:
        if mapped.get(key):
            body+=f'<p><b>{label}</b><br>{ESC(mapped[key])}</p>'
    for member in mapped['members']:
        name=member['name_affiliation'] or 'Nome não informado'
        profile=member.get('profile')
        link=f' · <a href="{ESC(profile)}" rel="noreferrer">Perfil informado</a>' if profile else ''
        body+=f'<p>{ESC(member["role"].capitalize())} {member["slot"]} · {ESC(name)}{link}</p>'
    for minute in mapped.get('minutes', []):
        if minute['value'] is not None:
            body+=f'<p>{ESC(minute["label"])} · {ESC(minute["value"])}</p>'
    body+='</article>'
    body+='<article><h2>Campos da fonte</h2><p>'+ESC(', '.join({'incomplete_slot':'nome ou perfil de membro ausente','profile_review':'formato do perfil a conferir','missing_time':'horário ausente','date_review':'data ilegível'}.get(i,i) for i in data['issues']) or 'Nenhuma lacuna de formato detectada')+'</p>'
    body+=form('accept','<button>Aceitar horário e composição como informados</button>')+form('reopen','<button>Reabrir revisão desses campos</button>')+'</article>'
    body+='<details><summary>Conferir resposta original</summary>'+''.join(f'<p><b>{ESC(h)}</b><br>{ESC(v) if v is not None else "—"}</p>' for h,v in zip(data['headers'],data['values']))+'</details>'
    return page('Revisar solicitação',body)


def save(p,items):
    k,s=p['kind'],p['stamp']
    r=items[k,s];action=p['action']
    changes={'name_only':dict(identity_review='name_only',student_id=None),'identity_pending':dict(identity_review='pending',student_id=None),
             'unknown':dict(date_review='unknown',confirmed_date=None),'date_pending':dict(date_review='pending',confirmed_date=None),
             'distinct':dict(duplicate_review='distinct',canonical_stamp=None),'accept':dict(accepted_gaps=1),'reopen':dict(accepted_gaps=0)}
    revision_action=action in ('accept_revision','reject_revision')
    if revision_action:
        fields={}
        if action=='accept_revision':
            proposal=rows("SELECT HEX(mapped) FROM historical_revisions WHERE kind="+literal(k)+" AND stamp="+literal(s)+" AND fingerprint="+literal(p['fingerprint']))
            if not proposal:
                raise ValueError('Retificação desconhecida.')
            if (proposal[0]['student_name'],proposal[0]['title'])!=(r['name'],r['title']):
                if r['canonical'] or any(x['canonical']==s and x['kind']==k for x in items.values()):
                    raise ValueError('Desfaça o agrupamento antes de alterar o discente ou o trabalho.')
                fields=dict(identity_review='pending',student_id=None,date_review='pending',confirmed_date=None,accepted_gaps=0)
    elif action=='date':
        fields=dict(date_review='confirmed',confirmed_date=dt.date.fromisoformat(p['value']).isoformat())
    elif action=='link':
        uid=int(p['student_id'])
        if uid not in {a['id'] for a in registry(k)}:raise ValueError('Cadastro incompatível com o curso.')
        fields=dict(identity_review='linked',student_id=uid)
    elif action=='merge':
        t=items[k,p['target']]
        if t==r or not match_group(r,t) or t['duplicate']=='duplicate' or any(a['kind']==k and a['canonical'] and a['canonical'].replace('T',' ')==s for a in items.values()):
            raise ValueError('Confira a solicitação principal e seus reenvios antes de consolidar.')
        fields=dict(duplicate_review='duplicate',canonical_stamp=t['stamp'])
    else:
        fields=changes[action]
    version=int(p['version'])
    set_fields=', '.join(col+'='+('NULL' if val is None else literal(val)) for col,val in fields.items())
    key='kind='+literal(k)+' AND stamp='+literal(s)
    statements=['START TRANSACTION;',
                'INSERT INTO board_reviews (kind,stamp,version) VALUES ('+literal(k)+','+literal(s)+
                ',0) ON DUPLICATE KEY UPDATE kind=board_reviews.kind;']
    guard=key+' AND version='+str(version)
    if revision_action:
        revision_key=key+' AND fingerprint='+literal(p['fingerprint'])
        guard+=" AND EXISTS (SELECT 1 FROM historical_revisions WHERE "+revision_key+" AND decision='pending')"
    assignments=(set_fields+', ') if fields else ''
    statements.append('UPDATE board_reviews SET '+assignments+'version=version+1 WHERE '+guard+';')
    statements.append('SET @applied=ROW_COUNT();')
    if revision_action:
        decision='accepted' if action=='accept_revision' else 'rejected'
        statements.append('INSERT INTO historical_revision_decisions(kind,stamp,fingerprint,decision) '
                          'SELECT kind,stamp,fingerprint,'+literal(decision)+' FROM revision_history WHERE '+
                          revision_key+' AND @applied=1;')
    if action=='distinct' and r['canonical']:
        statements.append('INSERT INTO historical_prior_groups SELECT a.kind,a.stamp,b.stamp,a.identity_key,b.identity_key '
                          'FROM historical_contexts a JOIN historical_contexts b ON a.kind=b.kind WHERE a.kind='+
                          literal(k)+' AND a.stamp='+literal(s)+' AND b.stamp='+literal(r['canonical'])+
                          ' AND @applied=1 ON DUPLICATE KEY UPDATE kind=historical_prior_groups.kind;')
    if action=='merge':
        # Compare ordered slots (role, name/affiliation and profile) inside the same write transaction.
        statements.append("""INSERT INTO historical_composition_conflicts(kind,stamp,canonical_stamp)
            SELECT a.kind,a.stamp,b.stamp FROM historical_effective_responses a
            JOIN historical_effective_responses b ON b.kind=a.kind
            WHERE a.kind="""+literal(k)+" AND a.stamp="+literal(s)+" AND b.stamp="+literal(t['stamp'])+
            """ AND @applied=1 AND NOT (a.mapped->'$.members' <=> b.mapped->'$.members')
            ON DUPLICATE KEY UPDATE kind=historical_composition_conflicts.kind;""")
    statements.extend(['SELECT @applied;', 'COMMIT;'])
    if mysql('\n'.join(statements),SCHEMA)!='1':
        raise ValueError('A resposta mudou ou a retificação já foi decidida. Recarregue a ficha.')



class Handler(BaseHTTPRequestHandler):
    def send_page(self,code,content):
        self.send_response(code);self.send_header('Content-Type','text/html; charset=utf-8');self.send_header('Cache-Control','no-store');self.end_headers()
        self.wfile.write(content.encode())

    def do_GET(self):
        if self.headers.get('Host')!=HOST or urlsplit(self.path).path!='/':return self.send_error(404)
        p={k:v[0] for k,v in parse_qs(urlsplit(self.path).query).items()}
        try:
            all_cards=cards()
            content=detail(all_cards[p['kind'],p['stamp']],all_cards) if 'kind' in p else listing(p,all_cards)
            self.send_page(200,content)
        except (KeyError,ValueError):
            self.send_error(400)

    def do_POST(self):
        if self.headers.get('Host')!=HOST or self.path!='/review':return self.send_error(404)
        n=int(self.headers.get('Content-Length','0'))
        if not 0<n<8192:return self.send_error(400)
        p={k:v[0] for k,v in parse_qs(self.rfile.read(n).decode()).items()}
        if not secrets.compare_digest(p.get('token',''),TOKEN):return self.send_error(403)
        try:
            items=cards();save(p,items)
            self.send_response(303);self.send_header('Location',url(items[p['kind'],p['stamp']]));self.end_headers()
        except (KeyError,ValueError) as e:
            self.send_page(409,page('Revisão pendente',ESC(e)+' · <a href="/">Voltar ao histórico</a>'))


if __name__=='__main__':
    mysql(Path(__file__).with_name('historical_boards_review.sql').read_text(),SCHEMA)
    HTTPServer(('127.0.0.1',int(HOST.split(':')[1])),Handler).serve_forever()
