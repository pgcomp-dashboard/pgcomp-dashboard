import { Award } from '@/features/awards/types';

/** Quem concedeu o prêmio e, abaixo, de que forma. */
export function GrantedBy({ award }: { award: Pick<Award, 'grantor_name' | 'granting_type_name'> }) {
  return (
    <div className="max-w-xs whitespace-normal">
      <p>{award.grantor_name ?? award.granting_type_name ?? '—'}</p>
      {award.grantor_name && award.granting_type_name && (
        <p className="text-xs text-muted-foreground">{award.granting_type_name}</p>
      )}
    </div>
  );
}
