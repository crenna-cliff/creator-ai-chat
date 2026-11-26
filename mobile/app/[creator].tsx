import { useLocalSearchParams } from 'expo-router';

import { handleFromParam } from '@/chat/handles';
import { Gate } from '@/components/Gate';
import { HandleChat } from '@/components/HandleChat';
import { Screen } from '@/ui/Screen';

export default function FanChat() {
  const { creator } = useLocalSearchParams<{ creator: string }>();

  return (
    <Gate for="fan">
      <Screen edges={['top', 'bottom']}>
        <HandleChat handle={handleFromParam(creator)} viewerRole="fan" />
      </Screen>
    </Gate>
  );
}
