import { Badge } from '@/components/ui/badge';
import { RECIPIENT_TYPE_LABEL } from '@/features/awards/types';
import { PublicAward } from '@/services/modules/public.service';

/** Pessoas premiadas, uma por linha, com o vínculo ao lado do nome. */
export function AwardWinners({ winners }: { winners: PublicAward['winners'] }) {
  return (
    <ul className="flex flex-col gap-1.5 whitespace-normal">
      {winners.map((winner, index) => (
        <li key={`${winner.name}-${index}`} className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
          <span className="font-medium">{winner.name}</span>
          <Badge variant="outline" className="whitespace-nowrap">{RECIPIENT_TYPE_LABEL[winner.recipient_type]}</Badge>
        </li>
      ))}
    </ul>
  );
}
