import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';

import { saveShoppingCountry } from '@/api/chat';
import type { Routing, Thread } from '@/api/types';
import { flag } from '@/chat/handles';
import { Button } from '@/ui/Button';
import { Text } from '@/ui/Text';
import type { ToastTone } from '@/ui/Toast';
import { spacing } from '@/ui/tokens';

import { Choice } from './Choice';

interface Props {
  conversationId: number;
  routing: Routing;
  onSaved: (message: string, tone?: ToastTone) => void;
}

export function ShoppingRegionSettings({ conversationId, routing, onSaved }: Props) {
  const queryClient = useQueryClient();
  const [choice, setChoice] = useState<string | null>(routing.saved_shopping_country);

  const save = useMutation({
    mutationFn: (country: string | null) => saveShoppingCountry(conversationId, country),
    onSuccess: (next) => {
      queryClient.setQueryData<Thread>(['settings-thread', conversationId], next);
      onSaved('Saved. New links will use this region.');
    },
  });

  function select(country: string | null) {
    if (country === choice && !save.isError) {
      return;
    }
    setChoice(country);
    save.mutate(country);
  }

  return (
    <View style={styles.section} testID="shopping-region">
      <Text accessibilityRole="header" aria-level={2} variant="heading">
        Shopping region
      </Text>
      <Text variant="small" tone="muted">
        Where Nova’s shop links open. Saved when you pick.
      </Text>
      <View accessibilityRole="radiogroup" accessibilityLabel="Shopping region" style={styles.choices}>
        <Choice label="Automatic" selected={choice === null} disabled={save.isPending} onPress={() => select(null)} />
        {routing.shopping_countries.map((option) => (
          <Choice
            key={option.code}
            label={option.name}
            text={`${flag(option.code)} ${option.name}`}
            selected={choice === option.code}
            disabled={save.isPending}
            onPress={() => select(option.code)}
          />
        ))}
      </View>
      {save.isPending ? (
        <Text variant="small" tone="muted">
          Saving…
        </Text>
      ) : null}
      {save.isError ? (
        <View style={styles.failed}>
          <Text accessibilityRole="alert" variant="smallStrong" tone="danger">
            Your shopping region was not saved. Try again.
          </Text>
          <Button label="Retry saving shopping region" text="Retry" variant="secondary" onPress={() => save.mutate(choice)} />
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  section: { gap: spacing.sm },
  choices: { gap: spacing.sm },
  failed: { gap: spacing.sm },
});
