import { Redirect, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { safeReturnPath } from '@/chat/returnTo';
import { useSession } from '@/chat/session';
import { SkeletonList } from '@/ui/Skeleton';

import { LoginForm } from './LoginForm';
import { MyChatsScreen } from './MyChatsScreen';

export function HomeScreen() {
  const { user, loading, signIn } = useSession();
  const [error, setError] = useState<string | null>(null);
  const { next } = useLocalSearchParams<{ next?: string }>();

  if (loading) {
    return <SkeletonList rows={3} label="Loading" />;
  }

  if (!user) {
    return (
      <LoginForm
        busy={signIn.isPending}
        error={error}
        onSubmit={(email, password) => {
          setError(null);
          signIn.mutate(
            { email, password },
            {
              onError: (e) =>
                setError(e instanceof ApiError && e.status === 401 ? 'Wrong email or password.' : 'Sign in failed. Try again.'),
            },
          );
        }}
      />
    );
  }

  const returnTo = safeReturnPath(next);
  if (returnTo) {
    return <Redirect href={returnTo} />;
  }

  return user.role === 'fan' ? <MyChatsScreen /> : <Redirect href="/inbox" />;
}
