import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, userEvent, within } from '@testing-library/react-native';
import { router } from 'expo-router';
import { StyleSheet } from 'react-native';

import * as api from '@/api/chat';
import { ApiError } from '@/api/client';
import type { Thread, User } from '@/api/types';
import { useSession } from '@/chat/session';
import { routing, thread, user } from '@/testing/fixtures';

import { SettingsScreen } from '../SettingsScreen';

jest.mock('@/api/chat');
jest.mock('expo-router', () => ({
  Link: jest.requireActual('@/testing/expoRouterMock').Link,
  router: { replace: jest.fn() },
}));

const mocked = jest.mocked(api);

const countries = [
  { code: 'US', name: 'United States' },
  { code: 'AU', name: 'Australia' },
  { code: 'ES', name: 'Portugal' },
];

const conversationSummary = {
  id: 7,
  fan_name: 'Demo Fan One',
  fan_handle: 'demofan1',
  creator_handle: 'nova',
  reply_mode: 'ai' as const,
  updated_at: null,
};

function fanThread(overrides: Partial<Thread['routing']> = {}): Thread {
  return thread({ routing: routing({ shopping_countries: countries, demo_fixture: true, ...overrides }) });
}

function Harness() {
  const { user: current } = useSession();
  return current ? <SettingsScreen user={current} /> : null;
}

let client: QueryClient;

async function renderSettings(viewer: User) {
  client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { gcTime: Infinity } } });
  client.setQueryData(['me'], viewer);
  await render(
    <QueryClientProvider client={client}>
      <Harness />
    </QueryClientProvider>,
  );
}

