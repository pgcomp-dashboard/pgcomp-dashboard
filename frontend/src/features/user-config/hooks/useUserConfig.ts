import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { toast } from 'sonner';

import useAuth from '@/hooks/auth';
import { parseApiError } from '@/services/http-client';
import { adminService } from '@/services/modules/admin.service';
import { authService } from '@/services/modules/auth.service';
import { userService } from '@/services/modules/user.service';
import { RequestBodyType } from '@/types/common';
import { User } from '@/types/user';
import {
  updatePasswordFormSchema,
  UpdatePasswordFormValues,
  userConfigFormSchema,
  studentUserConfigFormSchema,
  UserConfigFormValues,
} from '../types';

export function useUserConfig() {
  const auth = useAuth();
  const queryClient = useQueryClient();
  const [ userInfo, setUserInfo ] = useState<User | undefined>(undefined);

  useEffect(() => {
    async function fetchPersonalInfo() {
      try {
        const info = await userService.getUser();
        setUserInfo(info);
      } catch (err) {
        console.error('Erro ao carregar Informações do Usuário:', err);
      }
    }
    fetchPersonalInfo();
  }, []);

  const generalForm = useForm<UserConfigFormValues>({
    resolver: zodResolver(
      userInfo?.type === 'student'
        ? studentUserConfigFormSchema
        : userConfigFormSchema,
    ),
    defaultValues: {
      name: '',
      email: '',
      secondary_email: '',
      registration: '',
      enrollment_year: null,
      enrollment_semester: null,
      siape: 0,
      lattes_url: '',
      pq: false,
      is_external: false,
      orcid: '',
    },
    values: userInfo
      ? {
        name: userInfo.name,
        nationality: userInfo.nationality || undefined,
        email: userInfo.email ?? '',
        secondary_email: userInfo.secondary_email ?? '',
        registration: userInfo.type === 'student' ? String(userInfo.registration) : '',
        enrollment_year: userInfo.type === 'student' ? userInfo.enrollment_year ?? null : null,
        enrollment_semester: userInfo.type === 'student' ? userInfo.enrollment_semester ?? null : null,
        siape: userInfo.type === 'professor' ? userInfo.siape : 0,
        lattes_url: userInfo.type !== 'manager' ? (userInfo.lattes_url ?? '') : '',
        pq: userInfo.type === 'professor' ? userInfo.pq : false,
        is_external: userInfo.is_external ?? false,
        orcid: userInfo.type === 'professor' ? userInfo.orcid ?? '' : '',
      }
      : undefined,
    resetOptions: {
      keepDirtyValues: true,
    },
  });

  const passwordForm = useForm<UpdatePasswordFormValues>({
    resolver: zodResolver(updatePasswordFormSchema),
    defaultValues: {
      password: '',
      confirmPassword: '',
    },
  });

  const onGeneralSubmit = async (values: UserConfigFormValues) => {
    try {
      const payload = { ...values };
      if (userInfo?.type !== 'student') {
        delete payload.enrollment_year;
        delete payload.enrollment_semester;
      }
      await userService.updateUser(payload);
      setUserInfo((current) =>
        current
          ? {
            ...current,
            email: values.email,
            nationality: values.nationality,
            secondary_email: values.secondary_email ?? null,
            is_external: values.is_external,
            ...(current.type === 'student'
              ? {
                enrollment_year: values.enrollment_year ?? null,
                enrollment_semester: values.enrollment_semester ?? null,
              }
              : {}),
          }
          : current,
      );
      queryClient.invalidateQueries({ queryKey: [ 'auth-user' ] });
      toast.success('Informações atualizadas com sucesso!');
    } catch (err) {
      toast.error(parseApiError(err));
    }
  };

  const onPasswordSubmit = async (values: UpdatePasswordFormValues) => {
    const payload: RequestBodyType = {
      password: values.password,
      password_confirmation: values.confirmPassword,
    };
    try {
      await authService.updateUserPassword(payload);
      toast.success('Senha atualizada com sucesso!');
      passwordForm.reset();
    } catch (err) {
      console.error('Erro ao mudar senha:', err);
      toast.error('Erro ao mudar senha.');
    }
  };

  // Admin Request logic
  const adminStatusQueryKey = [ 'admin-status' ];

  const {
    data: adminStatus,
    isLoading: isLoadingAdminStatus,
    error: errorAdminStatus,
  } = useQuery({
    queryKey: adminStatusQueryKey,
    queryFn: async () => {
      const response = await adminService.getAdminStatus();
      return response.data as 'pending' | 'approved' | 'rejected' | null;
    },
    enabled: !auth?.isAdmin,
  });

  const requestAdminMutation = useMutation({
    mutationFn: () => adminService.requestAdmin(),
    onSuccess: () => {
      queryClient.setQueryData(adminStatusQueryKey, 'pending');
      toast.success(
        'Solicitação enviada com sucesso! Aguarde, um administrador irá analisar o pedido.',
      );
    },
    onError: (err: Error) => {
      console.error('Erro ao solicitar admin:', err);
      toast.error(parseApiError(err) || 'Erro ao solicitar admin.');
    },
  });

  return {
    auth,
    userInfo,
    generalForm,
    passwordForm,
    onGeneralSubmit,
    onPasswordSubmit,
    adminState: {
      status: adminStatus,
      isLoading: isLoadingAdminStatus,
      error: errorAdminStatus,
      requestAdmin: () => requestAdminMutation.mutate(),
      isRequesting: requestAdminMutation.isPending,
    },
  };
}
