import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from '@/components/ui/popover';
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { Info } from 'lucide-react';

interface AccreditationStatusProps {
  accredited: boolean;
  label: string;
  hints: string[];
  /** No celular não há mouse: os detalhes abrem com um toque. */
  openOnTap?: boolean;
}

export function AccreditationStatus({
  accredited,
  label,
  hints,
  openOnTap = false,
}: AccreditationStatusProps) {
  const badgeClass = cn(
    'inline-flex items-center gap-1 rounded-full font-medium',
    openOnTap ? 'px-2 py-0.5 text-[10px]' : 'px-2.5 py-0.5 text-xs',
    accredited ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800',
  );

  if (!hints?.length) return <span className={badgeClass}>{label}</span>;

  const trigger = (
    <button type="button" className={cn(badgeClass, 'cursor-help')}>
      {label}
      <Info className="h-3 w-3 opacity-60" aria-hidden />
    </button>
  );
  const details = (
    <ul className="space-y-1.5 text-left leading-relaxed">
      {hints.map((hint) => (
        <li key={hint}>{hint}</li>
      ))}
    </ul>
  );

  if (openOnTap) {
    return (
      <Popover>
        <PopoverTrigger asChild>{trigger}</PopoverTrigger>
        <PopoverContent className="w-64 p-3 text-xs">{details}</PopoverContent>
      </Popover>
    );
  }

  return (
    <Tooltip>
      <TooltipTrigger asChild>{trigger}</TooltipTrigger>
      <TooltipContent className="max-w-72 p-3">{details}</TooltipContent>
    </Tooltip>
  );
}
