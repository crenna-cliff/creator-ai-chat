import { act, fireEvent, render, screen, userEvent, within } from '@testing-library/react-native';
import { Pressable, StyleSheet } from 'react-native';

import { Avatar, fanColour } from '../Avatar';
import { Button } from '../Button';
import { Chip } from '../Chip';
import { EmptyState } from '../EmptyState';
import { ErrorState } from '../ErrorState';
import { useToast } from '../Toast';
import { avatarPalette, MIN_TARGET } from '../tokens';

function ToastHarness() {
  const { toast, show } = useToast();

  return (
    <>
      <Pressable accessibilityRole="button" accessibilityLabel="Good" onPress={() => show('All good')} />
      <Pressable accessibilityRole="button" accessibilityLabel="Bad" onPress={() => show('Broke', 'error')} />
      {toast}
    </>
  );
}

describe('Button', () => {
  it('is at least 44pt tall and wide', async () => {
    await render(<Button label="Go" onPress={() => undefined} />);

    expect(screen.getByRole('button', { name: 'Go' })).toHaveStyle({ minHeight: MIN_TARGET, minWidth: MIN_TARGET });
  });

  it('does not press while loading or disabled, and says it is busy', async () => {
    const user = userEvent.setup();
    const onPress = jest.fn();
    await render(<Button label="Save" loading onPress={onPress} />);

    await user.press(screen.getByRole('button', { name: 'Save' }));

    expect(onPress).not.toHaveBeenCalled();
    expect(screen.getByRole('button', { name: 'Save' })).toBeDisabled();
  });

  it('has a plain style object, so a Link asChild can merge it on the web', async () => {
    await render(<Button label="Go" />);

    const { style } = screen.getByRole('button', { name: 'Go' }).props;
    expect(Array.isArray(style)).toBe(false);
    expect(typeof style).toBe('object');
  });

  it('shows a different visible text than its accessible label', async () => {
    await render(<Button label="Retry reply" text="Retry" />);

    expect(screen.getByRole('button', { name: 'Retry reply' })).toHaveTextContent('Retry');
  });
});

describe('ErrorState and EmptyState', () => {
  it('announces the error and retries on request', async () => {
    const user = userEvent.setup();
    const onRetry = jest.fn();
    await render(<ErrorState message="It broke" onRetry={onRetry} />);

    expect(screen.getByRole('alert')).toHaveTextContent('It broke');
    await user.press(screen.getByRole('button', { name: 'Try again' }));

    expect(onRetry).toHaveBeenCalledTimes(1);
  });

  it('shows a title and a message when there is nothing to show', async () => {
    await render(<EmptyState icon="mail-open-outline" title="Nothing here" message="Come back later" />);

    expect(screen.getByText('Nothing here')).toBeOnTheScreen();
    expect(screen.getByText('Come back later')).toBeOnTheScreen();
  });
});

