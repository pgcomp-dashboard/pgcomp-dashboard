import AppLogo from "@/components/AppLogo";
import { Button } from "@/components/ui/button";
import {
  Form,
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
} from "@/components/ui/form";
import { Input } from "@/components/ui/input";
import useAuth from "@/hooks/auth";
import { useFormErrorToast } from "@/hooks/useFormErrorToast";
import { parseApiError } from "@/services/http-client";
import { authService } from "@/services/modules/auth.service";
import { ApiError } from "@/types/common";
import { internalPath } from "@/utils/redirect";
import { zodResolver } from "@hookform/resolvers/zod";
import { Eye, EyeOff } from "lucide-react";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { Link, useNavigate, useSearchParams } from "react-router";
import { toast } from "sonner";
import { z } from "zod";

export interface User {
  name: string;
  role: string;
  is_approved: boolean;
}

const formSchema = z.object({
  email: z.string().email("Email inválido!"),
  password: z.string().min(1, "Senha muito curta!"),
});

export default function LoginPage() {
  const auth = useAuth();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const redirect = internalPath(searchParams.get("redirect"));
  const redirectTo = redirect ?? "/admin";
  const [showPassword, setShowPassword] = useState<boolean>(false);

  const form = useForm<z.infer<typeof formSchema>>({
    resolver: zodResolver(formSchema),
    defaultValues: {
      email: "",
      password: "",
    },
  });

  useFormErrorToast(form.formState.errors);

  async function onSubmit(values: z.infer<typeof formSchema>) {
    try {
      const response = await authService.login(values.email, values.password);

      const user: User = {
        name: response.name,
        role: response.role,
        is_approved: response.is_approved,
      };

      auth?.login(response.token, user);

      navigate(redirectTo, { replace: true });
    } catch (e: unknown) {
      const error = e as ApiError;
      console.error("Failed to login", error);
      const errorMessages = error.errors?.map((item) => item.description) ?? [];
      const isCredentialsError =
        (error.code === 401 || error.code === 422) &&
        errorMessages.some((message) =>
          /credential|credencial|these credentials|invalid (email|password)|incorrect (email|password)|senha (incorreta|inválida)|e-mail (incorreto|inválido)/i.test(
            message,
          ),
        );

      toast.error(
        isCredentialsError
          ? "E-mail ou senha incorretos."
          : parseApiError(error),
      );
    }
  }

  return (
    <div className="flex min-h-svh flex-col items-center justify-center gap-4 sm:gap-6 p-4 sm:p-6 md:p-10">
      <div className="w-full max-w-sm">
        <div className="flex flex-col gap-6 sm:gap-8">
          <div className="flex flex-col items-center sm:gap-4">
            <Link to="/" className="flex flex-col items-center font-medium">
              <div className="sm:mb-8 flex items-center justify-center">
                <AppLogo />
              </div>
            </Link>
            <h1 className="text-lg sm:text-xl font-medium">
              Entrar na sua conta
            </h1>
          </div>
          <div className="rounded-md border p-12">
            <Form {...form}>
              <form onSubmit={form.handleSubmit(onSubmit)}>
                <div className="grid gap-6">
                  <div className="grid gap-2">
                    <FormField
                      control={form.control}
                      name="email"
                      render={({ field }) => (
                        <FormItem>
                          <FormLabel>E-mail</FormLabel>
                          <FormControl>
                            <Input
                              placeholder="example@example.com"
                              {...field}
                            />
                          </FormControl>
                          <FormDescription>
                            O e-mail do seu usuário.
                          </FormDescription>
                        </FormItem>
                      )}
                    />
                  </div>
                  <div className="grid gap-2">
                    <FormField
                      control={form.control}
                      name="password"
                      render={({ field }) => (
                        <FormItem>
                          <FormLabel>Senha</FormLabel>
                          <FormControl>
                            <div className="relative">
                              <Input
                                type={showPassword ? "text" : "password"}
                                placeholder="••••••••"
                                className="pr-10"
                                {...field}
                              />
                              <Button
                                type="button"
                                variant="ghost"
                                size="lg"
                                className="absolute right-0 top-0 h-full px-3 py-2 hover:bg-transparent [&_svg]:size-6"
                                onClick={() => setShowPassword(!showPassword)}
                              >
                                {showPassword ? (
                                  <EyeOff
                                    className="text-muted-foreground"
                                    aria-hidden="true"
                                  />
                                ) : (
                                  <Eye
                                    className="text-muted-foreground"
                                    aria-hidden="true"
                                  />
                                )}
                                <span className="sr-only">
                                  {showPassword
                                    ? "Esconder senha"
                                    : "Mostrar senha"}
                                </span>
                              </Button>
                            </div>
                          </FormControl>
                          <FormDescription>
                            A senha do seu usuário.
                          </FormDescription>
                        </FormItem>
                      )}
                    />
                  </div>
                  <Button type="submit" disabled={form.formState.isSubmitting}>
                    Entrar
                  </Button>
                  <div className="flex text-center justify-between gap-4">
                    <Link to={redirect ? `/register?redirect=${encodeURIComponent(redirect)}` : "/register"}>
                      <u>Criar conta</u>
                    </Link>
                    <Link to="/forgot-password">
                      <u>Recuperar senha</u>
                    </Link>
                  </div>
                </div>
              </form>
            </Form>
          </div>
          <Link to="/premios" className="text-center text-sm">
            <u>Ver prêmios do programa</u>
          </Link>
        </div>
      </div>
    </div>
  );
}
