<?php

namespace App\Enums;

use App\Enums\Traits\EnumHelper;

/**
 * Ciclo de vida da solicitação de banca.
 *
 *   (nova) ──salvar rascunho──► draft ──discente envia ao orientador──► awaiting_advisor
 *   draft / awaiting_advisor ──orientador ou coordenação envia para a lista──► submitted
 *   (nova) ──discente envia ao orientador──► awaiting_advisor
 *   (nova) ──orientador ou coordenação envia──► submitted
 *
 * Um rascunho por discente e tipo, compartilhado: discente da defesa, orientador atual e
 * coordenação (is_admin) veem e editam o mesmo. Ele ocupa o tipo (regra de duplicata), para
 * não haver dois rascunhos concorrentes; não avisa ninguém e não segura o orientador.
 *
 * Arquivar é ortogonal ao status (soft delete, deleted_at): qualquer estado pode ser
 * arquivado e restaurado; arquivada não conta para a regra de duplicata. Apagar de vez
 * remove o registro.
 *
 * Homologação e indeferimento pelo Colegiado ficam fora do portal (registrados em ata).
 * "submitted" é o fim do fluxo aqui. Indeferida (Art. 2º, § 3º da Resolução nº 05/2026):
 * arquive a solicitação e envie uma nova, ajustada, para a reunião seguinte.
 *
 * Transições e avisos (DefenseRequestWorkflow + DefenseRequestNotifier):
 *
 *   transição                 quem pode                               avisa
 *   salvar rascunho           discente, orientador atual, coord.      ninguém
 *   → awaiting_advisor        discente com orientador                 orientadores atuais
 *   → submitted               orientador atual, coord.                discente + coordenação + lista
 *   alterar depois de enviar  discente, orientador atual, coord.      ninguém (fica em `edits`)
 *   arquivar / restaurar      discente, orientador atual, coord.      quem abriu, discente, orientadores
 *   apagar de vez             coord.; os outros dois, se não enviada  idem (rascunho não avisa)
 */
enum DefenseRequestStatus: string
{
    use EnumHelper;

    case DRAFT = 'draft';
    case AWAITING_ADVISOR = 'awaiting_advisor';
    case SUBMITTED = 'submitted';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Rascunho',
            self::AWAITING_ADVISOR => 'Aguardando orientador',
            self::SUBMITTED => 'Enviada à coordenação',
        };
    }

    /** Para onde cada estado pode ir. */
    public function next(): array
    {
        return match ($this) {
            self::DRAFT => [self::AWAITING_ADVISOR, self::SUBMITTED],
            self::AWAITING_ADVISOR => [self::SUBMITTED],
            self::SUBMITTED => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    /** O estado já tem data de envio à coordenação. */
    public function isSubmitted(): bool
    {
        return $this === self::SUBMITTED;
    }

    /** Estados que ocupam o tipo para o discente (não pode abrir outra igual). */
    public static function inProgress(): array
    {
        return [self::DRAFT, self::AWAITING_ADVISOR, self::SUBMITTED];
    }
}