describe('Avatar', () => {
  const hidden = { includeHiddenElements: true };

  it('is hidden from screen readers and not focusable for every author type', async () => {
    await render(
      <>
        <Avatar name="Demo Fan One" />
        <Avatar name="Nova" kind="creator" />
        <Avatar name="Sam" kind="team" />
        <Avatar name="Nova's AI" kind="ai" />
      </>,
    );

    for (const kind of ['fan', 'creator', 'team', 'ai']) {
      const avatar = screen.getByTestId(`avatar-${kind}`, hidden);
      expect(avatar.props.accessibilityElementsHidden).toBe(true);
      expect(avatar.props['aria-hidden']).toBe(true);
      expect(avatar.props.focusable).toBe(false);
      expect(screen.queryByTestId(`avatar-${kind}`)).not.toBeOnTheScreen();
    }
  });

  it('shows initials for a fan, one letter for Nova and a team icon for the team', async () => {
    await render(
      <>
        <Avatar name="Demo Fan One" />
        <Avatar name="Nova" kind="creator" />
        <Avatar name="Sam" kind="team" />
      </>,
    );

    expect(screen.getByText('DO', hidden)).toBeOnTheScreen();
    expect(screen.getByText('N', hidden)).toBeOnTheScreen();
    expect(screen.getByTestId('icon-people', hidden)).toBeOnTheScreen();
  });

  it('gives the AI a sparkle and a visible AI badge that Nova never has', async () => {
    await render(
      <>
        <Avatar name="Nova's AI" kind="ai" />
        <Avatar name="Nova" kind="creator" />
      </>,
    );

    expect(screen.getByTestId('icon-sparkles', hidden)).toBeOnTheScreen();
    expect(within(screen.getByTestId('avatar-ai-badge', hidden)).getByText('AI', hidden)).toBeOnTheScreen();
    expect(within(screen.getByTestId('avatar-creator', hidden)).queryByText('AI', hidden)).not.toBeOnTheScreen();
    expect(within(screen.getByTestId('avatar-creator', hidden)).queryByTestId('icon-sparkles', hidden)).not.toBeOnTheScreen();
  });

  it('picks a fan colour from the handle: stable, case-insensitive, and not tied to the display name', async () => {
    expect(fanColour('demofan1')).toBe(fanColour('DemoFan1'));
    expect(avatarPalette.fans).toContain(fanColour('demofan1'));
    expect(new Set(['demofan1', 'demofan2', 'alex', 'mia', 'jo_99', 'sam.k', 'fan7'].map(fanColour)).size).toBeGreaterThan(2);

    await render(
      <>
        <Avatar name="Demo Fan One" seed="demofan2" testID="a" />
        <Avatar name="Somebody Else" seed="demofan2" testID="b" />
      </>,
    );

    const colour = (id: string) => StyleSheet.flatten(screen.getByTestId(id, hidden).props.style).backgroundColor;
    expect(colour('a')).toBe(fanColour('demofan2'));
    expect(colour('b')).toBe(colour('a'));
  });

  it('shows the creator photo when there is a URL, and falls back to the monogram when it fails to load', async () => {
    await render(<Avatar name="Nova" kind="creator" imageUrl="https://cdn.example.test/nova.jpg" />);

    const photo = screen.getByTestId('avatar-image', hidden);
    expect(photo.props.source).toEqual({ uri: 'https://cdn.example.test/nova.jpg' });
    expect(screen.queryByText('N', hidden)).not.toBeOnTheScreen();

    await fireEvent(photo, 'error');

    expect(screen.queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();
    expect(screen.getByText('N', hidden)).toBeOnTheScreen();
  });

  it('tries a new URL again after an earlier one failed', async () => {
    const { rerender } = await render(<Avatar name="Nova" kind="creator" imageUrl="https://cdn.example.test/old.jpg" />);
    await fireEvent(screen.getByTestId('avatar-image', hidden), 'error');
    expect(screen.queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();

    await rerender(<Avatar name="Nova" kind="creator" imageUrl="https://cdn.example.test/new.jpg" />);

    expect(screen.getByTestId('avatar-image', hidden).props.source).toEqual({ uri: 'https://cdn.example.test/new.jpg' });
  });

  it('never shows the photo for the AI, the team or a fan', async () => {
    const url = 'https://cdn.example.test/nova.jpg';
    await render(
      <>
        <Avatar name="Nova's AI" kind="ai" imageUrl={url} />
        <Avatar name="Sam" kind="team" imageUrl={url} />
        <Avatar name="Fan" kind="fan" imageUrl={url} />
      </>,
    );

    expect(screen.queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();
    expect(screen.getByTestId('avatar-ai-badge', hidden)).toBeOnTheScreen();
  });
});

describe('Chip', () => {
  it('says the status in words, not only colour', async () => {
    await render(<Chip label="Queued" tone="warning" />);

    expect(screen.getByLabelText('Queued')).toHaveTextContent('Queued');
  });
});

describe('Toast', () => {
  beforeEach(() => {
    jest.useFakeTimers();
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  it('shows a message in a polite live region, and hides it after a few seconds', async () => {
    const user = userEvent.setup({ advanceTimers: jest.advanceTimersByTime });
    await render(<ToastHarness />);

    expect(screen.getByTestId('toast-region').props['aria-live']).toBe('polite');
    expect(screen.queryByTestId('toast')).not.toBeOnTheScreen();

    await user.press(screen.getByRole('button', { name: 'Good' }));
    expect(screen.getByTestId('toast')).toHaveTextContent('All good');

    await act(async () => {
      jest.advanceTimersByTime(4500);
    });

    expect(screen.queryByTestId('toast')).not.toBeOnTheScreen();
  });

  it('replaces the message with an error one', async () => {
    const user = userEvent.setup({ advanceTimers: jest.advanceTimersByTime });
    await render(<ToastHarness />);

    await user.press(screen.getByRole('button', { name: 'Good' }));
    await user.press(screen.getByRole('button', { name: 'Bad' }));

    expect(screen.getByTestId('toast')).toHaveTextContent('Broke');
    expect(screen.queryByText('All good')).not.toBeOnTheScreen();
  });
});