describe('SettingsScreen', () => {
  beforeEach(() => {
    jest.resetAllMocks();
    mocked.startConversation.mockResolvedValue(conversationSummary);
  });

  describe('for a fan', () => {
    it('shows who is signed in, a way back to the chat and the sign-out button', async () => {
      mocked.getThread.mockResolvedValue(fanThread());

      await renderSettings(user());

      expect(screen.getByRole('header', { name: 'Settings' })).toBeOnTheScreen();
      expect(screen.getByText('Signed in as Demo Fan One (@demofan1)')).toBeOnTheScreen();
      expect(await screen.findByLabelText('Back to the chat')).toBeOnTheScreen();
      expect(screen.getByRole('button', { name: 'Sign out' })).toBeOnTheScreen();
    });

    it('links back to the creator\'s chat by handle once it is known', async () => {
      mocked.getThread.mockResolvedValue(fanThread());

      await renderSettings(user());
      await screen.findByTestId('shopping-region');

      expect(screen.getByLabelText('Back to the chat').props.href).toEqual({ pathname: '/[creator]', params: { creator: 'nova' } });
    });

    it('signs out, clears the session cache and goes back to the start page', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread());
      mocked.logout.mockResolvedValue();

      await renderSettings(user());
      await screen.findByTestId('shopping-region');
      await userEvents.press(screen.getByRole('button', { name: 'Sign out' }));

      expect(mocked.logout).toHaveBeenCalledTimes(1);
      expect(router.replace).toHaveBeenCalledWith('/');
      expect(client.getQueryData(['me'])).toBeNull();
      expect(client.getQueryData(['my-conversation'])).toBeUndefined();
    });

    it('saves the shopping region when the fan picks one, never on load or by detection', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread({ origin_country: 'US', origin_source: 'app_locale_region' }));
      mocked.saveShoppingCountry.mockResolvedValue(fanThread({ saved_shopping_country: 'AU' }));

      await renderSettings(user());
      const region = await screen.findByTestId('shopping-region');

      expect(within(region).getByRole('radio', { name: 'Automatic' })).toBeChecked();
      expect(within(region).queryByRole('button', { name: /Save/ })).not.toBeOnTheScreen();
      expect(mocked.saveShoppingCountry).not.toHaveBeenCalled();

      await userEvents.press(within(region).getByRole('radio', { name: 'Australia' }));

      expect(mocked.saveShoppingCountry).toHaveBeenCalledTimes(1);
      expect(mocked.saveShoppingCountry).toHaveBeenCalledWith(7, 'AU');
      expect(within(region).getByRole('radio', { name: 'Australia' })).toBeChecked();
      expect(await screen.findByText('Saved. New links will use this region.')).toBeOnTheScreen();
      expect(screen.getByTestId('toast-region').props['aria-live']).toBe('polite');
    });

    it('does not save again when the fan picks the option that is already chosen', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread({ saved_shopping_country: 'ES' }));

      await renderSettings(user());
      const region = await screen.findByTestId('shopping-region');
      await userEvents.press(within(region).getByRole('radio', { name: 'Portugal' }));

      expect(mocked.saveShoppingCountry).not.toHaveBeenCalled();
    });

    it('lists the countries as rows with flags, one short line of copy, and the selected state exposed', async () => {
      mocked.getThread.mockResolvedValue(fanThread());

      await renderSettings(user());
      const region = await screen.findByTestId('shopping-region');

      expect(within(region).getByText('🇺🇸 United States')).toBeOnTheScreen();
      expect(within(region).getByText('🇦🇺 Australia')).toBeOnTheScreen();
      expect(within(region).getByText('Where Nova’s shop links open. Saved when you pick.')).toBeOnTheScreen();
      expect(within(region).queryByText(/keep their destination/)).not.toBeOnTheScreen();
      expect(within(region).getByRole('radio', { name: 'Automatic' })).toBeSelected();
      expect(within(region).getByRole('radio', { name: 'Australia' })).not.toBeSelected();
      expect(StyleSheet.flatten(within(region).getByRole('radio', { name: 'Australia' }).props.style).minHeight).toBeGreaterThanOrEqual(44);
    });

    it('starts from the saved region and can go back to Automatic', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread({ saved_shopping_country: 'ES' }));
      mocked.saveShoppingCountry.mockResolvedValue(fanThread());

      await renderSettings(user());
      const region = await screen.findByTestId('shopping-region');

      expect(within(region).getByRole('radio', { name: 'Portugal' })).toBeChecked();

      await userEvents.press(within(region).getByRole('radio', { name: 'Automatic' }));

      expect(mocked.saveShoppingCountry).toHaveBeenCalledTimes(1);
      expect(mocked.saveShoppingCountry).toHaveBeenCalledWith(7, null);
    });

    it('says so when the region was not saved, keeps the choice and retries on request', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread());
      mocked.saveShoppingCountry.mockRejectedValueOnce(new ApiError(500, null));
      mocked.saveShoppingCountry.mockResolvedValueOnce(fanThread({ saved_shopping_country: 'AU' }));

      await renderSettings(user());
      const region = await screen.findByTestId('shopping-region');
      await userEvents.press(within(region).getByRole('radio', { name: 'Australia' }));

      expect(await within(region).findByRole('alert')).toHaveTextContent(/not saved/);
      expect(within(region).getByRole('radio', { name: 'Australia' })).toBeChecked();

      await userEvents.press(within(region).getByRole('button', { name: 'Retry saving shopping region' }));

      expect(mocked.saveShoppingCountry).toHaveBeenCalledTimes(2);
      expect(mocked.saveShoppingCountry).toHaveBeenLastCalledWith(7, 'AU');
      expect(await screen.findByText('Saved. New links will use this region.')).toBeOnTheScreen();
      expect(within(region).queryByRole('alert')).not.toBeOnTheScreen();
    });

    it('shows Demo tools, labelled as a simulated location, when the server enables the fixture', async () => {
      mocked.getThread.mockResolvedValue(fanThread({ origin_country: 'US', origin_source: 'demo_fixture' }));

      await renderSettings(user({ demo_fixture_enabled: true }));
      const tools = await screen.findByTestId('demo-tools');

      expect(within(tools).getByRole('header', { name: 'Demo tools — simulated location' })).toBeOnTheScreen();
      expect(within(tools).getByText('Simulated location for trying regional links — demo only.')).toBeOnTheScreen();
      expect(within(tools).getByRole('radio', { name: 'Simulated location: United States' })).toBeChecked();
      expect(within(tools).getByRole('radio', { name: 'Simulated location: United States' })).toBeSelected();
      expect(within(tools).getByRole('radio', { name: 'App locale: English (United States)' })).toBeChecked();
    });

    it('hides Demo tools when the server reports the fixture is off', async () => {
      mocked.getThread.mockResolvedValue(fanThread({ demo_fixture: false }));

      await renderSettings(user({ demo_fixture_enabled: false }));
      await screen.findByTestId('shopping-region');

      expect(screen.queryByTestId('demo-tools')).not.toBeOnTheScreen();
      expect(screen.queryByText(/Demo tools/)).not.toBeOnTheScreen();
    });

    it('hides Demo tools when /me reports the fixture is off, even if the thread said otherwise', async () => {
      mocked.getThread.mockResolvedValue(fanThread({ demo_fixture: true }));

      await renderSettings(user({ demo_fixture_enabled: false }));
      await screen.findByTestId('shopping-region');

      expect(screen.queryByTestId('demo-tools')).not.toBeOnTheScreen();
    });

    it('switches the simulated location and keeps the chosen app locale', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread({ origin_country: 'US', origin_source: 'demo_fixture', locale: 'pt-PT' }));
      mocked.setDemoLocation.mockResolvedValue(fanThread({ origin_country: 'AU', origin_source: 'demo_fixture', locale: 'pt-PT' }));

      await renderSettings(user());
      const tools = await screen.findByTestId('demo-tools');
      await userEvents.press(within(tools).getByRole('radio', { name: 'Simulated location: Australia' }));

      expect(mocked.setDemoLocation).toHaveBeenCalledWith(7, 'AU', 'pt-PT');
      expect(await within(tools).findByRole('radio', { name: 'Simulated location: Australia' })).toBeChecked();
    });

    it('overrides the app locale without dropping the simulated location, and can clear the location', async () => {
      const userEvents = userEvent.setup();
      mocked.getThread.mockResolvedValue(fanThread({ origin_country: 'AU', origin_source: 'demo_fixture', locale: 'en-US' }));
      mocked.setDemoLocation.mockResolvedValue(fanThread({ origin_country: 'AU', origin_source: 'demo_fixture', locale: 'pt-PT' }));

      await renderSettings(user());
      const tools = await screen.findByTestId('demo-tools');
      await userEvents.press(within(tools).getByRole('radio', { name: 'App locale: Português (Portugal)' }));

      expect(mocked.setDemoLocation).toHaveBeenLastCalledWith(7, 'AU', 'pt-PT');

      await userEvents.press(within(tools).getByRole('radio', { name: 'Simulated location: none' }));

      expect(mocked.setDemoLocation).toHaveBeenLastCalledWith(7, null, 'pt-PT');
    });

    it('does not show the creator AI switch to a fan', async () => {
      mocked.getThread.mockResolvedValue(fanThread());

      await renderSettings(user());
      await screen.findByTestId('shopping-region');

      expect(screen.queryByRole('switch', { name: 'AI replies' })).not.toBeOnTheScreen();
    });

    it('says the settings could not be loaded instead of showing an empty form', async () => {
      mocked.getThread.mockRejectedValue(new ApiError(500, null));

      await renderSettings(user());

      expect(await screen.findByRole('alert')).toHaveTextContent(/could not be loaded/);
      expect(screen.queryByTestId('shopping-region')).not.toBeOnTheScreen();
    });
  });

  describe('for staff', () => {
    const creator = user({ id: 2, name: 'Nova', handle: 'nova', role: 'creator', ai_paused: false });

    it('lets the creator pause and resume AI replies everywhere', async () => {
      const userEvents = userEvent.setup();
      mocked.setAiPaused.mockResolvedValue({ ...creator, ai_paused: true });

      await renderSettings(creator);
      const toggle = screen.getByRole('switch', { name: 'AI replies' });

      expect(toggle).toBeChecked();

      await userEvents.press(toggle);

      expect(mocked.setAiPaused).toHaveBeenCalledWith(true);
      expect(await screen.findByText(/AI replies are paused in every chat/)).toBeOnTheScreen();
      expect(screen.getByRole('switch', { name: 'AI replies' })).not.toBeChecked();
    });

    it('does not show the AI switch, the shopping region or Demo tools to the team', async () => {
      await renderSettings(user({ id: 3, name: 'Sam', handle: 'sam', role: 'team' }));

      expect(screen.getByText('Signed in as Sam (@sam)')).toBeOnTheScreen();
      expect(screen.queryByRole('switch', { name: 'AI replies' })).not.toBeOnTheScreen();
      expect(screen.queryByTestId('shopping-region')).not.toBeOnTheScreen();
      expect(screen.queryByTestId('demo-tools')).not.toBeOnTheScreen();
      expect(screen.getByRole('button', { name: 'Sign out' })).toBeOnTheScreen();
      expect(mocked.startConversation).not.toHaveBeenCalled();
    });

    it('does not load a fan thread or Demo tools for the creator', async () => {
      await renderSettings({ ...creator, demo_fixture_enabled: true });

      expect(screen.queryByTestId('demo-tools')).not.toBeOnTheScreen();
      expect(mocked.getThread).not.toHaveBeenCalled();
    });
  });
});
