import { Button } from '@/components/ui/button';
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
} from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { NationalitySelect } from '@/features/users/components/NationalitySelect';
import { useFormErrorToast } from '@/hooks/useFormErrorToast';
import { UseFormReturn } from 'react-hook-form';
import { UserConfigFormValues } from '../types';

interface UserGeneralFormProps {
  form: UseFormReturn<UserConfigFormValues>;
  onSubmit: (values: UserConfigFormValues) => Promise<void>;
  isStudent?: boolean;
}

export function UserGeneralForm({
  form,
  onSubmit,
  isStudent = false,
}: UserGeneralFormProps) {
  useFormErrorToast(form.formState.errors);

  return (
    <Form {...form}>
      <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-8">
        <FormField
          control={form.control}
          name="name"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Nome:</FormLabel>
              <FormControl>
                <Input
                  {...field}
                  className={
                    !form.formState.dirtyFields.name
                      ? 'text-muted-foreground/60'
                      : 'text-foreground font-medium'
                  }
                />
              </FormControl>
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name="email"
          render={({ field }) => (
            <FormItem>
              <FormLabel>
                {isStudent ? 'Email principal (UFBA / login):' : 'Email:'}
              </FormLabel>
              <FormControl>
                <Input
                  {...field}
                  type="email"
                  className={
                    !form.formState.dirtyFields.email
                      ? 'text-muted-foreground/60'
                      : 'text-foreground font-medium'
                  }
                />
              </FormControl>
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name="nationality"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Nacionalidade</FormLabel>
              <FormControl>
                <NationalitySelect {...field} />
              </FormControl>
            </FormItem>
          )}
        />

        <FormField
          control={form.control}
          name="is_external"
          render={({ field }) => (
            <FormItem className="flex flex-row items-center justify-between rounded-lg border p-4 shadow-sm">
              <div className="space-y-0.5">
                <FormLabel>Externo ao PGCOMP</FormLabel>
                <div className="text-[0.8rem] text-muted-foreground">
                  Indique se você é externo ao programa.
                </div>
              </div>
              <FormControl>
                <Switch
                  checked={field.value}
                  onCheckedChange={field.onChange}
                />
              </FormControl>
            </FormItem>
          )}
        />
        {isStudent && (
          <FormField
            control={form.control}
            name="secondary_email"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Email alternativo:</FormLabel>
                <FormControl>
                  <Input
                    {...field}
                    type="email"
                    value={field.value ?? ''}
                    placeholder="voce@email.com"
                  />
                </FormControl>
              </FormItem>
            )}
          />
        )}
        <div className="grid grid-cols-2 gap-4">
          <FormField
            control={form.control}
            name="registration"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Matrícula (Estudante):</FormLabel>
                <FormControl>
                  <Input
                    {...field}
                    value={field.value || ''}
                    className={
                      !form.formState.dirtyFields.registration
                        ? 'text-muted-foreground/60'
                        : 'text-foreground font-medium'
                    }
                  />
                </FormControl>
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="siape"
            render={({ field }) => (
              <FormItem>
                <FormLabel>SIAPE (Professor):</FormLabel>
                <FormControl>
                  <Input
                    {...field}
                    value={field.value || ''}
                    className={
                      !form.formState.dirtyFields.siape
                        ? 'text-muted-foreground/60'
                        : 'text-foreground font-medium'
                    }
                  />
                </FormControl>
              </FormItem>
            )}
          />
        </div>
        {isStudent && (
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <FormField
              control={form.control}
              name="enrollment_year"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Ano de ingresso:</FormLabel>
                  <FormControl>
                    <Input
                      {...field}
                      type="number"
                      min={1900}
                      max={2100}
                      value={field.value ?? ''}
                      onChange={(event) => {
                        const value = event.target.value;
                        field.onChange(value === '' ? null : Number(value));
                      }}
                    />
                  </FormControl>
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="enrollment_semester"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Semestre de ingresso:</FormLabel>
                  <Select
                    value={field.value == null ? 'none' : String(field.value)}
                    onValueChange={(value) => {
                      field.onChange(value === 'none' ? null : Number(value));
                    }}
                  >
                    <FormControl>
                      <SelectTrigger>
                        <SelectValue placeholder="Selecione o semestre" />
                      </SelectTrigger>
                    </FormControl>
                    <SelectContent>
                      <SelectItem value="none">Não informado</SelectItem>
                      <SelectItem value="1">1º semestre</SelectItem>
                      <SelectItem value="2">2º semestre</SelectItem>
                    </SelectContent>
                  </Select>
                </FormItem>
              )}
            />
          </div>
        )}
        <FormField
          control={form.control}
          name="lattes_url"
          render={({ field }) => (
            <FormItem>
              <FormLabel>URL Lattes:</FormLabel>
              <FormControl>
                <Input
                  {...field}
                  value={field.value || ''}
                  className={
                    !form.formState.dirtyFields.lattes_url
                      ? 'text-muted-foreground/60'
                      : 'text-foreground font-medium'
                  }
                />
              </FormControl>
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name="pq"
          render={({ field }) => (
            <FormItem className="flex flex-row items-center justify-between rounded-lg border p-4 shadow-sm">
              <div className="space-y-0.5">
                <FormLabel>Bolsista PQ</FormLabel>
                <div className='text-[0.8rem] text-muted-foreground'>
                  Indique se você possui bolsa de produtividade em pesquisa.
                </div>
              </div>
              <FormControl>
                <Switch
                  checked={field.value || false}
                  onCheckedChange={field.onChange}
                />
              </FormControl>
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name="orcid"
          render={({ field }) => (
            <FormItem>
              <FormLabel>ORCID:</FormLabel>
              <FormControl>
                <Input
                  {...field}
                  value={field.value || ''}
                  placeholder="0000-0000-0000-0000"
                  className={
                    !form.formState.dirtyFields.orcid
                      ? 'text-muted-foreground/60'
                      : 'text-foreground font-medium'
                  }
                />
              </FormControl>
            </FormItem>
          )}
        />
        <Button type="submit" disabled={form.formState.isSubmitting}>
          {form.formState.isSubmitting ? 'Atualizando...' : 'Atualizar'}
        </Button>
      </form>
    </Form>
  );
}
