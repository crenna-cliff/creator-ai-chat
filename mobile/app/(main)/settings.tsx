import { useSession } from '@/chat/session';
import { Gate } from '@/components/Gate';
import { SettingsScreen } from '@/components/SettingsScreen';
import { Screen } from '@/ui/Screen';

export default function Settings() {
  const { user } = useSession();

  return (
    <Gate for="any">
      <Screen>{user ? <SettingsScreen user={user} /> : null}</Screen>
    </Gate>
  );
}
