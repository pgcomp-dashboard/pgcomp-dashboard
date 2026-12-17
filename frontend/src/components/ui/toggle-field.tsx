import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";

/** Linha com rótulo e chave; tocar em qualquer ponto do rótulo também alterna. */
export function ToggleField({
  id,
  label,
  checked,
  onChange,
}: {
  id: string;
  label: string;
  checked: boolean;
  onChange: (checked: boolean) => void;
}) {
  return (
    <div className="flex min-h-11 items-center rounded-md border pr-3 sm:min-h-9 sm:self-end">
      <Label htmlFor={id} className="flex-1 cursor-pointer self-stretch px-3">
        {label}
      </Label>
      <Switch id={id} checked={checked} onCheckedChange={onChange} />
    </div>
  );
}
