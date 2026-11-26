import { render, screen, userEvent } from '@testing-library/react-native';
import { Linking } from 'react-native';

import type { LinkCard as LinkCardData } from '@/api/types';

import { LinkCard } from '../LinkCard';
import { MessageBubble } from '../MessageBubble';

const card: LinkCardData = {
  card_id: 'twitch_channel',
  title: 'Nova on Twitch',
  description: 'Find Nova’s streams, videos and schedule.',
  link_label: 'Open Twitch',
  url: 'https://www.twitch.tv/nova-demos',
  destination_label: 'twitch.tv',
  secondary: null,
};

describe('LinkCard', () => {
  it('shows the title, the link label and where the link goes before it is opened', async () => {
    await render(<LinkCard card={card} />);

    expect(screen.getByText('Nova on Twitch')).toBeOnTheScreen();
    expect(screen.getByText('Open Twitch')).toBeOnTheScreen();
    expect(screen.getByText('Opens twitch.tv')).toBeOnTheScreen();
    expect(screen.getByRole('link', { name: /Open Twitch, opens twitch\.tv/ })).toBeOnTheScreen();
  });

  it('opens the server-supplied url when pressed', async () => {
    const open = jest.spyOn(Linking, 'openURL').mockResolvedValue();
    const user = userEvent.setup();
    await render(<LinkCard card={card} />);

    await user.press(screen.getByRole('link'));

    expect(open).toHaveBeenCalledWith('https://www.twitch.tv/nova-demos');
    open.mockRestore();
  });

  it('appears inside an AI message that carries a card and not in one that does not', async () => {
    await render(
      <>
        <MessageBubble authorType="ai" viewerRole="fan" label="Nova's AI assistant" body="here you go :3" card={card} />
        <MessageBubble authorType="ai" viewerRole="fan" label="Nova's AI assistant" body="just chatting" />
      </>,
    );

    expect(screen.getAllByRole('link')).toHaveLength(1);
    expect(screen.getByText('here you go :3')).toBeOnTheScreen();
  });
});

describe('LinkCard with a market variant', () => {
  const regional: LinkCardData = {
    card_id: 'amazon_storefront',
    title: 'Amazon Australia',
    description: 'Browse the Australian marketplace.',
    link_label: 'Browse Amazon Australia',
    url: 'https://www.amazon.com.au/',
    destination_label: 'amazon.com.au',
    secondary: {
      link_label: 'Open Nova’s Amazon US storefront',
      url: 'https://www.amazon.com/shop/nova-demo',
      destination_label: 'amazon.com',
    },
  };

  it('labels the regional destination and offers the original storefront as a secondary link', async () => {
    await render(<LinkCard card={regional} />);

    expect(screen.getByText('Browse Amazon Australia')).toBeOnTheScreen();
    expect(screen.getByText('Opens amazon.com.au')).toBeOnTheScreen();
    expect(screen.getByRole('link', { name: /Open Nova’s Amazon US storefront, opens amazon\.com$/ })).toBeOnTheScreen();
    expect(screen.getAllByRole('link')).toHaveLength(2);
  });

  it('opens the secondary url on its own', async () => {
    const open = jest.spyOn(Linking, 'openURL').mockResolvedValue();
    const user = userEvent.setup();
    await render(<LinkCard card={regional} />);

    await user.press(screen.getByTestId('link-card-secondary'));

    expect(open).toHaveBeenCalledWith('https://www.amazon.com/shop/nova-demo');
    open.mockRestore();
  });

  it('shows no secondary link for a card without one', async () => {
    await render(<LinkCard card={card} />);

    expect(screen.queryByTestId('link-card-secondary')).not.toBeOnTheScreen();
  });
});
