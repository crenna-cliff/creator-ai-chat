import { clockTime, dayKey, dayLabel, relativeTime } from '../time';

const NOW = new Date('2026-11-25T12:00:00').getTime();

describe('relativeTime', () => {
  it.each([
    ['2026-11-25T11:59:40', 'just now'],
    ['2026-11-25T11:55:00', '5 min ago'],
    ['2026-11-25T09:00:00', '3 h ago'],
    ['2026-11-23T12:00:00', '2 d ago'],
  ])('says %s is %s', (iso, text) => {
    expect(relativeTime(iso, NOW)).toBe(text);
  });

  it('falls back to a short date after a week, and to nothing without a time', () => {
    expect(relativeTime('2026-11-01T12:00:00', NOW)).not.toMatch(/ago/);
    expect(relativeTime(null, NOW)).toBe('');
    expect(relativeTime('not a date', NOW)).toBe('');
  });
});

describe('day separators', () => {
  it('names today and yesterday and keys messages by calendar day', () => {
    expect(dayLabel('2026-11-25T08:00:00', NOW)).toBe('Today');
    expect(dayLabel('2026-11-24T23:00:00', NOW)).toBe('Yesterday');
    expect(dayKey('2026-11-25T08:00:00')).toBe(dayKey('2026-11-25T23:59:00'));
    expect(dayKey('2026-11-25T08:00:00')).not.toBe(dayKey('2026-11-24T08:00:00'));
  });

  it('formats the clock time and tolerates a missing one', () => {
    expect(clockTime('2026-11-25T08:05:00')).toMatch(/08[:.]05|8[:.]05/);
    expect(clockTime(null)).toBe('');
  });
});
