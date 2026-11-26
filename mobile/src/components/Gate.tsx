import { Redirect, usePathname } from 'expo-router';
import type { ReactNode } from 'react';

import type { Role } from '@/api/types';
import { useSession } from '@/chat/session';
import { SkeletonList } from '@/ui/Skeleton';

type Audience = 'fan' | 'staff' | 'any';

const ALLOWED: Record<Audience, Role[]> = { fan: ['fan'], staff: ['creator', 'team'], any: ['fan', 'creator', 'team'] };

export function Gate({ for: audience, children }: { for: Audience; children: ReactNode }) {
  const { user, loading } = useSession();
  const pathname = usePathname();

  if (loading) {
    return <SkeletonList rows={3} label="Loading" />;
  }
  if (!user) {
    return <Redirect href={{ pathname: '/', params: { next: pathname } }} />;
  }
  if (!ALLOWED[audience].includes(user.role)) {
    return <Redirect href="/" />;
  }

  return <>{children}</>;
}
