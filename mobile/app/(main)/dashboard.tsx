import { DashboardScreen } from '@/components/DashboardScreen';
import { Gate } from '@/components/Gate';
import { Screen } from '@/ui/Screen';

export default function Dashboard() {
  return (
    <Gate for="staff">
      <Screen>
        <DashboardScreen />
      </Screen>
    </Gate>
  );
}
