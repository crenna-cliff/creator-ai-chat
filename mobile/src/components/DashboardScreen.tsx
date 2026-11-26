import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, View } from 'react-native';

import { getMetrics } from '@/api/chat';
import type { Bucket, MetricsSnapshot, MetricsSource, Ratio } from '@/api/types';
import { Card } from '@/ui/Card';
import { Chip } from '@/ui/Chip';
import { ErrorState } from '@/ui/ErrorState';
import { ScreenHeader } from '@/ui/ScreenHeader';
import { SkeletonList } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { MAX_CONTENT_WIDTH, spacing } from '@/ui/tokens';

export const DASHBOARD_POLL_MS = 5000;

const DASH = '–';

const MARKETS: Record<string, string> = {
  US: 'Amazon US',
  AU: 'Amazon Australia',
  ES: 'Amazon.es (Portugal)',
  none: 'Not market-specific',
};

export function percent(ratio: Ratio): string {
  return ratio.rate === null ? DASH : `${Math.round(ratio.rate * 100)}%`;
}

function counts(ratio: Ratio, noun: string): string {
  return ratio.denominator === 0 ? `No ${noun} yet` : `${ratio.count} of ${ratio.denominator} ${noun}`;
}

function seconds(ms: number | null): string {
  return ms === null ? DASH : `${(ms / 1000).toFixed(1)} s`;
}

function Tile({ title, value, detail, testID }: { title: string; value: string; detail: string; testID: string }) {
  return (
    <Card tone="alt" style={styles.tile} testID={testID} accessible accessibilityLabel={`${title}: ${value}. ${detail}`}>
      <Text variant="smallStrong">{title}</Text>
      <Text variant="metric">{value}</Text>
      <Text variant="small" tone="muted">
        {detail}
      </Text>
    </Card>
  );
}

function Breakdown({ title, rows, label }: { title: string; rows: Bucket[]; label: (key: string) => string }) {
  return (
    <Card tone="alt" style={styles.tile}>
      <Text variant="smallStrong">{title}</Text>
      {rows.length === 0 ? (
        <Text variant="small" tone="muted">
          None yet
        </Text>
      ) : null}
      {rows.map((row) => (
        <Text key={row.key} variant="small">
          {label(row.key)}: {row.count}
        </Text>
      ))}
    </Card>
  );
}

function Snapshot({ metrics }: { metrics: MetricsSnapshot }) {
  const { handoff, offers, generation, latency, shares } = metrics;

  return (
    <View style={styles.grid}>
      <Tile
        testID="metric-engaged"
        title="Engaged conversations"
        value={String(metrics.engaged_conversations)}
        detail="With a fan message or a handoff request"
      />
      <Tile
        testID="metric-handoff"
        title="Handoff rate"
        value={percent(handoff)}
        detail={`${counts(handoff, 'engaged conversations')} · ${handoff.requests} requests`}
      />
      <Tile
        testID="metric-offers"
        title="Offer acceptance"
        value={percent(offers)}
        detail={`${counts(offers, 'offers issued')} · ${offers.declined} declined · ${offers.silent} no answer`}
      />
      <Tile
        testID="metric-latency"
        title="AI reply latency (median)"
        value={seconds(latency.median_ms)}
        detail={`${latency.samples} successful replies`}
      />
      <Tile
        testID="metric-failures"
        title="Generation failures"
        value={percent(generation)}
        detail={`${counts(generation, 'attempts failed')} · ${generation.routed_to_human} routed to a human · ${generation.cancelled_by_pause} cancelled by a full pause`}
      />
      <Breakdown title={`Public link shares by market (${shares.total})`} rows={shares.by_market} label={(key) => MARKETS[key] ?? key} />
      <Breakdown
        title="Estimated origin of those conversations"
        rows={shares.by_origin}
        label={(key) => (key === 'unknown' ? 'Unknown' : key)}
      />
    </View>
  );
}

function Panel({ source }: { source: MetricsSource }) {
  return (
    <Card tone={source.simulated ? 'dashed' : 'default'} style={styles.panel} testID={`panel-${source.source}`}>
      <Text accessibilityRole="header" aria-level={2} variant="heading">
        {source.label}
      </Text>
      <Chip
        label={source.simulated ? 'Simulated data' : 'Live data'}
        tone={source.simulated ? 'warning' : 'success'}
        icon={source.simulated ? 'flask-outline' : 'pulse'}
      />
      <Snapshot metrics={source.metrics} />
    </Card>
  );
}

export function DashboardScreen() {
  const [refreshing, setRefreshing] = useState(false);
  const metrics = useQuery({ queryKey: ['metrics'], queryFn: getMetrics, refetchInterval: DASHBOARD_POLL_MS });

  return (
    <View style={styles.screen}>
      <ScreenHeader title="Dashboard" />
      <ScrollView
        contentContainerStyle={styles.container}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void metrics.refetch().finally(() => setRefreshing(false));
            }}
          />
        }
      >
        {metrics.isPending ? <SkeletonList rows={4} label="Loading the dashboard" /> : null}
        {metrics.isError ? (
          <ErrorState message="The dashboard could not be loaded." onRetry={() => void metrics.refetch()} retrying={metrics.isFetching} />
        ) : null}
        {metrics.data?.sources.map((source) => <Panel key={source.source} source={source} />)}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  container: { padding: spacing.lg, gap: spacing.lg, maxWidth: MAX_CONTENT_WIDTH + 200, width: '100%', alignSelf: 'center' },
  panel: { gap: spacing.md, padding: spacing.lg },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  tile: { flexGrow: 1, flexBasis: 220, gap: 2, borderWidth: 0 },
});
