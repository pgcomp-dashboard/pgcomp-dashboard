<?php

namespace App\Http\Controllers\Admin;

use App\Domain\DefenseRequests\DefenseRequestConflict;
use App\Http\Controllers\Controller;
use App\Models\DefenseRequest;
use App\Support\Orcid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BoardRegisterController extends Controller
{
    private function historical()
    {
        return DB::table('classified_historical_requests as h')
            ->join('board_source_answers as s', fn ($j) => $j->on('s.kind', 'h.kind')->on('s.submitted_at', 'h.submitted_at'))
            ->leftJoin('board_answer_reviews as a', fn ($j) => $j->on('a.kind', 'h.kind')->on('a.submitted_at', 'h.submitted_at')->on('a.fingerprint', 's.fingerprint'));
    }

    private function fields($r): array
    {
        $saved = json_decode($r->overrides ?? '{}', true);
        $members = $saved['members'] ?? json_decode($r->members, true);
        $time = $saved['time'] ?? json_decode($r->scheduled_time ?? 'null', true);
        $pending = [];
        if (! $r->student_id) {
            $pending[] = 'Vínculo do discente';
        }
        if (! $r->scheduled_date && ! $r->defense_date) {
            $pending[] = 'Data';
        }
        if (! $time) {
            $pending[] = 'Horário';
        }
        if ($r->composition_unconfirmed && empty($saved['composition_confirmed'])) {
            $pending[] = 'Composição';
        }
        foreach ($members as $member) {
            if (empty($member['name_affiliation']) || (empty($member['profile']) && empty($member['orcid']))) {
                $pending[] = 'Dados dos membros';
                break;
            }
        }

        return compact('members', 'time', 'pending') + ['composition_confirmed' => ! empty($saved['composition_confirmed'])];
    }

    public function index(Request $request)
    {
        return $this->listing($request, false);
    }

    public function personal(Request $request)
    {
        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $personal)
    {
        $viewer = $request->user();
        $students = $personal ? $viewer->advisedes()->pluck('users.id')->push($viewer->id) : [];
        $request->validate(['bucket' => 'required|in:active,archived', 'q' => 'nullable|string|max:200', 'page' => 'nullable|integer|min:1', 'sort' => 'nullable|in:date,name,recent,pending']);
        $bucket = $request->input('bucket');
        $hist = ! Schema::hasTable('board_answer_reviews') ? [] : $this->historical()->where('h.bucket', $bucket)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('board_portal_sources as link')->whereColumn('link.kind', 'h.kind')->whereColumn('link.submitted_at', 'h.submitted_at')->whereNotNull('link.request_id'))
            ->when($personal, fn ($q) => $q->whereIn('h.student_id', $students))
            ->get(['h.kind', 'h.submitted_at', 'h.student_id', 'h.student_name', 'h.title', 'h.advisor', 'h.scheduled_date', 'h.suggested_date',
                'h.abstract', 'h.defense_date', 'h.composition_unconfirmed', 'h.members', 'h.scheduled_time', 'a.answers as overrides'])
            ->map(function ($r) {
                $r->pending = $this->fields($r)['pending'];
                $r->ref = $r->submitted_at;
                $r->family = $r->kind;
                $r->date = $r->defense_date ?: ($r->scheduled_date ?: $r->suggested_date);
                $r->probable = ! $r->defense_date && ! $r->scheduled_date && $r->suggested_date;
                unset($r->members,$r->scheduled_time,$r->overrides);

                return $r;
            })->all();
        $linked = Schema::hasTable('board_portal_sources') ? DB::table('board_portal_sources')->pluck('request_id')->all() : [];
        $native = DefenseRequest::query()->when($personal, fn ($q) => $q->visibleTo($viewer))->when($bucket === 'archived', fn ($q) => $q->onlyTrashed())->get()
            ->map(fn ($r) => (object) ['kind' => $r->type, 'submitted_at' => (string) ($r->submitted_at ?? $r->created_at),
                'student_name' => $r->data['student_name'] ?? '—', 'title' => $r->data['title'] ?? '', 'advisor' => $r->data['advisor'] ?? '',
                'date' => $r->data['date'] ?? null, 'probable' => false, 'pending' => in_array($r->id, $linked) && empty($r->data['date']) ? ['Data'] : [], 'status' => $r->status->value,
                'family' => 'portal', 'ref' => (string) $r->id])->all();
        if ($personal) {
            // Only the summary is returned to the student and current advisors.
            $hist = array_map(fn ($r) => (object) \Illuminate\Support\Arr::only((array) $r,
                ['kind', 'submitted_at', 'student_name', 'title', 'advisor', 'date', 'probable', 'family', 'ref', 'abstract']), $hist);
            foreach ($hist as $r) {
                $r->pending = [];
            }
        }
        $q = trim((string) $request->input('q'));
        $sort = $request->input('sort', 'date');
        $compare = static function ($a, $b) use ($sort, $bucket) {
            $name = static fn ($r) => mb_strtolower(\Illuminate\Support\Str::ascii(trim($r->student_name)));
            $order = match ($sort) {
                'name' => strcmp($name($a), $name($b)),
                'recent' => strcmp($b->submitted_at, $a->submitted_at),
                'pending' => count($b->pending) <=> count($a->pending),
                default => 0,
            };
            if ($order) {
                return $order;
            }
            if (! $a->date || ! $b->date) {
                $order = (int) ! $a->date <=> (int) ! $b->date;
            } else {
                $order = strcmp($a->date, $b->date) * ($bucket === 'active' ? 1 : -1);
            }

            return $order ?: strcmp($name($a), $name($b)) ?: strcmp($a->family, $b->family) ?: strcmp($a->ref, $b->ref);
        };
        $all = collect(array_merge($hist, $native))->filter(fn ($r) => $q === '' || mb_stripos($r->student_name.' '.$r->title.' '.$r->advisor, $q) !== false)
            ->sort($compare)->values();

        return ['total' => $all->count(), 'last_page' => max(1, (int) ceil($all->count() / 20)),
            'data' => $all->forPage((int) $request->input('page', 1), 20)->values()];
    }

    private function record($kind, $stamp)
    {
        return $this->historical()->where('h.kind', $kind)->where('h.submitted_at', $stamp)
            ->first(['h.*', 'a.answers as overrides', 'a.version as edit_version', 's.review_version', 's.fingerprint', 's.headers_json', 's.raw_cells']);
    }

    public function show(string $kind, string $stamp)
    {
        $r = $this->record($kind, $stamp);
        abort_unless($r, 404);
        $fields = $this->fields($r);
        $versions = DB::table('historical_board_versions as v')->join('board_source_answers as s', fn ($j) => $j->on('s.kind', 'v.kind')->on('s.submitted_at', 'v.submitted_at'))
            ->where('v.kind', $kind)->where('v.request_stamp', $stamp)->orderByDesc('v.submitted_at')
            ->get(['v.source_row', 'v.submitted_at', 'v.effective_data', 's.headers_json', 's.raw_cells', 's.original_cells'])
            ->map(fn ($v) => ['row' => $v->source_row, 'stamp' => $v->submitted_at, 'members' => json_decode($v->effective_data, true)['members'], 'questions' => array_map(
                fn ($label, $answer, $original) => compact('label', 'answer', 'original'), json_decode($v->headers_json, true), json_decode($v->raw_cells, true), json_decode($v->original_cells, true))]);
        unset($r->headers_json,$r->raw_cells,$r->overrides,$r->members);
        $level = str_starts_with($kind, 'masters') ? 'Mestrado' : 'Doutorado';
        $students = DB::table('users as u')->join('courses as c', 'c.id', 'u.course_id')->where('c.name', $level)
            ->whereIn('u.type', ['student', 'mestrando', 'doutorando'])->orderBy('u.name')->get(['u.id', 'u.name', 'u.registration']);
        $source = DB::table('board_portal_sources')->where(['kind' => $kind, 'submitted_at' => $stamp])->first();
        if ($source?->request_id) {
            $r->scheduled_date = null;
            $fields['pending'] = array_values(array_unique([...$fields['pending'], 'Conferir a data na solicitação do portal']));
        }

        return ['source' => $source, 'record' => $r, 'fields' => $fields, 'versions' => $versions, 'students' => $students];
    }

    public function update(Request $request, string $kind, string $stamp)
    {
        $v = $request->validate(['fingerprint' => 'required|string|size:64', 'edit_version' => 'required|integer', 'review_version' => 'required|integer',
            'student_id' => 'nullable|integer', 'date' => 'nullable|date_format:Y-m-d', 'time' => 'nullable|date_format:H:i',
            'composition_confirmed' => 'required|boolean', 'members' => 'required|array|max:16',
            'members.*.name_affiliation' => 'nullable|string|max:1000', 'members.*.profile' => 'nullable|url:http,https|max:1800',
            'members.*.orcid' => 'nullable|string|max:100']);
        DB::transaction(function () use ($v, $kind, $stamp, $request) {
            DB::table('historical_board_placement')->where(['kind' => $kind, 'submitted_at' => $stamp])->lockForUpdate()->first();
            $r = $this->record($kind, $stamp);
            abort_unless($r, 404);
            if (DB::table('board_portal_sources')->where(['kind' => $kind, 'submitted_at' => $stamp])->whereNotNull('request_id')->exists()) {
                throw new DefenseRequestConflict('Faça a alteração na solicitação do portal vinculada a esta resposta.');
            }
            if ($r->fingerprint !== $v['fingerprint'] || (int) $r->edit_version !== (int) $v['edit_version']
                || (int) $r->review_version !== (int) $v['review_version']) {
                throw new DefenseRequestConflict('A ficha mudou. Recarregue antes de salvar.');
            }
            $fields = $this->fields($r);
            $members = $fields['members'];
            if (count($members) !== count($v['members']) || ! array_is_list($v['members'])) {
                throw ValidationException::withMessages(['members' => 'Confira a quantidade e a ordem dos membros.']);
            }
            foreach ($members as $i => &$member) {
                $input = $v['members'][$i];
                $orcid = Orcid::parse($input['orcid'] ?? null);
                if ($orcid === false) {
                    throw ValidationException::withMessages(["members.$i.orcid" => 'Confira os dígitos do ORCID.']);
                }
                $member = array_merge($member, ['name_affiliation' => $input['name_affiliation'] ?? null, 'profile' => $input['profile'] ?? null, 'orcid' => $orcid]);
            }
            $updates = ['version' => DB::raw('version + 1')];
            if (($v['student_id'] ?? null) != $r->student_id) {
                if ($r->bucket === 'active') {
                    throw ValidationException::withMessages(['student_id' => 'Arquive a solicitação antes de alterar o vínculo ativo.']);
                }
                $id = $v['student_id'] ?? null;
                if ($id) {
                    if (! DB::table('users as u')->join('courses as c', 'c.id', 'u.course_id')->where('u.id', $id)
                        ->whereIn('u.type', ['student', 'mestrando', 'doutorando'])->where('c.name', str_starts_with($kind, 'masters') ? 'Mestrado' : 'Doutorado')->exists()) {
                        throw ValidationException::withMessages(['student_id' => 'Escolha um discente do curso da banca.']);
                    }
                }
                $updates += ['identity_review' => $id ? 'linked' : 'name_only', 'student_id' => $id];
            }
            if (($v['date'] ?? null) != $r->scheduled_date) {
                $updates += ['date_review' => empty($v['date']) ? 'unknown' : 'confirmed', 'confirmed_date' => $v['date'] ?? null];
            }
            $affected = DB::table('board_review_edits')->where(['kind' => $kind, 'stamp' => $stamp, 'version' => $v['review_version']])->update($updates);
            if ($affected !== 1) {
                throw new DefenseRequestConflict('A ficha mudou. Recarregue antes de salvar.');
            }
            DB::table('board_answer_reviews')->updateOrInsert(['kind' => $kind, 'submitted_at' => $stamp, 'fingerprint' => $r->fingerprint],
                ['answers' => json_encode(['members' => $members, 'time' => $v['time'] ?? null, 'composition_confirmed' => $v['composition_confirmed']], JSON_THROW_ON_ERROR),
                    'version' => (int) $r->edit_version + 1, 'reviewer_id' => $request->user()->id]);
        });

        return $this->show($kind,$stamp);
    }
}
