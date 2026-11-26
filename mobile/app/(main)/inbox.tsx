import { useSession } from '@/chat/session';
import { Gate } from '@/components/Gate';
import { InboxScreen } from '@/components/InboxScreen';
import { Screen } from '@/ui/Screen';

export default function Inbox() {
  const { user } = useSession();

  return (
    <Gate for="staff">
      <Screen>{user ? <InboxScreen user={user} /> : null}</Screen>
    </Gate>
  );
}
