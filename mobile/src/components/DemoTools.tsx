import { useMutation, useQueryClient } from '@tanstack/react-query';
import { StyleSheet, View } from 'react-native';

import { setDemoLocation } from '@/api/chat';
import type { Routing, Thread } from '@/api/types';
import { flag } from '@/chat/handles';

import { Text } from '@/ui/Text';
import { radius, spacing, useTheme } from '@/ui/tokens';

import { Choice } from './Choice';

interface Props {
  conversationId: number;
  routing: Routing;
}

export function DemoTools({ conversationId, routing }: Props) {
  const theme = useTheme();
  const queryClient = useQueryClient();
  const fixtureCountry = routing.origin_source === 'demo_fixture' ? routing.origin_country : null;

  const apply = useMutation({
    mutationFn: ({ country, locale }: { country: string | null; locale: string }) =>
      setDemoLocation(conversationId, country, locale),
    onSuccess: (next) => queryClient.setQueryData<Thread>(['settings-thread', conversationId], next),
  });

  return (
    <View style={[styles.section, { borderColor: theme.borderStrong }]} testID="demo-tools">
      <Text accessibilityRole="header" aria-level={2} variant="heading">
        Demo tools — simulated location
      </Text>
      <Text variant="small" tone="muted">
        Simulated location for trying regional links — demo only.
      </Text>

      <Text variant="smallStrong" tone="muted">Simulated location</Text>
      <View accessibilityRole="radiogroup" accessibilityLabel="Simulated location" style={styles.choices}>
        <Choice
          label="Simulated location: none"
          text="None (use the app locale)"
          selected={fixtureCountry === null}
          disabled={apply.isPending}
          onPress={() => apply.mutate({ country: null, locale: routing.locale })}
        />
        {routing.shopping_countries.map((option) => (
          <Choice
            key={option.code}
            label={`Simulated location: ${option.name}`}
            text={`${flag(option.code)} ${option.name}`}
            selected={fixtureCountry === option.code}
            disabled={apply.isPending}
            onPress={() => apply.mutate({ country: option.code, locale: routing.locale })}
          />
        ))}
      </View>

      <Text variant="smallStrong" tone="muted">App locale override</Text>
      <View accessibilityRole="radiogroup" accessibilityLabel="App locale override" style={styles.choices}>
        {routing.demo_locales.map((locale) => (
          <Choice
            key={locale.code}
            label={`App locale: ${locale.name}`}
            text={`${locale.code} · ${locale.name}`}
            selected={routing.locale === locale.code}
            disabled={apply.isPending}
            onPress={() => apply.mutate({ country: fixtureCountry, locale: locale.code })}
          />
        ))}
      </View>

      <Text variant="small">
        Estimated origin now: {routing.origin_country ?? 'unknown'}
        {routing.origin_source ? ` (${routing.origin_source === 'demo_fixture' ? 'simulated' : 'from the app locale'})` : ''}
      </Text>
      {apply.isError ? (
        <Text accessibilityRole="alert" variant="small" tone="danger">
          The demo setting could not be changed. Try again.
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  section: { gap: spacing.sm, padding: spacing.md, borderWidth: 1, borderStyle: 'dashed', borderRadius: radius.sm },
  choices: { gap: spacing.sm },
});
