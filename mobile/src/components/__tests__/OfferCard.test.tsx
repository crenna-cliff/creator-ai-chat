import { render, screen, userEvent } from '@testing-library/react-native';

import type { Offer } from '@/api/types';

import { OfferCard } from '../OfferCard';

const offer: Offer = {
  id: 3,
  message_id: 9,
  state: 'issued',
  title: 'Stream Highlights Pack',
  description: 'A sample stream-night companion for the technical demo.',
  label: 'Simulated purchase',
  amount_cents: 499,
  currency: 'USD',
  price_label: '$4.99',
  unlock: null,
};

function renderCard(overrides: Partial<Offer> = {}, canDecide = true) {
  const onAccept = jest.fn();
  const onDecline = jest.fn();
  const view = render(
    <OfferCard offer={{ ...offer, ...overrides }} canDecide={canDecide} busy={false} onAccept={onAccept} onDecline={onDecline} />,
  );
  return { onAccept, onDecline, view };
}

describe('OfferCard', () => {
  it('shows the item, the price and the simulated label with both choices', async () => {
    const { view } = renderCard();
    await view;

    expect(screen.getByText('Stream Highlights Pack')).toBeOnTheScreen();
    expect(screen.getByText('$4.99')).toBeOnTheScreen();
    expect(screen.getByText('Simulated purchase')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Accept the offer (simulated purchase)' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Decline the offer' })).toBeOnTheScreen();
  });

  it('calls the accept and decline handlers', async () => {
    const user = userEvent.setup();
    const { onAccept, onDecline, view } = renderCard();
    await view;

    await user.press(screen.getByRole('button', { name: 'Accept the offer (simulated purchase)' }));
    await user.press(screen.getByRole('button', { name: 'Decline the offer' }));

    expect(onAccept).toHaveBeenCalledTimes(1);
    expect(onDecline).toHaveBeenCalledTimes(1);
  });

  it('shows the confirmation and the unlocked sample after an accept, with no more buttons', async () => {
    const { view } = renderCard({
      state: 'accepted',
      unlock: { title: 'Stream night bingo', instructions: 'Mark a square.', squares: ['A snack break', 'Someone cracks up'] },
    });
    await view;

    expect(screen.getByText(/simulated purchase, nothing was charged/)).toBeOnTheScreen();
    expect(screen.getByText('Stream night bingo')).toBeOnTheScreen();
    expect(screen.getByText('• A snack break')).toBeOnTheScreen();
    expect(screen.queryByRole('button')).not.toBeOnTheScreen();
  });

  it('says the chat stays open after a decline', async () => {
    const { view } = renderCard({ state: 'declined' });
    await view;

    expect(screen.getByText(/the chat stays open/)).toBeOnTheScreen();
    expect(screen.queryByRole('button')).not.toBeOnTheScreen();
    expect(screen.queryByText('Stream night bingo')).not.toBeOnTheScreen();
  });

  it('gives staff no buttons to press for the fan', async () => {
    const { view } = renderCard({}, false);
    await view;

    expect(screen.queryByRole('button')).not.toBeOnTheScreen();
    expect(screen.getByText('Waiting for the fan to decide.')).toBeOnTheScreen();
  });
});
