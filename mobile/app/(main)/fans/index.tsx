import { FansScreen } from '@/components/FansScreen';
import { Gate } from '@/components/Gate';
import { Screen } from '@/ui/Screen';

export default function Fans() {
  return (
    <Gate for="staff">
      <Screen>
        <FansScreen />
      </Screen>
    </Gate>
  );
}
