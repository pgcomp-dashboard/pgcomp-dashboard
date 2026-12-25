import * as React from 'react';

import { cn } from '@/lib/utils';

function Textarea({ className, rows, style, ...props }: React.ComponentProps<'textarea'>) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        'border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive dark:bg-input/30 flex field-sizing-content min-h-16 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
        className,
      )}
      rows={rows}
      // field-sizing-content ignora o atributo rows; a altura mínima passa a representá-lo.
      style={rows ? { minHeight: `max(4rem, calc(${rows}lh + 1rem + 2px))`, ...style } : style}
      {...props}
    />
  );
}

export { Textarea };
