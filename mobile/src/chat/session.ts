import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { router } from 'expo-router';

import { getMe, login, logout } from '@/api/chat';

export function useSession() {
  const queryClient = useQueryClient();
  const me = useQuery({ queryKey: ['me'], queryFn: getMe, staleTime: Infinity });

  const signIn = useMutation({
    mutationFn: ({ email, password }: { email: string; password: string }) => login(email, password),
    onSuccess: (user) => queryClient.setQueryData(['me'], user),
  });

  const signOut = useMutation({
    mutationFn: logout,
    onSuccess: () => {
      router.replace('/');
      queryClient.clear();
      queryClient.setQueryData(['me'], null);
    },
  });

  return { user: me.data, loading: me.isPending, signIn, signOut };
}
