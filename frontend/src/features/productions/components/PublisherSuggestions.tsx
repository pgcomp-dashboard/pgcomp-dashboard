import { Publisher } from '@/types/academic';
import { Lightbulb } from 'lucide-react';
import { usePublisherSuggestions } from '../hooks/usePublisherSuggestions';

interface PublisherSuggestionsProps {
  publisher: Publisher | null;
  onSelect: (publisher: Publisher) => void;
}

/** "Você quis dizer…?" para conferência pendente: o sistema sugere, a pessoa escolhe. */
export function PublisherSuggestions({ publisher, onSelect }: PublisherSuggestionsProps) {
  const { data: suggestions = [] } = usePublisherSuggestions(publisher);

  if (suggestions.length === 0) return null;

  return (
    <div className="rounded-md border border-amber-200 bg-amber-50 p-3 space-y-2">
      <p className="flex items-center gap-2 text-sm font-medium text-amber-900">
        <Lightbulb className="h-4 w-4" />
        Esta conferência está sem Qualis. Você quis dizer:
      </p>
      {suggestions.map((s) => (
        <button
          key={s.id}
          type="button"
          onClick={() => onSelect(s)}
          className="w-full rounded-md border bg-background px-3 py-2 text-left text-sm transition-colors hover:bg-muted"
        >
          <div className="font-medium">{s.name}</div>
          <div className="flex justify-between text-xs text-muted-foreground">
            <span>Sigla: {s.initials || 'N/A'}</span>
            <span className="font-semibold text-primary">
              Qualis: {s.stratum_qualis?.code || 'N/A'}
            </span>
          </div>
        </button>
      ))}
      <p className="text-xs text-amber-900/80">Escolha uma opção e clique em Salvar alterações.</p>
    </div>
  );
}
