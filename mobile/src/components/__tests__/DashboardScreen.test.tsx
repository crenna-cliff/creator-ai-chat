import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react-native';

import * as api from '@/api/chat';
import type { MetricsReport, MetricsSnapshot, MetricsSource } from '@/api/types';

import { DashboardScreen, percent } from '../DashboardScreen';

jest.mock('@/api/chat');
jest.mock('expo-router', () => ({ Link: 'Text' }));

const mocked = jest.mocked(api);

const empty: MetricsSnapshot = {
  events: 0,
  engaged_conversations: 0,
  handoff: { count: 0, denominator: 0, rate: null, requests: 0 },
  offers: { count: 0, denominator: 0, rate: null, issued: 0, accepted: 0, declined: 0, silent: 0 },
  shares: { total: 0, by_market: [], by_origin: [] },
  latency: { median_ms: null, samples: 0 },
  generation: { count: 0, denominator: 0, rate: null, successful: 0, failed: 0, routed_to_human: 0, cancelled_by_pause: 0 },
};

const sample: MetricsSnapshot = {
  events: 40,
  engaged_conversations: 10,
  handoff: { count: 3, denominator: 10, rate: 0.3, requests: 4 },
  offers: { count: 2, denominator: 4, rate: 0.5, issued: 4, accepted: 2, declined: 1, silent: 1 },
  shares: {
    total: 10,
    by_market: [
      { key: 'none', count: 5 },
      { key: 'AU', count: 2 },
    ],
    by_origin: [
      { key: 'US', count: 4 },
      { key: 'unknown', count: 1 },
    ],
  },
  latency: { median_ms: 2950, samples: 10 },
  generation: { count: 2, denominator: 12, rate: 2 / 12, successful: 10, failed: 2, routed_to_human: 2, cancelled_by_pause: 1 },
};

function report(live: MetricsSnapshot, seeded: MetricsSnapshot): MetricsReport {
  const sources: MetricsSource[] = [
    { source: 'live', label: 'Live demo activity', simulated: false, metrics: live },
    { source: 'seeded', label: 'Seeded sample data (simulated, not real fan activity)', simulated: true, metrics: seeded },
  ];
  return { sources };
}

async function renderDashboard() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity } } });
  await render(
    <QueryClientProvider client={client}>
      <DashboardScreen />
    </QueryClientProvider>,
  );
}

describe('DashboardScreen', () => {
  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('shows counts beside rates and labels live and simulated data apart', async () => {
    mocked.getMetrics.mockResolvedValue(report(empty, sample));

    await renderDashboard();

    const seeded = await screen.findByTestId('panel-seeded');
    expect(screen.getByRole('header', { name: 'Seeded sample data (simulated, not real fan activity)' })).toBeOnTheScreen();
    expect(within(seeded).getByText('Simulated data')).toBeOnTheScreen();
    expect(within(screen.getByTestId('panel-live')).getByText('Live data')).toBeOnTheScreen();

    const handoff = within(seeded).getByTestId('metric-handoff');
    expect(within(handoff).getByText('30%')).toBeOnTheScreen();
    expect(within(handoff).getByText('3 of 10 engaged conversations · 4 requests')).toBeOnTheScreen();

    const offers = within(seeded).getByTestId('metric-offers');
    expect(within(offers).getByText('50%')).toBeOnTheScreen();
    expect(within(offers).getByText('2 of 4 offers issued · 1 declined · 1 no answer')).toBeOnTheScreen();

    expect(within(within(seeded).getByTestId('metric-latency')).getByText('3.0 s')).toBeOnTheScreen();
    expect(within(seeded).getByText('10 successful replies')).toBeOnTheScreen();
    expect(within(seeded).getByText('Not market-specific: 5')).toBeOnTheScreen();
    expect(within(seeded).getByText('Amazon Australia: 2')).toBeOnTheScreen();
    expect(within(seeded).getByText('Unknown: 1')).toBeOnTheScreen();

    const failures = within(seeded).getByTestId('metric-failures');
    expect(within(failures).getByText(/2 of 12 attempts failed · 2 routed to a human · 1 cancelled by a full pause/)).toBeOnTheScreen();
  });

  it('shows a dash instead of a rate when the denominator is empty', async () => {
    mocked.getMetrics.mockResolvedValue(report(empty, empty));

    await renderDashboard();

    const live = await screen.findByTestId('panel-live');
    for (const id of ['metric-handoff', 'metric-offers', 'metric-latency', 'metric-failures']) {
      expect(within(within(live).getByTestId(id)).getByText('–')).toBeOnTheScreen();
    }
    expect(within(live).getByText('No engaged conversations yet · 0 requests')).toBeOnTheScreen();
    expect(within(live).getByText('No offers issued yet · 0 declined · 0 no answer')).toBeOnTheScreen();
  });

  it('says so when the dashboard cannot be loaded', async () => {
    mocked.getMetrics.mockRejectedValue(new Error('down'));

    await renderDashboard();

    expect(await screen.findByRole('alert')).toHaveTextContent('The dashboard could not be loaded.');
  });
});

describe('percent', () => {
  it('rounds a rate and uses a dash for none', () => {
    expect(percent({ count: 1, denominator: 3, rate: 1 / 3 })).toBe('33%');
    expect(percent({ count: 0, denominator: 0, rate: null })).toBe('–');
  });
});
