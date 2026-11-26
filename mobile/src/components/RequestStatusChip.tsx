import type { ThreadRequest } from '@/api/types';
import { Chip } from '@/ui/Chip';

export function RequestStatusChip({ request }: { request: ThreadRequest }) {
  return (
    <Chip
      label={request.status_label}
      accessibilityLabel={`Request status: ${request.status_label}`}
      tone={request.status === 'answered' ? 'success' : request.status === 'claimed' ? 'primary' : 'warning'}
      icon={request.status === 'answered' ? 'checkmark-circle' : request.status === 'claimed' ? 'person' : 'time-outline'}
      testID={`request-status-${request.id}`}
    />
  );
}
