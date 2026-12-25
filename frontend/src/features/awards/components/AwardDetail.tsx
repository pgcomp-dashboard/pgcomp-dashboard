import { ReactNode } from 'react';

/** Um campo rotulado dos detalhes do prêmio; fica dentro de um `<dl>`. */
export function AwardDetail({ label, className, children }: { label: string; className?: string; children: ReactNode }) {
  return (
    <div className={className}>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="mt-0.5 wrap-anywhere">{children}</dd>
    </div>
  );
}
