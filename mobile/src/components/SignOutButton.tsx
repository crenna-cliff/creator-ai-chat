import { useSession } from '@/chat/session';
import { Button } from '@/ui/Button';

export function SignOutButton() {
  const { signOut } = useSession();

  return <Button label="Sign out" variant="secondary" icon="log-out-outline" loading={signOut.isPending} onPress={() => signOut.mutate()} />;
}
