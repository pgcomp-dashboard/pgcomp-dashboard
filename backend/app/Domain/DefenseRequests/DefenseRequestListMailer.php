<?php

namespace App\Domain\DefenseRequests;

use App\Mail\DefenseRequestListMail;
use App\Models\DefenseRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail à lista (PGCOMP_DEFENSE_LIST_EMAIL) no envio da solicitação, uma vez só. O workflow
 * marca "sending" dentro da transação (quem marca é quem envia) e chama deliver() depois do
 * commit: falha de e-mail não desfaz o envio, fica gravada e pode ser repetida.
 */
class DefenseRequestListMailer
{
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const NOT_CONFIGURED = 'not_configured';

    /** "sending" mais velho que isto ficou pelo caminho (processo morto): pode repetir. */
    public const STALE_MINUTES = 5;

    public static function address(): ?string
    {
        return trim((string) config('services.pgcomp.defense_list_email')) ?: null;
    }

    /** Dentro da transação, com a linha travada. */
    public static function claim(): array
    {
        return ['list_notification' => self::SENDING, 'list_attempted_at' => now()];
    }

    /** Por que não dá para (re)enviar agora; null = pode. */
    public static function refusal(DefenseRequest $request): ?string
    {
        return match (true) {
            $request->list_notification === self::SENT => 'O e-mail desta solicitação já foi enviado à lista.',
            $request->list_notification === self::SENDING
                && $request->list_attempted_at?->gt(now()->subMinutes(self::STALE_MINUTES)) => 'O e-mail à lista está sendo enviado. Aguarde alguns minutos e atualize a página.',
            default => null,
        };
    }

    public function deliver(DefenseRequest $request): void
    {
        $outcome = self::NOT_CONFIGURED;
        if ($address = self::address()) {
            try {
                Mail::to($address)->send(new DefenseRequestListMail($this->content($request)));
                $outcome = self::SENT;
            } catch (Throwable $e) {
                $outcome = self::FAILED;
                Log::error("E-mail à lista não enviado (solicitação de banca {$request->id}): {$e->getMessage()}");
            }
        }
        // Só o que aconteceu com o e-mail: não mexe em updated_at nem na versão do conteúdo.
        $result = ['list_notification' => $outcome, 'list_notified_at' => $outcome === self::SENT ? now() : null];
        DB::table('defense_requests')->where('id', $request->id)->update($result);
        $request->forceFill($result)->syncOriginal();
    }

    /** Nunca leva CPF/Passaporte nem e-mails dos membros. */
    private function content(DefenseRequest $request): array
    {
        $data = $request->data;
        $members = collect(DefenseRequestForms::get($request->type)['fields'])
            ->where('type', 'member')
            ->filter(fn ($f) => CommitteeMember::isFilled($data[$f['key']] ?? null))
            ->map(fn ($f) => ['label' => $f['label'], 'name' => $data[$f['key']]['name'], 'affiliation' => $data[$f['key']]['affiliation'] ?? ''])
            ->values()->all();

        return [
            'type_label' => DefenseRequestForms::get($request->type)['label'],
            'student_name' => (string) ($data['student_name'] ?? ''),
            'advisor' => (string) ($data['advisor'] ?? ''),
            'co_advisor' => (string) ($data['co_advisor'] ?? ''),
            'title' => (string) ($data['title'] ?? ''),
            'abstract' => (string) ($data['abstract'] ?? ''),
            'keywords' => (string) ($data['keywords'] ?? ''),
            'date' => empty($data['date']) ? '' : Carbon::parse($data['date'])->format('d/m/Y'),
            'time' => (string) ($data['time'] ?? ''),
            'members' => $members,
        ];
    }
}
