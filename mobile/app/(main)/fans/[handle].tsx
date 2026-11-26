import { useLocalSearchParams } from 'expo-router';

import { handleFromParam } from '@/chat/handles';
import { useSession } from '@/chat/session';
import { Gate } from '@/components/Gate';
import { HandleChat } from '@/components/HandleChat';
import { Screen } from '@/ui/Screen';

export default function FanThread() {
  const { handle } = useLocalSearchParams<{ handle: string }>();
  const { user } = useSession();

  return (
    <Gate for="staff">
      <Screen>{user ? <HandleChat handle={handleFromParam(handle)} viewerRole={user.role} /> : null}</Screen>
    </Gate>
  );
}
