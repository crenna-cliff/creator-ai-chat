import { creatorPath, displayHandle, fanPath, flag, handleFromParam } from '../handles';

describe('handle helpers', () => {
  it('builds the staff thread path without an @, which Expo Router would encode as %40', () => {
    expect(fanPath('demofan1')).toEqual({ pathname: '/fans/[handle]', params: { handle: 'demofan1' } });
  });

  it('shows a handle with an @ in the UI', () => {
    expect(displayHandle('demofan1')).toBe('@demofan1');
  });

  it('builds the fan chat path from the creator handle', () => {
    expect(creatorPath('nova')).toEqual({ pathname: '/[creator]', params: { creator: 'nova' } });
  });

  it('strips the @ from a route parameter and tolerates a missing one', () => {
    expect(handleFromParam('@demofan1')).toBe('demofan1');
    expect(handleFromParam('nova')).toBe('nova');
    expect(handleFromParam(undefined)).toBe('');
  });

  it('turns a country code into its flag', () => {
    expect(flag('US')).toBe('🇺🇸');
    expect(flag('au')).toBe('🇦🇺');
  });
});
